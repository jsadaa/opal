<?php

declare(strict_types = 1);

namespace Opal\Tests\Option\Unit;

use Opal\Option\Exception\UnwrapError;
use Opal\Option\Option;
use PHPUnit\Framework\TestCase;

final class OptionTest extends TestCase
{
    // --- isSome / isNone ---

    public function testIsSomeReturnsTrueForSome(): void
    {
        $option = Option::some(42);

        $this->assertTrue($option->isSome());
    }

    public function testIsSomeReturnsFalseForNone(): void
    {
        $option = Option::none();

        $this->assertFalse($option->isSome());
    }

    public function testIsNoneReturnsTrueForNone(): void
    {
        $option = Option::none();

        $this->assertTrue($option->isNone());
    }

    public function testIsNoneReturnsFalseForSome(): void
    {
        $option = Option::some(42);

        $this->assertFalse($option->isNone());
    }

    // --- unwrap ---

    public function testUnwrapReturnsSomeValue(): void
    {
        $option = Option::some(42);

        $this->assertSame(42, $option->unwrap());
    }

    public function testUnwrapThrowsOnNone(): void
    {
        $option = Option::none();

        $this->expectException(UnwrapError::class);
        $this->expectExceptionMessage('Cannot call unwrap() on None');

        $option->unwrap();
    }

    // --- unwrapOr ---

    public function testUnwrapOrReturnsValueForSome(): void
    {
        $option = Option::some(42);

        $this->assertSame(42, $option->unwrapOr(0));
    }

    public function testUnwrapOrReturnsDefaultForNone(): void
    {
        $option = Option::none();

        $this->assertSame(0, $option->unwrapOr(0));
    }

    // --- unwrapOrElse ---

    public function testUnwrapOrElseReturnsValueForSome(): void
    {
        $option = Option::some(42);

        $this->assertSame(42, $option->unwrapOrElse(static fn() => 0));
    }

    public function testUnwrapOrElseCallsCallableForNone(): void
    {
        $option = Option::none();

        $this->assertSame(99, $option->unwrapOrElse(static fn() => 99));
    }

    public function testUnwrapOrElseDoesNotCallCallableForSome(): void
    {
        $called = false;
        $option = Option::some(42);

        $option->unwrapOrElse(static function() use (&$called) {
            $called = true;

            return 0;
        });

        $this->assertFalse($called);
    }

    // --- isSomeAnd ---

    public function testIsSomeAndReturnsTrueWhenPredicateMatches(): void
    {
        $option = Option::some(42);

        $this->assertTrue($option->isSomeAnd(static fn(int $v) => $v > 10));
    }

    public function testIsSomeAndReturnsFalseWhenPredicateFails(): void
    {
        $option = Option::some(3);

        $this->assertFalse($option->isSomeAnd(static fn(int $v) => $v > 10));
    }

    public function testIsSomeAndReturnsFalseForNone(): void
    {
        $option = Option::none();

        $this->assertFalse($option->isSomeAnd(static fn(int $v) => true));
    }

    // --- isNoneOr ---

    public function testIsNoneOrReturnsTrueForNone(): void
    {
        $option = Option::none();

        $this->assertTrue($option->isNoneOr(static fn(int $v) => false));
    }

    public function testIsNoneOrReturnsTrueWhenPredicateMatches(): void
    {
        $option = Option::some(42);

        $this->assertTrue($option->isNoneOr(static fn(int $v) => $v > 10));
    }

    public function testIsNoneOrReturnsFalseWhenPredicateFails(): void
    {
        $option = Option::some(3);

        $this->assertFalse($option->isNoneOr(static fn(int $v) => $v > 10));
    }

    // --- match ---

    public function testMatchCallsSomeBranchForSome(): void
    {
        $option = Option::some(5);

        $result = $option->match(
            static fn(int $v) => $v * 2,
            static fn() => 0,
        );

        $this->assertSame(10, $result);
    }

    public function testMatchCallsNoneBranchForNone(): void
    {
        $option = Option::none();

        $result = $option->match(
            static fn(int $v) => $v * 2,
            static fn() => 0,
        );

        $this->assertSame(0, $result);
    }

    public function testMatchCanReturnDifferentTypes(): void
    {
        $some = Option::some(42);
        $none = Option::none();

        $someResult = $some->match(
            static fn(int $v) => "value: {$v}",
            static fn() => 'empty',
        );
        $noneResult = $none->match(
            static fn(int $v) => "value: {$v}",
            static fn() => 'empty',
        );

        $this->assertSame('value: 42', $someResult);
        $this->assertSame('empty', $noneResult);
    }

    // --- map ---

    public function testMapTransformsSomeValue(): void
    {
        $option = Option::some(5);

        $mapped = $option->map(static fn(int $v) => $v * 3);

        $this->assertTrue($mapped->isSome());
        $this->assertSame(15, $mapped->unwrap());
    }

    public function testMapReturnsNoneForNone(): void
    {
        $option = Option::none();

        $mapped = $option->map(static fn(int $v) => $v * 3);

        $this->assertTrue($mapped->isNone());
    }

    public function testMapCanChangeType(): void
    {
        $option = Option::some(42);

        $mapped = $option->map(static fn(int $v) => "num:{$v}");

        $this->assertTrue($mapped->isSome());
        $this->assertSame('num:42', $mapped->unwrap());
    }

    // --- mapOr ---

    public function testMapOrTransformsSomeValue(): void
    {
        $option = Option::some(5);

        $result = $option->mapOr(static fn(int $v) => $v * 2, 0);

        $this->assertSame(10, $result);
    }

    public function testMapOrReturnsDefaultForNone(): void
    {
        $option = Option::none();

        $result = $option->mapOr(static fn(int $v) => $v * 2, 0);

        $this->assertSame(0, $result);
    }

    // --- mapOrElse ---

    public function testMapOrElseTransformsSomeValue(): void
    {
        $option = Option::some(5);

        $result = $option->mapOrElse(
            static fn(int $v) => $v * 2,
            static fn() => 0,
        );

        $this->assertSame(10, $result);
    }

    public function testMapOrElseCallsDefaultForNone(): void
    {
        $option = Option::none();

        $result = $option->mapOrElse(
            static fn(int $v) => $v * 2,
            static fn() => 99,
        );

        $this->assertSame(99, $result);
    }

    public function testMapOrElseDoesNotCallDefaultForSome(): void
    {
        $called = false;
        $option = Option::some(5);

        $option->mapOrElse(
            static fn(int $v) => $v * 2,
            static function() use (&$called) {
                $called = true;

                return 0;
            },
        );

        $this->assertFalse($called);
    }

    // --- filter ---

    public function testFilterRetainsSomeWhenPredicateMatches(): void
    {
        $option = Option::some(42);

        $filtered = $option->filter(static fn(int $v) => $v > 10);

        $this->assertTrue($filtered->isSome());
        $this->assertSame(42, $filtered->unwrap());
    }

    public function testFilterReturnsNoneWhenPredicateFails(): void
    {
        $option = Option::some(3);

        $filtered = $option->filter(static fn(int $v) => $v > 10);

        $this->assertTrue($filtered->isNone());
    }

    public function testFilterReturnsNoneForNone(): void
    {
        $option = Option::none();

        $filtered = $option->filter(static fn(int $v) => true);

        $this->assertTrue($filtered->isNone());
    }

    // --- flatten ---

    public function testFlattenUnwrapsNestedSome(): void
    {
        $nested = Option::some(Option::some(42));

        $flattened = $nested->flatten();

        $this->assertTrue($flattened->isSome());
        $this->assertSame(42, $flattened->unwrap());
    }

    public function testFlattenUnwrapsNestedNone(): void
    {
        $nested = Option::some(Option::none());

        $flattened = $nested->flatten();

        $this->assertTrue($flattened->isNone());
    }

    public function testFlattenReturnsNoneForNone(): void
    {
        $option = Option::none();

        $flattened = $option->flatten();

        $this->assertTrue($flattened->isNone());
    }

    public function testFlattenOnlyRemovesOneLevel(): void
    {
        $deeplyNested = Option::some(Option::some(Option::some(42)));

        $flattened = $deeplyNested->flatten();

        $this->assertTrue($flattened->isSome());
        $inner = $flattened->unwrap();
        $this->assertInstanceOf(Option::class, $inner);
        $this->assertSame(42, $inner->unwrap());
    }

    public function testFlattenLeavesNonOptionValueUntouched(): void
    {
        $option = Option::some(42);

        $flattened = $option->flatten();

        $this->assertTrue($flattened->isSome());
        $this->assertSame(42, $flattened->unwrap());
    }

    // --- or ---

    public function testOrReturnsSelfWhenSome(): void
    {
        $a = Option::some(1);
        $b = Option::some(2);

        $result = $a->or($b);

        $this->assertTrue($result->isSome());
        $this->assertSame(1, $result->unwrap());
    }

    public function testOrReturnsOtherWhenNone(): void
    {
        $a = Option::none();
        $b = Option::some(2);

        $result = $a->or($b);

        $this->assertTrue($result->isSome());
        $this->assertSame(2, $result->unwrap());
    }

    public function testOrReturnsNoneWhenBothNone(): void
    {
        $a = Option::none();
        $b = Option::none();

        $result = $a->or($b);

        $this->assertTrue($result->isNone());
    }

    // --- orElse ---

    public function testOrElseReturnsSelfWhenSome(): void
    {
        $option = Option::some(1);

        $result = $option->orElse(static fn() => Option::some(2));

        $this->assertTrue($result->isSome());
        $this->assertSame(1, $result->unwrap());
    }

    public function testOrElseCallsCallableWhenNone(): void
    {
        $option = Option::none();

        $result = $option->orElse(static fn() => Option::some(99));

        $this->assertTrue($result->isSome());
        $this->assertSame(99, $result->unwrap());
    }

    public function testOrElseDoesNotCallCallableWhenSome(): void
    {
        $called = false;
        $option = Option::some(1);

        $option->orElse(static function() use (&$called) {
            $called = true;

            return Option::some(2);
        });

        $this->assertFalse($called);
    }

    public function testOrElseChaining(): void
    {
        $result = Option::none()
            ->orElse(static fn() => Option::none())
            ->orElse(static fn() => Option::some(42))
            ->orElse(static fn() => Option::some(99));

        $this->assertTrue($result->isSome());
        $this->assertSame(42, $result->unwrap());
    }

    // --- flatMap ---

    public function testFlatMapAppliesCallbackToSome(): void
    {
        $option = Option::some(5);

        $result = $option->flatMap(static fn(int $v) => Option::some($v * 2));

        $this->assertTrue($result->isSome());
        $this->assertSame(10, $result->unwrap());
    }

    public function testFlatMapReturnsNoneForNone(): void
    {
        $option = Option::none();

        $result = $option->flatMap(static fn(int $v) => Option::some($v * 2));

        $this->assertTrue($result->isNone());
    }

    public function testFlatMapCanReturnNone(): void
    {
        $option = Option::some(5);

        $result = $option->flatMap(static fn(int $v) => Option::none());

        $this->assertTrue($result->isNone());
    }

    public function testFlatMapChaining(): void
    {
        $result = Option::some(2)
            ->flatMap(static fn(int $v) => Option::some($v + 3))
            ->flatMap(static fn(int $v) => Option::some($v * 10));

        $this->assertTrue($result->isSome());
        $this->assertSame(50, $result->unwrap());
    }

    public function testFlatMapChainingShortCircuitsOnNone(): void
    {
        $thirdCalled = false;

        $result = Option::some(2)
            ->flatMap(static fn(int $v) => Option::none())
            ->flatMap(static function(int $v) use (&$thirdCalled) {
                $thirdCalled = true;

                return Option::some($v * 10);
            });

        $this->assertTrue($result->isNone());
        $this->assertFalse($thirdCalled);
    }

    // --- inspect ---

    public function testInspectCallsCallbackForSome(): void
    {
        $inspected = null;
        $option = Option::some(42);

        $returned = $option->inspect(static function(int $v) use (&$inspected) {
            $inspected = $v;
        });

        $this->assertSame(42, $inspected);
        $this->assertTrue($returned->isSome());
        $this->assertSame(42, $returned->unwrap());
    }

    public function testInspectDoesNotCallCallbackForNone(): void
    {
        $called = false;
        $option = Option::none();

        $returned = $option->inspect(static function(int $v) use (&$called) {
            $called = true;
        });

        $this->assertFalse($called);
        $this->assertTrue($returned->isNone());
    }

    public function testInspectDoesNotAlterValue(): void
    {
        $option = Option::some(42);

        $returned = $option->inspect(static fn(int $v) => $v * 100);

        $this->assertSame(42, $returned->unwrap());
    }

    // --- toResult ---

    public function testToResultReturnsOkResultForSome(): void
    {
        $option = Option::some(42);

        $result = $option->toResult('missing');

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testToResultReturnsErrResultForNone(): void
    {
        $option = Option::none();

        $result = $option->toResult('missing');

        $this->assertTrue($result->isErr());
        $this->assertSame('missing', $result->unwrapErr());
    }

    // --- toResultOrElse ---

    public function testToResultOrElseReturnsOkResultForSome(): void
    {
        $option = Option::some(42);

        $result = $option->toResultOrElse(static fn() => 'missing');

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testToResultOrElseReturnsErrResultForNone(): void
    {
        $option = Option::none();

        $result = $option->toResultOrElse(static fn() => 'computed error');

        $this->assertTrue($result->isErr());
        $this->assertSame('computed error', $result->unwrapErr());
    }

    public function testToResultOrElseDoesNotCallCallableForSome(): void
    {
        $called = false;
        $option = Option::some(42);

        $option->toResultOrElse(static function() use (&$called) {
            $called = true;

            return 'error';
        });

        $this->assertFalse($called);
    }

    // --- Edge cases: Some with null and false values ---

    public function testSomeWithNullValue(): void
    {
        $option = Option::some(null);

        $this->assertTrue($option->isSome());
        $this->assertFalse($option->isNone());
        $this->assertNull($option->unwrap());
    }

    public function testSomeWithFalseValue(): void
    {
        $option = Option::some(false);

        $this->assertTrue($option->isSome());
        $this->assertFalse($option->unwrap());
    }

    public function testSomeWithZeroValue(): void
    {
        $option = Option::some(0);

        $this->assertTrue($option->isSome());
        $this->assertSame(0, $option->unwrap());
    }

    public function testSomeWithEmptyString(): void
    {
        $option = Option::some('');

        $this->assertTrue($option->isSome());
        $this->assertSame('', $option->unwrap());
    }

    // --- Monadic composition scenarios ---

    public function testFlatMapWithOrElseCombination(): void
    {
        $safeDivide = static fn(int $a, int $b): Option => $b === 0 ? Option::none() : Option::some(\intdiv($a, $b));

        $result = Option::some(100)
            ->flatMap(static fn(int $v) => $safeDivide($v, 5))
            ->flatMap(static fn(int $v) => $safeDivide($v, 2))
            ->orElse(static fn() => Option::some(-1));

        $this->assertSame(10, $result->unwrap());
    }

    public function testFlatMapWithOrElseFallback(): void
    {
        $safeDivide = static fn(int $a, int $b): Option => $b === 0 ? Option::none() : Option::some(\intdiv($a, $b));

        $result = Option::some(100)
            ->flatMap(static fn(int $v) => $safeDivide($v, 0))
            ->orElse(static fn() => Option::some(-1));

        $this->assertSame(-1, $result->unwrap());
    }

    public function testMapThenFilterThenUnwrapOr(): void
    {
        $result = Option::some(3)
            ->map(static fn(int $v) => $v * 2)
            ->filter(static fn(int $v) => $v > 10)
            ->unwrapOr(0);

        $this->assertSame(0, $result);
    }

    public function testMapThenFilterThenUnwrapOrWithMatchingPredicate(): void
    {
        $result = Option::some(10)
            ->map(static fn(int $v) => $v * 2)
            ->filter(static fn(int $v) => $v > 10)
            ->unwrapOr(0);

        $this->assertSame(20, $result);
    }

    public function testInspectInChain(): void
    {
        $log = [];

        $result = Option::some(5)
            ->inspect(static function(int $v) use (&$log) { $log[] = "start:{$v}"; })
            ->map(static fn(int $v) => $v * 2)
            ->inspect(static function(int $v) use (&$log) { $log[] = "after_map:{$v}"; })
            ->filter(static fn(int $v) => $v > 5)
            ->inspect(static function(int $v) use (&$log) { $log[] = "after_filter:{$v}"; })
            ->unwrap();

        $this->assertSame(10, $result);
        $this->assertSame(['start:5', 'after_map:10', 'after_filter:10'], $log);
    }

    public function testToResultAfterMapChain(): void
    {
        $result = Option::some(21)
            ->map(static fn(int $v) => $v * 2)
            ->toResult('no value');

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testToResultOrElseAfterFilterChain(): void
    {
        $result = Option::some(3)
            ->filter(static fn(int $v) => $v > 100)
            ->toResultOrElse(static fn() => 'too small');

        $this->assertTrue($result->isErr());
        $this->assertSame('too small', $result->unwrapErr());
    }

    public function testDoubleFlattenOnTriplyNestedOption(): void
    {
        $triply = Option::some(Option::some(Option::some(42)));

        $result = $triply->flatten()->flatten();

        $this->assertTrue($result->isSome());
        $this->assertSame(42, $result->unwrap());
    }

    // --- from ---

    public function testFromWithNonNullValueReturnsSome(): void
    {
        $option = Option::from(42);

        $this->assertTrue($option->isSome());
        $this->assertSame(42, $option->unwrap());
    }

    public function testFromWithNullReturnsNone(): void
    {
        $option = Option::from(null);

        $this->assertTrue($option->isNone());
    }

    public function testFromWithZeroReturnsSome(): void
    {
        $option = Option::from(0);

        $this->assertTrue($option->isSome());
        $this->assertSame(0, $option->unwrap());
    }

    public function testFromWithFalseReturnsSome(): void
    {
        $option = Option::from(false);

        $this->assertTrue($option->isSome());
        $this->assertFalse($option->unwrap());
    }

    public function testFromWithEmptyStringReturnsSome(): void
    {
        $option = Option::from('');

        $this->assertTrue($option->isSome());
        $this->assertSame('', $option->unwrap());
    }

    public function testFromWithObjectReturnsSome(): void
    {
        $obj = new \stdClass();
        $option = Option::from($obj);

        $this->assertTrue($option->isSome());
        $this->assertSame($obj, $option->unwrap());
    }
}
