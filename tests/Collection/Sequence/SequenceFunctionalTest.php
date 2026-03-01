<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Sequence\Functional;

use Opal\Collection\Sequence;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class SequenceFunctionalTest extends TestCase
{
    public function testComplexNumberProcessing(): void
    {
        $numbers = Sequence::of(1, -2, 3, -4, 5, -6, 7, -8, 9, -10);

        $result = $numbers
            ->map(static fn($n) => \abs($n))
            ->filter(static fn($n) => $n % 2 === 0)
            ->map(static fn($n) => $n * 2)
            ->fold(static fn($sum, $n) => $sum + $n, 0);

        $this->assertSame(60, $result);
    }

    public function testTextProcessing(): void
    {
        $sentences = Sequence::of(
            Str::of('Hello world'),
            Str::of('PHP is great'),
            Str::of('Simple collections'),
            Str::of('Sequence implementation'),
            Str::of('Functional programming'),
        );

        $result = $sentences
            ->flatMap(static fn(Str $sentence) => $sentence->split(' '))
            ->filter(static fn(Str $word) => $word->size() > 4)
            ->map(static fn(Str $word) => $word->toUppercase())
            ->sortBy(static fn(Str $a, Str $b) => $a->size() <=> $b->size())
            ->fold(static fn(string $acc, Str $word) => $acc !== '' ? "$acc, {$word->toString()}" : $word->toString(), '');

        $this->assertSame('HELLO, WORLD, GREAT, SIMPLE, SEQUENCE, FUNCTIONAL, COLLECTIONS, PROGRAMMING, IMPLEMENTATION', $result);
    }

    public function testComplexObjectManipulation(): void
    {
        $users = Sequence::of(
            $this->createUser('Alice', 28, ['PHP', 'JavaScript', 'Python']),
            $this->createUser('Bob', 22, ['Java', 'C#']),
            $this->createUser('Charlie', 35, ['Rust', 'Go', 'C++']),
            $this->createUser('David', 42, ['PHP', 'Ruby']),
            $this->createUser('Eve', 19, ['JavaScript', 'TypeScript']),
        );

        // Find users who know PHP, are older than 25, get their names, and join them
        $phpDevelopers = $users
            ->filter(static fn($user) => $user->age > 25)
            ->filter(static fn($user) => \in_array('PHP', $user->skills, true))
            ->map(static fn($user) => $user->name)
            ->fold(static fn($acc, $name) => $acc ? "$acc and $name" : $name, '');

        $this->assertSame('Alice and David', $phpDevelopers);

        $uniqueSkillCount = $users
            ->flatMap(static fn($user) => $user->skills)
            ->unique()
            ->size();

        $this->assertSame(10, $uniqueSkillCount);
    }

    public function testDataTransformationPipeline(): void
    {
        // Raw data: [userId, amount, status]
        $transactions = Sequence::of(
            [1, 100.0, 'completed'],
            [2, 150.0, 'pending'],
            [1, 200.0, 'completed'],
            [3, 50.0, 'failed'],
            [2, 75.0, 'completed'],
            [1, 125.0, 'pending'],
            [3, 100.0, 'completed'],
        );

        $completedTransactions = $transactions
            ->filter(static fn($tx) => $tx[2] === 'completed')
            ->map(static fn($tx) => (object)['userId' => $tx[0], 'amount' => $tx[1]]);

        $userIds = $completedTransactions
            ->map(static fn($tx) => $tx->userId)
            ->unique();

        $userSummaries = $userIds
            ->map(
                static function($userId) use ($completedTransactions) {
                    $userTransactions = $completedTransactions
                        ->filter(static fn($tx) => $tx->userId === $userId);

                    $totalAmount = $userTransactions
                        ->map(static fn($tx) => $tx->amount)
                        ->fold(static fn($sum, $amount) => $sum + $amount, 0);

                    return (object)[
                        'userId' => $userId,
                        'totalAmount' => $totalAmount,
                    ];
                },
            )
            ->sortBy(static fn($a, $b) => $b->totalAmount <=> $a->totalAmount);

        $this->assertSame(3, $userSummaries->size());

        $firstUser = $userSummaries
            ->get(0)
            ->match(static fn($u) => $u, static fn() => null);

        $this->assertSame(1, $firstUser->userId);
        $this->assertSame(300.0, $firstUser->totalAmount);

        $secondUser = $userSummaries
            ->get(1)
            ->match(static fn($u) => $u, static fn() => null);

        $this->assertSame(3, $secondUser->userId);
        $this->assertSame(100.0, $secondUser->totalAmount);

        $thirdUser = $userSummaries
            ->get(2)
            ->match(static fn($u) => $u, static fn() => null);

        $this->assertSame(2, $thirdUser->userId);
        $this->assertSame(75.0, $thirdUser->totalAmount);
    }

    public function testSlidingWindowAnalysis(): void
    {
        // Sample time series data (e.g., stock prices)
        $timeSeriesData = Sequence::of(10, 12, 15, 14, 13, 17, 19, 20, 18, 22);

        // Calculate moving averages using windows
        $movingAverages = $timeSeriesData
            ->windows(3)
            ->map(static function($window) {
                // Calculate average of each window
                return $window->fold(static fn($sum, $value) => $sum + $value, 0) / $window->size();
            });

        // Expected moving averages: (10+12+15)/3, (12+15+14)/3, etc.
        $expectedAverages = [
            (10 + 12 + 15) / 3,
            (12 + 15 + 14) / 3,
            (15 + 14 + 13) / 3,
            (14 + 13 + 17) / 3,
            (13 + 17 + 19) / 3,
            (17 + 19 + 20) / 3,
            (19 + 20 + 18) / 3,
            (20 + 18 + 22) / 3,
        ];

        $this->assertSame(\count($expectedAverages), $movingAverages->size());

        for ($i = 0; $i < \count($expectedAverages); $i++) {
            $actual = $movingAverages
                ->get($i)
                ->match(static fn($v) => $v, static fn() => null);

            $this->assertEqualsWithDelta($expectedAverages[$i], $actual, 0.001);
        }

        // Find local maxima in the time series (points where the value is higher than both neighbors)
        $localMaxima = $timeSeriesData
            ->windows(3)
            ->filter(
                static function($window) {
                    $values = $window->toArray();

                    return $values[1] > $values[0] && $values[1] > $values[2];
                },
            )
            ->map(
                static function($window) {
                    $values = $window->toArray();

                    return $values[1]; // Return the middle value (the local maximum)
                },
            );

        $this->assertSame([15, 20], $localMaxima->toArray());
    }

    public function testNestedDataProcessing(): void
    {
        $departments = Sequence::of(
            [
                'name' => 'Engineering',
                'employees' => Sequence::of(
                    ['name' => 'Alice', 'salary' => 85000, 'skills' => ['PHP', 'SQL', 'JavaScript']],
                    ['name' => 'Bob', 'salary' => 92000, 'skills' => ['Java', 'Python', 'Kubernetes']],
                    ['name' => 'Charlie', 'salary' => 78000, 'skills' => ['PHP', 'DevOps', 'AWS']],
                ),
            ],
            [
                'name' => 'Marketing',
                'employees' => Sequence::of(
                    ['name' => 'David', 'salary' => 72000, 'skills' => ['SEO', 'Content', 'Analytics']],
                    ['name' => 'Eve', 'salary' => 68000, 'skills' => ['Social Media', 'Copywriting']],
                ),
            ],
            [
                'name' => 'Product',
                'employees' => Sequence::of(
                    ['name' => 'Frank', 'salary' => 89000, 'skills' => ['UX', 'Agile', 'Jira']],
                    ['name' => 'Grace', 'salary' => 95000, 'skills' => ['Product Strategy', 'Data Analysis']],
                    ['name' => 'Heidi', 'salary' => 82000, 'skills' => ['UX', 'UI', 'User Research']],
                ),
            ],
        );

        // Task 1: Find the average salary across all departments
        $allEmployees = $departments->flatMap(static fn($dept) => $dept['employees']);

        $totalSalary = $allEmployees->fold(static fn(int $sum, array $emp) => $sum + $emp['salary'], 0);
        $averageSalary = $totalSalary / $allEmployees->size();

        $this->assertEqualsWithDelta(82625, $averageSalary, 0.01);

        // Task 2: Find employees who know PHP and have above-average salary
        $highPaidPhpDevs = $departments
            ->flatMap(static fn($dept) => $dept['employees'])
            ->filter(static fn($emp) => \in_array('PHP', $emp['skills'], true))
            ->filter(static fn($emp) => $emp['salary'] > $averageSalary)
            ->map(static fn($emp) => $emp['name'])
            ->toArray();

        $this->assertSame(['Alice'], $highPaidPhpDevs);

        // Task 3: Count employees per department with salary > 80K
        $highPaidCountByDept = $departments
            ->map(
                static function($dept) {
                    $highPaidCount = $dept['employees']
                        ->filter(static fn($emp) => $emp['salary'] > 80000)
                        ->size();

                    return [
                        'department' => $dept['name'],
                        'highPaidCount' => $highPaidCount,
                    ];
                },
            )
            ->sortBy(static fn($a, $b) => $b['highPaidCount'] <=> $a['highPaidCount'])
            ->toArray();

        $this->assertCount(3, $highPaidCountByDept);

        $highPaidCountSeq = Sequence::ofArray($highPaidCountByDept);

        $topDepts = $highPaidCountSeq->filter(static fn($dept) => $dept['highPaidCount'] > 0);
        $this->assertSame(2, $topDepts->size());

        $deptNames = $highPaidCountSeq->map(static fn($dept) => $dept['department']);
        $this->assertTrue($deptNames->contains('Product'));
        $this->assertTrue($deptNames->contains('Engineering'));

        // Task 4: Get all unique skills across the company
        $allUniqueSkills = $departments
            ->flatMap(static fn($dept) => $dept['employees'])
            ->flatMap(static fn($emp) => $emp['skills'])
            ->unique()
            ->sort()
            ->toArray();

        $this->assertCount(20, $allUniqueSkills);
        $this->assertContains('PHP', $allUniqueSkills);
        $this->assertContains('UX', $allUniqueSkills);
    }

    private function createUser(string $name, int $age, array $skills): object
    {
        return (object)[
            'name' => $name,
            'age' => $age,
            'skills' => $skills,
        ];
    }
}
