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

        // Find common tags
        $commonTags = $articleTags->intersection($tutorialTags);
        $this->assertTrue($commonTags->contains('php'));
        $this->assertTrue($commonTags->contains('backend'));
        $this->assertSame(2, $commonTags->size());

        // Find tags unique to each
        $articleOnly = $articleTags->difference($tutorialTags);
        $this->assertTrue($articleOnly->contains('api'));
        $this->assertTrue($articleOnly->contains('rest'));
        $this->assertFalse($articleOnly->contains('php'));

        // Merge all tags
        $allTags = $articleTags->append($tutorialTags);
        $this->assertSame(6, $allTags->size());
    }

    public function testPermissionSystem(): void
    {
        // Simulate role-based permission checking
        $adminPerms = Set::of('read', 'write', 'delete', 'admin', 'audit');
        $editorPerms = Set::of('read', 'write');
        $viewerPerms = Set::of('read');

        // Editor permissions are a subset of admin
        $this->assertTrue($editorPerms->isSubset($adminPerms));
        $this->assertTrue($viewerPerms->isSubset($editorPerms));

        // Admin is a superset of all
        $this->assertTrue($adminPerms->isSuperset($editorPerms));
        $this->assertTrue($adminPerms->isSuperset($viewerPerms));

        // Check if a user has all required permissions
        $requiredPerms = Set::of('read', 'write');
        $this->assertTrue($requiredPerms->isSubset($editorPerms));
        $this->assertFalse($requiredPerms->isSubset($viewerPerms));

        // Promote a viewer: add write permission
        $promotedPerms = $viewerPerms->add('write');
        $this->assertTrue($requiredPerms->isSubset($promotedPerms));
    }

    public function testDeduplicationFromSequence(): void
    {
        // Deduplicate API response IDs
        $responseIds = Sequence::of(101, 102, 103, 101, 104, 102, 105, 103, 106);

        $uniqueIds = $responseIds->toSet();
        $this->assertSame(6, $uniqueIds->size());
        $this->assertTrue($uniqueIds->contains(101));
        $this->assertTrue($uniqueIds->contains(106));

        // Convert back to sorted Sequence for display
        $sortedIds = $uniqueIds->toSequence()->sort();
        $this->assertSame([101, 102, 103, 104, 105, 106], $sortedIds->toArray());
    }

    public function testSetOperationsOnCategories(): void
    {
        // Simulate product category management
        $electronics = Set::of('laptop', 'phone', 'tablet', 'headphones');
        $portable = Set::of('phone', 'tablet', 'headphones', 'smartwatch');
        $premium = Set::of('laptop', 'phone', 'smartwatch');

        // Portable AND premium
        $portablePremium = $portable->intersection($premium);
        $this->assertTrue($portablePremium->contains('phone'));
        $this->assertTrue($portablePremium->contains('smartwatch'));
        $this->assertSame(2, $portablePremium->size());

        // Electronics but NOT portable (desktop-only)
        $desktopOnly = $electronics->difference($portable);
        $this->assertTrue($desktopOnly->contains('laptop'));
        $this->assertSame(1, $desktopOnly->size());

        // Check disjoint sets
        $clothing = Set::of('shirt', 'pants', 'shoes');
        $this->assertTrue($electronics->isDisjoint($clothing));
        $this->assertFalse($electronics->isDisjoint($portable));
    }

    public function testFilterMapWithOption(): void
    {
        // Parse and validate a set of raw config values
        $rawValues = Set::of(Str::of('8080'), Str::of('invalid'), Str::of('3000'), Str::of(''), Str::of('443'), Str::of('abc'));

        $validPorts = $rawValues
            ->filterMap(
                static function(Str $value) {
                    if ($value->isEmpty() || !\is_numeric($value->toString())) {
                        return Option::none();
                    }
                    $port = $value->parseInt()->unwrap();

                    return ($port > 0 && $port <= 65535) ? Option::some($port) : Option::none();
                }
            );

        $this->assertSame(3, $validPorts->size());
        $this->assertTrue($validPorts->contains(8080));
        $this->assertTrue($validPorts->contains(3000));
        $this->assertTrue($validPorts->contains(443));
    }
}
