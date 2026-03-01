<?php

declare(strict_types = 1);

namespace Opal\Tests\Functional;

use Opal\Collection\Map;
use Opal\Collection\Sequence;
use Opal\Collection\Set;
use Opal\Filesystem\File;
use Opal\Filesystem\Path;
use Opal\Fmt\Fmt;
use Opal\Json\Json;
use Opal\Option\Option;
use Opal\Result\Result;
use Opal\Tests\Filesystem\FilesystemTestTrait;
use Opal\Time\Duration;
use Opal\Time\SystemTime;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class CrossModuleFunctionalTest extends TestCase
{
    use FilesystemTestTrait;

    private string $tempDir;

    protected function setUp(): void
    {
        $this->setUpWorkspace();
        $this->tempDir = $this->workspace;
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();
    }

    /**
     * File -> Json -> Map -> validation -> Result
     *
     * Read a JSON config file, decode it, validate required keys,
     * and transform to a typed Map — all through monadic chaining.
     */
    public function testJsonConfigPipeline(): void
    {
        // Setup: write a JSON config file
        $configPath = Path::of($this->tempDir . '/config.json');
        $configData = [
            'app_name' => 'MyService',
            'port' => 8080,
            'features' => ['auth', 'logging', 'metrics'],
            'database' => ['host' => 'localhost', 'port' => 5432],
        ];
        File::withCreate($configPath, static fn(File $f): Result => $f->write(
            Json::encode($configData, \JSON_PRETTY_PRINT)->unwrap(),
        ))->unwrap();

        // Pipeline: File -> Json -> validation -> Map
        $requiredKeys = Set::of('app_name', 'port', 'database');

        $result = File::withOpen($configPath, static fn(File $f): Result => $f->readAll())
            ->map(static fn(Str $content) => $content->toString())
            ->flatMap(static fn(string $json) => Json::decode($json))
            ->flatMap(static function(array $config) use ($requiredKeys) {
                $presentKeys = Set::ofArray(\array_keys($config));

                $missingKeys = $requiredKeys->difference($presentKeys);

                if (!$missingKeys->isEmpty()) {
                    return Result::err(new \RuntimeException(
                        'Missing keys: ' . \implode(', ', $missingKeys->toArray()),
                    ));
                }

                return Result::ok($config);
            })
            ->map(static function(array $config) {
                $map = Map::new();

                foreach ($config as $key => $value) {
                    $map = $map->add($key, $value);
                }

                return $map;
            });

        $this->assertTrue($result->isOk());
        $configMap = $result->unwrap();
        $this->assertSame('MyService', $configMap->get('app_name')->unwrap());
        $this->assertSame(8080, $configMap->get('port')->unwrap());

        // Test failure case: missing required key
        $badConfigPath = Path::of($this->tempDir . '/bad-config.json');
        File::withCreate($badConfigPath, static fn(File $f): Result => $f->write('{"app_name": "X"}'))->unwrap();

        $badResult = File::withOpen($badConfigPath, static fn(File $f): Result => $f->readAll())
            ->map(static fn(Str $content) => $content->toString())
            ->flatMap(static fn(string $json) => Json::decode($json))
            ->flatMap(static function(array $config) use ($requiredKeys) {
                $presentKeys = Set::ofArray(\array_keys($config));
                $missingKeys = $requiredKeys->difference($presentKeys);

                return $missingKeys->isEmpty()
                    ? Result::ok($config)
                    : Result::err(new \RuntimeException('Missing keys'));
            });

        $this->assertTrue($badResult->isErr());
    }

    /**
     * File -> Str -> Sequence -> File
     *
     * Read a CSV, parse with Str::split, filter/transform with Sequence,
     * write the result — 100% monadic without intermediate unwrap().
     */
    public function testCsvProcessingPipeline(): void
    {
        $inputPath = Path::of($this->tempDir . '/users.csv');
        $outputPath = Path::of($this->tempDir . '/active-users.csv');

        $csvContent = "id,name,email,active\n1,Alice,alice@example.com,true\n2,Bob,bob@example.com,false\n3,Charlie,charlie@example.com,true\n4,Diana,diana@example.com,true";

        File::withCreate($inputPath, static fn(File $f): Result => $f->write($csvContent))->unwrap();

        // Full pipeline: read -> parse -> filter -> format -> write
        $result = File::withOpen($inputPath, static fn(File $f): Result => $f->readAll())
            ->map(static function(Str $content) {
                $lines = $content->split("\n");
                $header = $lines->first()->unwrapOr(Str::new());

                // Parse, filter active users, and reconstruct CSV
                $activeUsers = $lines
                    ->skip(1)
                    ->map(static fn(Str $line) => $line->split(','))
                    ->filter(static fn(Sequence $fields) => $fields->get(3)
                        ->map(static fn(Str $v) => $v->toString() === 'true')
                        ->unwrapOr(false))
                    ->map(static fn(Sequence $fields) => $fields->fold(
                        static fn(Str $acc, Str $field) => $acc->size() === 0
                            ? $field
                            : $acc->append(Str::of(','))->append($field),
                        Str::new(),
                    ));

                // Reconstruct with header
                return $activeUsers->fold(
                    static fn(Str $acc, Str $line) => $acc->append(Str::of("\n"))->append($line),
                    $header,
                );
            })
            ->flatMap(static fn(Str $output) => File::withCreate(
                $outputPath,
                static fn(File $f): Result => $f->write($output->toString()),
            ));

        $this->assertTrue($result->isOk());

        // Verify output
        $output = File::withOpen($outputPath, static fn(File $f): Result => $f->readAll())->unwrap();
        $outputLines = $output->split("\n");
        $this->assertSame(4, $outputLines->size()); // header + 3 active users
        $this->assertTrue($outputLines->first()->unwrap()->startsWith('id,'));
    }

    /**
     * SystemTime + Duration + File + Fmt
     *
     * Measure the duration of a file operation and format the result.
     */
    public function testTimedFileOperation(): void
    {
        $dataPath = Path::of($this->tempDir . '/benchmark-data.txt');

        $start = SystemTime::now();

        // Write a moderately sized file
        $content = Sequence::ofArray(\range(1, 100))
            ->map(static fn(int $i) => Fmt::str('Line {}: data payload {}', $i, \str_repeat('x', 100)))
            ->fold(
                static fn(Str $acc, Str $line) => $acc->size() === 0
                    ? $line
                    : $acc->append(Str::of("\n"))->append($line),
                Str::new(),
            );

        File::withCreate($dataPath, static fn(File $f): Result => $f->write($content->toString()))->unwrap();

        $end = SystemTime::now();
        $duration = $end->durationSince($start)->unwrap();

        // Format the result using Fmt
        $report = Fmt::str('Wrote {} lines in {} ns', 100, $duration->toNanos());

        $this->assertTrue($report->contains('100'));
        $this->assertTrue($duration->lt(Duration::ofSeconds(5)));
    }

    /**
     * Sequence + Option + Result + Map
     *
     * Validate user entries, partition successes/failures.
     */
    public function testDataValidationPipeline(): void
    {
        $rawEntries = Sequence::of(
            ['name' => 'Alice', 'email' => 'alice@example.com', 'age' => '30'],
            ['name' => '', 'email' => 'bob@example.com', 'age' => '25'],
            ['name' => 'Charlie', 'email' => 'invalid-email', 'age' => '35'],
            ['name' => 'Diana', 'email' => 'diana@example.com', 'age' => 'not-a-number'],
            ['name' => 'Eve', 'email' => 'eve@example.com', 'age' => '28'],
        );

        // Validate each entry, returning Result
        $validate = static function(array $entry): Result {
            if (empty($entry['name'])) {
                return Result::err('Name is required');
            }

            if (\filter_var($entry['email'], \FILTER_VALIDATE_EMAIL) === false) {
                return Result::err(Fmt::str('Invalid email: {}', $entry['email'])->toString());
            }

            $age = Str::of($entry['age'])->parseInt();

            return $age
                ->map(static fn(int $a) => [
                    'name' => $entry['name'],
                    'email' => $entry['email'],
                    'age' => $a,
                ])
                ->mapErr(static fn() => 'Invalid age: ' . $entry['age']);
        };

        $results = $rawEntries->map($validate);

        // Partition into valid and invalid using filter
        $valid = $results->filterMap(static fn(Result $r) => $r->toOption());
        $errors = $results
            ->filter(static fn(Result $r) => $r->isErr())
            ->map(static fn(Result $r) => $r->unwrapErr());

        $this->assertSame(3, $valid->size()); // Alice, (skip Bob), (skip Charlie), (skip Diana), Eve — wait
        // Actually: Alice OK, Bob ERR (name), Charlie ERR (email), Diana ERR (age), Eve OK
        // Let me re-check: Alice=OK, Bob=ERR, Charlie=ERR, Diana=ERR, Eve=OK
        $this->assertSame(2, $valid->size());
        $this->assertSame(3, $errors->size());

        $validNames = $valid->map(static fn(array $entry) => $entry['name']);
        $this->assertTrue($validNames->contains('Alice'));
        $this->assertTrue($validNames->contains('Eve'));

        // Collect valid entries into a Map keyed by email
        $userMap = $valid->fold(
            static fn(Map $map, array $entry) => $map->add($entry['email'], $entry),
            Map::new(),
        );

        $this->assertSame(2, $userMap->size());
        $alice = $userMap->get('alice@example.com');
        $this->assertTrue($alice->isSome());
        $this->assertSame(30, $alice->unwrap()['age']);
    }
}
