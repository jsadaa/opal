<?php

declare(strict_types = 1);

namespace Opal\Tests\Option\Functional;

use Opal\Collection\Map;
use Opal\Collection\Sequence;
use Opal\Option\Option;
use Opal\Result\Result;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class OptionFunctionalTest extends TestCase
{
    public function testSafeNavigationChain(): void
    {
        // Simulate nested config lookup: organization -> team -> lead -> email
        $org = Map::new()
            ->add('engineering', Map::new()
                ->add('lead', Map::new()
                    ->add('name', 'Alice')
                    ->add('email', 'alice@company.com'),
                )
                ->add('members', 5),
            )
            ->add('marketing', Map::new()
                ->add('members', 3),
            );

        // Safe navigation: engineering -> lead -> email
        $email = $org->get('engineering')
            ->flatMap(static fn(Map $team) => $team->get('lead'))
            ->flatMap(static fn(Map $lead) => $lead->get('email'));

        $this->assertSame('alice@company.com', $email->unwrap());

        // Marketing has no lead — flatMap short-circuits to None
        $marketingLead = $org->get('marketing')
            ->flatMap(static fn(Map $team) => $team->get('lead'))
            ->flatMap(static fn(Map $lead) => $lead->get('email'));

        $this->assertTrue($marketingLead->isNone());

        // Non-existent department
        $ghost = $org->get('sales')
            ->flatMap(static fn(Map $team) => $team->get('lead'));

        $this->assertTrue($ghost->isNone());
    }

    public function testDefaultValuePatterns(): void
    {
        $config = Map::new()
            ->add('port', 8080)
            ->add('host', 'localhost');

        // unwrapOr for simple defaults
        $port = $config->get('port')->unwrapOr(3000);
        $this->assertSame(8080, $port);

        $timeout = $config->get('timeout')->unwrapOr(30);
        $this->assertSame(30, $timeout);

        // or() for chaining Option fallbacks
        $primary = Option::none();
        $secondary = Option::some('fallback-host');
        $result = $primary->or($secondary);
        $this->assertSame('fallback-host', $result->unwrap());

        // orElse() for lazy computation
        $cached = Option::none();
        $computed = $cached->orElse(static fn() => Option::some(42));
        $this->assertSame(42, $computed->unwrap());
    }

    public function testFilterAndTransform(): void
    {
        // Simulate validating and transforming user input
        $rawAge = Option::some('25');

        // Parse, validate range, transform
        $validAge = $rawAge
            ->map(static fn(string $s) => (int) $s)
            ->filter(static fn(int $age) => $age >= 18 && $age <= 120)
            ->map(static fn(int $age) => ['age' => $age, 'category' => $age < 30 ? 'young' : 'adult']);

        $this->assertTrue($validAge->isSome());
        $this->assertSame('young', $validAge->unwrap()['category']);

        // Invalid age gets filtered out
        $invalidAge = Option::some('15')
            ->map(static fn(string $s) => (int) $s)
            ->filter(static fn(int $age) => $age >= 18);

        $this->assertTrue($invalidAge->isNone());
    }

    public function testOptionToResultBridge(): void
    {
        // Simulate a user lookup that returns Option, bridged to Result for error reporting
        $users = Map::new()
            ->add('alice', ['name' => 'Alice', 'role' => 'admin'])
            ->add('bob', ['name' => 'Bob', 'role' => 'editor']);

        // Found user: Option -> Result (Ok)
        $aliceResult = $users->get('alice')
            ->toResult(new \RuntimeException('User not found'));

        $this->assertTrue($aliceResult->isOk());
        $this->assertSame('Alice', $aliceResult->unwrap()['name']);

        // Missing user: Option -> Result (Err)
        $missingResult = $users->get('charlie')
            ->toResult(new \RuntimeException('User not found: charlie'));

        $this->assertTrue($missingResult->isErr());

        // Chain Result operations after the bridge
        $adminName = $users->get('alice')
            ->toResult(new \RuntimeException('Not found'))
            ->flatMap(static fn(array $user) => $user['role'] === 'admin'
                ? Result::ok($user['name'])
                : Result::err(new \RuntimeException('Not an admin')),
            );

        $this->assertSame('Alice', $adminName->unwrap());

        // Non-admin path
        $bobAdmin = $users->get('bob')
            ->toResult(new \RuntimeException('Not found'))
            ->flatMap(static fn(array $user) => $user['role'] === 'admin'
                ? Result::ok($user['name'])
                : Result::err(new \RuntimeException('Not an admin')),
            );

        $this->assertTrue($bobAdmin->isErr());
    }

    public function testSequenceWithOptionComposition(): void
    {
        // Sequence::filterMap and findMap demonstrate Option composition
        $rawScores = Sequence::of('85', 'invalid', '92', '', '78', 'abc', '95');

        // filterMap: parse valid scores, skip invalid ones
        $validScores = $rawScores->filterMap(static function(string $raw) {
            if ($raw === '' || !Str::of($raw)->isNumeric()) {
                return Option::none();
            }

            return Option::some((int) $raw);
        });

        $this->assertSame(4, $validScores->size());
        $this->assertSame([85, 92, 78, 95], $validScores->toArray());

        // findMap: find first high score (>90)
        $firstHighScore = $rawScores->findMap(static function(string $raw) {
            if (!Str::of($raw)->isNumeric()) {
                return Option::none();
            }
            $score = (int) $raw;

            return $score > 90 ? Option::some($score) : Option::none();
        });

        $this->assertSame(92, $firstHighScore->unwrap());
    }

    public function testMatchForExhaustiveHandling(): void
    {
        // match() forces handling both Some and None — no forgotten branches
        $config = Map::new()->add('port', 8080);

        $portMessage = $config->get('port')->match(
            static fn(int $port) => "Listening on port $port",
            static fn() => 'Using default port 3000',
        );
        $this->assertSame('Listening on port 8080', $portMessage);

        $timeoutMessage = $config->get('timeout')->match(
            static fn(int $t) => "Timeout: {$t}s",
            static fn() => 'Timeout: 30s (default)',
        );
        $this->assertSame('Timeout: 30s (default)', $timeoutMessage);
    }
}
