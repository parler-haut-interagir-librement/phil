<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use Closure;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\Limits;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Tests\Support\Custom;
use Phil\LandingPages\Tests\Support\Pages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

#[CoversClass(Limits::class)]
#[CoversClass(InvalidLandingPage::class)]
final class LimitsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $limits = new Limits();

        self::assertSame(40, $limits->maxSections);
        self::assertSame(50, $limits->maxItems);
        self::assertSame(10_000, $limits->maxTextBytes);
        self::assertSame(524_288, $limits->maxDocumentBytes);
    }

    public function testEveryLimitIsAtLeast1(): void
    {
        self::assertSame(1, new Limits(1, 1, 1, 1)->maxDocumentBytes);
    }

    /**
     * @param Closure(): Limits $build
     */
    #[DataProvider('emptyLimits')]
    public function testALimitUnder1IsRefused(Closure $build, string $name): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because(\sprintf('The limit %s is at least 1.', $name)));

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): Limits, string}>
     */
    public static function emptyLimits(): iterable
    {
        yield 'sections' => [static fn (): Limits => new Limits(maxSections: 0), 'maxSections'];
        yield 'items' => [static fn (): Limits => new Limits(maxItems: 0), 'maxItems'];
        yield 'text' => [static fn (): Limits => new Limits(maxTextBytes: 0), 'maxTextBytes'];
        yield 'document' => [static fn (): Limits => new Limits(maxDocumentBytes: -1), 'maxDocumentBytes'];
    }

    #[DoesNotPerformAssertions]
    public function testAPageAtTheLimitsPasses(): void
    {
        new Limits(maxSections: 2, maxItems: 3, maxTextBytes: 6)->check(new LandingPage('a', 'Launch', [new Hero('New'), new Custom(3)]));
    }

    public function testThePageHoldsAtMostItsSections(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A page holds at most 1 sections.'));

        new Limits(maxSections: 1)->check(new LandingPage('a', 'Launch', [new Hero('New'), new Hero('Old')]));
    }

    public function testASectionListsAtMostItsItems(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A section lists at most 3 items.'));

        new Limits(maxItems: 3)->check(new LandingPage('a', 'Launch', [new Hero('New'), new Custom(4)]));
    }

    public function testATextHasAtMostItsBytes(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A text has at most 5 bytes.'));

        new Limits(maxTextBytes: 5)->check(new LandingPage('a', 'Québec', [new Hero('New')]));
    }

    public function testEveryTextIsChecked(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A text has at most 10 bytes.'));

        new Limits(maxTextBytes: 10)->check(Pages::full());
    }
}
