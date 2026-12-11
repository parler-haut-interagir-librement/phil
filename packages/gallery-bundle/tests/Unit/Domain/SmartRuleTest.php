<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SmartRule::class)]
final class SmartRuleTest extends TestCase
{
    public function testTheTermsAreSortedOnceEach(): void
    {
        $rule = SmartRule::of(['sunset', 'lake', 'sunset'], ['c2', 'c1']);

        self::assertSame(['lake', 'sunset'], $rule->tags);
        self::assertSame(['c1', 'c2'], $rule->categories);
        self::assertNull($rule->takenFrom);
        self::assertNull($rule->takenUntil);
        self::assertTrue($rule->namesTerms());
    }

    public function testThePeriodIsKeptInUtc(): void
    {
        $rule = SmartRule::of(takenFrom: new DateTimeImmutable('2026-07-01 00:00:00-04:00'), takenUntil: new DateTimeImmutable('2026-07-01 04:00:00 UTC'));

        self::assertSame('2026-07-01T04:00:00+00:00', $rule->takenFrom?->format(\DATE_ATOM));
        self::assertSame('2026-07-01T04:00:00+00:00', $rule->takenUntil?->format(\DATE_ATOM));
        self::assertFalse($rule->namesTerms());
    }

    public function testOnlyOneEndOfThePeriod(): void
    {
        self::assertSame('2026-08-01T00:00:00Z', SmartRule::of(takenUntil: new DateTimeImmutable('2026-08-01 UTC'))->toArray()['until']);
        self::assertSame('2026-08-01T00:00:00Z', SmartRule::of(takenFrom: new DateTimeImmutable('2026-08-01 UTC'))->toArray()['from']);
        self::assertTrue(SmartRule::of(categories: ['c1'])->namesTerms());
    }

    public function testARuleNamesSomething(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A smart album names a tag, a category or a period.');

        SmartRule::of();
    }

    public function testThePeriodEndsAfterItStarts(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains("A smart album's period ends after it starts.");

        SmartRule::of(takenFrom: new DateTimeImmutable('2026-07-02 UTC'), takenUntil: new DateTimeImmutable('2026-07-01 UTC'));
    }

    public function testThePeriodLastsAnInstantAtLeast(): void
    {
        $at = new DateTimeImmutable('2026-07-02 UTC');

        self::assertEquals($at, SmartRule::of(takenFrom: $at, takenUntil: $at)->takenUntil);
    }

    public function testTheMostTermsOfEachKind(): void
    {
        $terms = array_map(static fn (int $term): string => 't'.$term, range(1, SmartRule::MAX_TERMS));

        self::assertCount(SmartRule::MAX_TERMS, SmartRule::of($terms, $terms)->tags);
    }

    public function testTooManyTerms(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A smart album names at most 20 of each kind of term.');

        SmartRule::of(categories: array_map(static fn (int $term): string => 't'.$term, range(0, SmartRule::MAX_TERMS)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notTerms(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['a b'];
        yield 'a delete' => ["a\x7F"];
        yield 'too long' => [str_repeat('t', SmartRule::MAX_TERM_LENGTH + 1)];
    }

    #[DataProvider('notTerms')]
    public function testATermIsRefused(string $term): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A tag is identified by 1 to 64 visible characters.');

        SmartRule::of([$term]);
    }

    public function testACategoryIsNamedInItsRefusal(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A category is identified by 1 to 64 visible characters.');

        SmartRule::of(categories: ['']);
    }

    public function testATermAtItsLongest(): void
    {
        self::assertSame([str_repeat('t', SmartRule::MAX_TERM_LENGTH)], SmartRule::of([str_repeat('t', SmartRule::MAX_TERM_LENGTH)])->tags);
    }

    public function testTheStoredRuleReadsBack(): void
    {
        $stored = ['tags' => ['lake'], 'categories' => ['c1'], 'from' => '2026-07-01T00:00:00Z', 'until' => '2026-07-31T23:59:59Z'];

        self::assertSame($stored, SmartRule::fromArray($stored)->toArray());
        self::assertSame(['tags' => ['lake'], 'categories' => [], 'from' => null, 'until' => null], SmartRule::fromArray(['tags' => ['lake'], 'categories' => []])->toArray());
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function notStored(): iterable
    {
        yield 'no tags' => [['categories' => ['c1']], 'A stored smart rule lists its tags as strings.'];
        yield 'tags not a list' => [['tags' => ['a' => 'lake'], 'categories' => []], 'A stored smart rule lists its tags as strings.'];
        yield 'a tag not a string' => [['tags' => [42], 'categories' => []], 'A stored smart rule lists its tags as strings.'];
        yield 'categories not an array' => [['tags' => ['lake'], 'categories' => 'c1'], 'A stored smart rule lists its categories as strings.'];
        yield 'a date not a string' => [['tags' => [], 'categories' => [], 'from' => 20260701], 'A stored smart rule dates its period as YYYY-MM-DDTHH:MM:SSZ.'];
        yield 'a date in another format' => [['tags' => [], 'categories' => [], 'until' => '2026-07-01 00:00:00'], 'A stored smart rule dates its period as YYYY-MM-DDTHH:MM:SSZ.'];
        yield 'a date that overflows' => [['tags' => [], 'categories' => [], 'from' => '2026-02-30T00:00:00Z'], 'A stored smart rule dates its period as YYYY-MM-DDTHH:MM:SSZ.'];
        yield 'nothing named' => [['tags' => [], 'categories' => []], 'A smart album names a tag, a category or a period.'];
    }

    /**
     * @param array<array-key, mixed> $stored
     */
    #[DataProvider('notStored')]
    public function testAStoredRuleIsRefused(array $stored, string $message): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains($message);

        SmartRule::fromArray($stored);
    }
}
