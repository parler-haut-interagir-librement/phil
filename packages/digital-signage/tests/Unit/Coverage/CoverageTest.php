<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Coverage;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DigitalSignage\Coverage\Coverage;
use Phil\DigitalSignage\Coverage\CoverageBoard;
use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Coverage\PostStatus;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Tests\Support\Make;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Post::class)]
#[CoversClass(PostStatus::class)]
#[CoversClass(Coverage::class)]
#[CoversClass(CoverageBoard::class)]
#[CoversClass(InvalidSignage::class)]
final class CoverageTest extends TestCase
{
    public function testAPostIsFilledMissingOrCritical(): void
    {
        self::assertSame(PostStatus::Filled, Make::post('a', '10:00', '12:00', 2, 2, true)->status());
        self::assertSame(PostStatus::Missing, Make::post('a', '10:00', '12:00', 2, 1)->status());
        self::assertSame(PostStatus::Critical, Make::post('a', '10:00', '12:00', 2, 0, true)->status());
        self::assertSame(2, Make::post('a', '10:00', '12:00', 2, 0)->missing());
        self::assertSame(PostStatus::Missing, new Post('a', 'Door', Make::at('10:00'), Make::at('11:00'), 2, 1)->status());
    }

    public function testAPostIsUnderWayFromItsStartUntilItsEnd(): void
    {
        $post = Make::post('a', '10:00', '12:00');

        self::assertFalse($post->isUnderWayAt(Make::at('09:59')));
        self::assertTrue($post->isUnderWayAt(Make::at('10:00')));
        self::assertFalse($post->isUnderWayAt(Make::at('12:00')));
    }

    public function testAPostAsJsonValues(): void
    {
        $post = new Post('door', 'Door', Make::at('10:00'), Make::at('12:00'), 3, 1, true, 'Main entrance', ['Ada']);

        self::assertSame([
            'id' => 'door',
            'title' => 'Door',
            'location' => 'Main entrance',
            'startsAt' => '2026-07-04T10:00:00+00:00',
            'endsAt' => '2026-07-04T12:00:00+00:00',
            'capacity' => 3,
            'filled' => 1,
            'missing' => 2,
            'status' => 'critical',
            'onDuty' => ['Ada'],
        ], $post->toArray());
    }

    public function testThePostsAtTheBoundsOfAPost(): void
    {
        $post = new Post('d', str_repeat('t', 200), Make::at('10:00'), Make::at('10:01'), 1, 1, false, str_repeat('l', 200), ['Ada']);

        self::assertSame(1, $post->capacity);
        self::assertSame(0, new Post('d', 'Door', Make::at('10:00'), Make::at('10:01'), 1, 0)->filled);
    }

    /**
     * @return iterable<string, array{callable(): Post, string}>
     */
    public static function invalidPosts(): iterable
    {
        $named = 'A post has an identifier, a title of 200 characters at most and a location of 200.';
        $places = 'A post has at least one place, and no more filled places or names than places.';

        yield 'no identifier' => [static fn (): Post => new Post('', 'Door', Make::at('10:00'), Make::at('11:00'), 1, 1), $named];
        yield 'no title' => [static fn (): Post => new Post('d', ' ', Make::at('10:00'), Make::at('11:00'), 1, 1), $named];
        yield 'a long title' => [static fn (): Post => new Post('d', str_repeat('t', 201), Make::at('10:00'), Make::at('11:00'), 1, 1), $named];
        yield 'a long location' => [static fn (): Post => new Post('d', 'Door', Make::at('10:00'), Make::at('11:00'), 1, 1, false, str_repeat('l', 201)), $named];
        yield 'an end at the start' => [static fn (): Post => new Post('d', 'Door', Make::at('10:00'), Make::at('10:00'), 1, 1), 'A post ends after it starts.'];
        yield 'no place' => [static fn (): Post => new Post('d', 'Door', Make::at('10:00'), Make::at('11:00'), 0, 0), $places];
        yield 'filled below zero' => [static fn (): Post => new Post('d', 'Door', Make::at('10:00'), Make::at('11:00'), 1, -1), $places];
        yield 'more filled than places' => [static fn (): Post => new Post('d', 'Door', Make::at('10:00'), Make::at('11:00'), 1, 2), $places];
        yield 'more names than filled' => [static fn (): Post => new Post('d', 'Door', Make::at('10:00'), Make::at('11:00'), 2, 1, false, '', ['Ada', 'Grace']), $places];
    }

    /**
     * @param callable(): Post $post
     */
    #[DataProvider('invalidPosts')]
    public function testAnInvalidPostIsRefused(callable $post, string $reason): void
    {
        $this->expectExceptionObject(InvalidSignage::because($reason));

        $post();
    }

    public function testTheBoardShowsThePostsUnderWayAndThoseThatLackVolunteersCriticalFirst(): void
    {
        $posts = [
            'over' => Make::post('over', '08:00', '10:00', 2, 0),
            'late' => Make::post('late', '10:00', '12:00', 2, 1),
            'early' => Make::post('early', '09:00', '11:00', 2, 2),
            'soon' => Make::post('soon', '11:00', '13:00', 3, 0, true),
            'edge' => Make::post('edge', '11:30', '13:00', 1, 0),
            'later' => Make::post('later', '11:31', '13:00', 1, 0, true),
            'same' => Make::post('same', '10:00', '12:00', 1, 0),
            'ended' => Make::post('ended', '09:00', '10:30', 1, 0, true),
        ];

        $coverage = CoverageBoard::at($posts, Make::at('10:30'), 60);

        self::assertSame(['early', 'late', 'same'], $this->ids($coverage->underWay));
        self::assertSame(['soon', 'late', 'same', 'edge'], $this->ids($coverage->missing));
        self::assertSame(6, $coverage->missingPlaces());
        self::assertSame([], CoverageBoard::at($posts, Make::at('10:30'), 0)->missing[0]->onDuty);
        self::assertSame(['late', 'same'], $this->ids(CoverageBoard::at($posts, Make::at('10:30'), 0)->missing));
    }

    public function testPostsOfTheSameStartAreOrderedByTitleThenIdentifier(): void
    {
        $posts = [
            new Post('b', 'Same', Make::at('10:00'), Make::at('11:00'), 1, 0),
            new Post('a', 'Same', Make::at('10:00'), Make::at('11:00'), 1, 0),
            new Post('c', 'Alpha', Make::at('10:00'), Make::at('11:00'), 1, 0),
        ];

        $coverage = CoverageBoard::at($posts, Make::at('10:00'), 0);

        self::assertSame(['c', 'a', 'b'], $this->ids($coverage->underWay));
        self::assertSame(['c', 'a', 'b'], $this->ids($coverage->missing));
    }

    public function testTheNextChangeIsAStartAnEndOrAnEntryIntoTheLookAhead(): void
    {
        $posts = [Make::post('a', '12:00', '14:00'), Make::post('b', '10:00', '11:30')];

        self::assertEquals(Make::at('11:00'), CoverageBoard::nextChangeAfter($posts, Make::at('10:30'), 60));
        self::assertEquals(Make::at('11:30'), CoverageBoard::nextChangeAfter($posts, Make::at('11:00'), 60));
        self::assertEquals(Make::at('12:00'), CoverageBoard::nextChangeAfter($posts, Make::at('11:30'), 60));
        self::assertEquals(Make::at('14:00'), CoverageBoard::nextChangeAfter($posts, Make::at('12:00'), 60));
        self::assertNull(CoverageBoard::nextChangeAfter($posts, Make::at('14:00'), 60));
        self::assertEquals(Make::at('11:30'), CoverageBoard::nextChangeAfter($posts, Make::at('10:30'), 0));
    }

    /**
     * @param list<Post> $posts
     *
     * @return list<string>
     */
    private function ids(array $posts): array
    {
        return array_map(static fn (Post $post): string => $post->id, $posts);
    }

    public function testTheLookAheadLastsItsLengthWhenTheClocksGoBack(): void
    {
        $now = new DateTimeImmutable('2026-11-01T01:45:00-04:00')->setTimezone(new DateTimeZone('America/Toronto'));
        $start = $now->setTimestamp($now->getTimestamp() + 3_600);
        $post = new Post('a', 'Door', $start, $start->setTimestamp($start->getTimestamp() + 3_600), 1, 0);

        self::assertSame([], CoverageBoard::at([$post], $now, 30)->missing);
        self::assertSame($now->getTimestamp() + 1_800, CoverageBoard::nextChangeAfter([$post], $now, 30)?->getTimestamp());
    }
}
