<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Map\Functional;

use Opal\Collection\Map;
use Opal\Collection\Sequence;
use Opal\Option\Option;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class MapFunctionalTest extends TestCase
{
    public function testConfigurationManagement(): void
    {
        // Build a layered configuration: defaults -> environment -> overrides
        $defaults = Map::new()
            ->add('db_host', 'localhost')
            ->add('db_port', '5432')
            ->add('log_level', 'info')
            ->add('cache_ttl', '3600');

        $environment = Map::new()
            ->add('db_host', 'db.production.internal')
            ->add('log_level', 'warning');

        $overrides = Map::new()
            ->add('cache_ttl', '7200');

        // Merge layers: overrides win over environment, which wins over defaults
        $config = $defaults
            ->append($environment)
            ->append($overrides);

        $this->assertSame('db.production.internal', $config->get('db_host')->unwrap());
        $this->assertSame('5432', $config->get('db_port')->unwrap());
        $this->assertSame('warning', $config->get('log_level')->unwrap());
        $this->assertSame('7200', $config->get('cache_ttl')->unwrap());
    }

    public function testFrequencyCountingPipeline(): void
    {
        // Count word frequency from a collection of sentences
        $words = Sequence::of(
            'the', 'quick', 'brown', 'fox', 'jumps', 'over', 'the', 'lazy', 'dog',
            'the', 'fox', 'runs', 'over', 'the', 'hill',
        );

        $frequency = $words
            ->fold(
                static fn(Map $counts, string $word) => $counts->add($word, $counts->get($word)->unwrapOr(0) + 1),
                Map::new(),
            );

        $this->assertSame(4, $frequency->get('the')->unwrap());
        $this->assertSame(2, $frequency->get('fox')->unwrap());
        $this->assertSame(2, $frequency->get('over')->unwrap());
        $this->assertSame(1, $frequency->get('lazy')->unwrap());

        // Find words with frequency > 1
        $repeatedWords = $frequency
            ->filter(static fn(string $_, int $count) => $count > 1)
            ->keys();

        $this->assertTrue($repeatedWords->contains('the'));
        $this->assertTrue($repeatedWords->contains('fox'));
        $this->assertFalse($repeatedWords->contains('lazy'));
    }

    public function testDataGroupingAndAggregation(): void
    {
        // Group employees by department and compute per-department stats
        $employees = Sequence::of(
            ['name' => 'Alice', 'dept' => 'Engineering', 'salary' => 90000],
            ['name' => 'Bob', 'dept' => 'Marketing', 'salary' => 72000],
            ['name' => 'Charlie', 'dept' => 'Engineering', 'salary' => 85000],
            ['name' => 'Diana', 'dept' => 'Marketing', 'salary' => 78000],
            ['name' => 'Eve', 'dept' => 'Engineering', 'salary' => 95000],
        );

        // Group by department using fold into Map<string, Sequence>
        $grouped = $employees->fold(
            static function(Map $groups, array $emp) {
                $dept = $emp['dept'];
                $current = $groups->get($dept)->unwrapOr(Sequence::new());

                return $groups->add($dept, $current->add($emp));
            },
            Map::new(),
        );

        $this->assertSame(2, $grouped->size());

        // Compute average salary per department using map
        $avgSalaries = $grouped
            ->map(
                static function(string $_dept, Sequence $emps) {
                    $totalSalary = $emps->fold(static fn(int $sum, array $e) => $sum + $e['salary'], 0);

                    return \intdiv($totalSalary, $emps->size());
                },
            );

        $this->assertSame(90000, $avgSalaries->get('Engineering')->unwrap());
        $this->assertSame(75000, $avgSalaries->get('Marketing')->unwrap());
    }

    public function testSafeKeyLookupChaining(): void
    {
        // Simulate nested config lookup with Option chaining
        $config = Map::new()
            ->add(
                'database',
                Map::new()
                    ->add(
                        'primary',
                        Map::new()
                            ->add('host', 'db-primary.internal')
                            ->add('port', '5432'),
                    )
                    ->add(
                        'replica',
                        Map::new()
                            ->add('host', 'db-replica.internal')
                            ->add('port', '5433'),
                    ),
            )
            ->add(
                'cache',
                Map::new()
                    ->add(
                        'redis',
                        Map::new()
                            ->add('host', 'redis.internal'),
                    ),
            );

        // Safe navigation with flatMap
        $primaryHost = $config
            ->get('database')
            ->flatMap(static fn(Map $db) => $db->get('primary'))
            ->flatMap(static fn(Map $primary) => $primary->get('host'));

        $this->assertSame('db-primary.internal', $primaryHost->unwrap());

        // Missing path returns None
        $missingPath = $config
            ->get('database')
            ->flatMap(static fn(Map $db) => $db->get('analytics'))
            ->flatMap(static fn(Map $analytics) => $analytics->get('host'));

        $this->assertTrue($missingPath->isNone());

        // Provide fallback with unwrapOr
        $analyticsHost = $missingPath->unwrapOr('localhost');
        $this->assertSame('localhost', $analyticsHost);
    }

    public function testMapTransformationPipeline(): void
    {
        // Simulate transforming API response headers
        $rawHeaders = Map::new()
            ->add(Str::of('Content-Type'), 'application/json; charset=utf-8')
            ->add(Str::of('X-Request-Id'), 'abc-123')
            ->add(Str::of('X-Rate-Limit-Remaining'), '42')
            ->add(Str::of('Cache-Control'), 'no-cache')
            ->add(Str::of('X-Internal-Debug'), 'verbose');

        // Extract only public headers (not X-Internal-*), lowercase keys
        $publicHeaders = $rawHeaders
            ->filter(static fn(Str $key, string $_) => !$key->startsWith('X-Internal-'));

        $this->assertSame(4, $publicHeaders->size());
        $this->assertFalse($publicHeaders->containsKey('X-Internal-Debug'));

        // Extract all values into a Sequence for processing
        $allValues = $publicHeaders->values();
        $this->assertSame(4, $allValues->size());
    }
}
