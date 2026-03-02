<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Set\Functional;

use Opal\Collection\Sequence;
use Opal\Collection\Set;
use Opal\Option\Option;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class SetFunctionalTest extends TestCase
{
    public function testTagManagement(): void
    {
        // Simulate a content tagging system
        $articleTags = Set::of('php', 'backend', 'api', 'rest');
        $tutorialTags = Set::of('php', 'beginner', 'tutorial', 'backend');

        $commonTags = $articleTags->intersection($tutorialTags);
        $this->assertTrue($commonTags->contains('php'));
        $this->assertTrue($commonTags->contains('backend'));
        $this->assertSame(2, $commonTags->size());

        $articleOnly = $articleTags->difference($tutorialTags);
        $this->assertTrue($articleOnly->contains('api'));
        $this->assertTrue($articleOnly->contains('rest'));
        $this->assertFalse($articleOnly->contains('php'));

        $allTags = $articleTags->append($tutorialTags);
        $this->assertSame(6, $allTags->size());
    }

    public function testPermissionSystem(): void
    {
        // Simulate role-based permission checking
        $adminPerms = Set::of('read', 'write', 'delete', 'admin', 'audit');
        $editorPerms = Set::of('read', 'write');
        $viewerPerms = Set::of('read');

        $this->assertTrue($editorPerms->isSubset($adminPerms));
        $this->assertTrue($viewerPerms->isSubset($editorPerms));

        $this->assertTrue($adminPerms->isSuperset($editorPerms));
        $this->assertTrue($adminPerms->isSuperset($viewerPerms));

        $requiredPerms = Set::of('read', 'write');
        $this->assertTrue($requiredPerms->isSubset($editorPerms));
        $this->assertFalse($requiredPerms->isSubset($viewerPerms));

        $promotedPerms = $viewerPerms->add('write');
        $this->assertTrue($requiredPerms->isSubset($promotedPerms));
    }

    public function testDeduplicationFromSequence(): void
    {
        $responseIds = Sequence::of(101, 102, 103, 101, 104, 102, 105, 103, 106);

        $uniqueIds = $responseIds->toSet();
        $this->assertSame(6, $uniqueIds->size());
        $this->assertTrue($uniqueIds->contains(101));
        $this->assertTrue($uniqueIds->contains(106));

        $sortedIds = $uniqueIds->toSequence()->sort();
        $this->assertSame([101, 102, 103, 104, 105, 106], $sortedIds->toArray());
    }

    public function testSetOperationsOnCategories(): void
    {
        $electronics = Set::of('laptop', 'phone', 'tablet', 'headphones');
        $portable = Set::of('phone', 'tablet', 'headphones', 'smartwatch');
        $premium = Set::of('laptop', 'phone', 'smartwatch');

        $portablePremium = $portable->intersection($premium);
        $this->assertTrue($portablePremium->contains('phone'));
        $this->assertTrue($portablePremium->contains('smartwatch'));
        $this->assertSame(2, $portablePremium->size());

        $desktopOnly = $electronics->difference($portable);
        $this->assertTrue($desktopOnly->contains('laptop'));
        $this->assertSame(1, $desktopOnly->size());

        $clothing = Set::of('shirt', 'pants', 'shoes');
        $this->assertTrue($electronics->isDisjoint($clothing));
        $this->assertFalse($electronics->isDisjoint($portable));
    }

    public function testFilterMapWithOption(): void
    {
        // Parse and validate a set of raw config values
        $rawValues = Set::of(
            Str::of('8080'),
            Str::of('invalid'),
            Str::of('3000'),
            Str::of(''),
            Str::of('443'),
            Str::of('abc'),
        );

        $validPorts = $rawValues
            ->filterMap(
                static function(Str $value) {
                    if ($value->isEmpty() || !$value->isNumeric()) {
                        return Option::none();
                    }

                    $port = $value
                        ->parseInt()
                        ->unwrapOr(-1);

                    return ($port > 0 && $port <= 65535) ? Option::some($port) : Option::none();
                },
            );

        $this->assertSame(3, $validPorts->size());
        $this->assertTrue($validPorts->contains(8080));
        $this->assertTrue($validPorts->contains(3000));
        $this->assertTrue($validPorts->contains(443));
    }
}
