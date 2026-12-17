<?php

declare(strict_types=1);

namespace Phil\SvgSanitizer\Tests\Unit;

use Phil\SvgSanitizer\Internal\Instances;
use Phil\SvgSanitizer\Internal\Sanitization;
use Phil\SvgSanitizer\Internal\ScopedStyleSheet;
use Phil\SvgSanitizer\Policy;
use Phil\SvgSanitizer\Removal;
use Phil\SvgSanitizer\RemovalReason;
use Phil\SvgSanitizer\Sanitized;
use Phil\SvgSanitizer\SvgSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The elements a renderer draws once the references of an image are followed, bounded by `maxInstances`: a few
 * `<use>` nested in one another draw billions of elements from a few hundred bytes.
 */
#[CoversClass(Instances::class)]
#[CoversClass(Sanitization::class)]
#[UsesClass(SvgSanitizer::class)]
#[UsesClass(Policy::class)]
#[UsesClass(Removal::class)]
#[UsesClass(RemovalReason::class)]
#[UsesClass(Sanitized::class)]
#[UsesClass(ScopedStyleSheet::class)]
final class InstancesTest extends TestCase
{
    public function testRefusesUsesNestedInOneAnother(): void
    {
        // Ten levels of ten `<use>`: ten billion elements drawn, from fewer than 2 000 bytes.
        $svg = '<svg><defs><g id="a0"><rect width="1" height="1"/></g>';

        for ($level = 1; $level <= 10; ++$level) {
            $svg .= '<g id="a'.$level.'">'.str_repeat('<use href="#a'.($level - 1).'"/>', 10).'</g>';
        }

        $sanitized = new SvgSanitizer()->sanitize($svg.'</defs><use href="#a10"/></svg>');

        self::assertSame('', $sanitized->svg);
        self::assertSame([[RemovalReason::TooManyInstances, 'more than 100000 elements drawn']], $this->removals($sanitized));
        self::assertTrue($sanitized->isRefused());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function drawings(): iterable
    {
        // svg, g, rect: 3; each `<use>` draws itself and the `g`, with its `rect`: 3.
        yield 'the tree alone' => ['<svg><g id="g"><rect/></g></svg>', 3];
        yield 'one use' => ['<svg><g id="g"><rect/></g><use href="#g"/></svg>', 6];
        yield 'one use through xlink' => ['<svg xmlns:xlink="http://www.w3.org/1999/xlink"><g id="g"><rect/></g><use xlink:href="#g"/></svg>', 6];
        yield 'both hrefs' => ['<svg xmlns:xlink="http://www.w3.org/1999/xlink"><g id="g"><rect/></g><use href="#g" xlink:href="#g"/></svg>', 8];
        yield 'two uses' => ['<svg><g id="g"><rect/></g><use href="#g"/><use href="#g"/></svg>', 9];
        yield 'a use of a use' => ['<svg><g id="g"><rect/></g><use id="u" href="#g"/><use href="#u"/></svg>', 10];
        yield 'a url in an attribute' => ['<svg><linearGradient id="g"><stop/></linearGradient><rect fill="url(#g)"/></svg>', 6];
        yield 'two urls in a style' => ['<svg><linearGradient id="g"><stop/></linearGradient><rect style="fill: url(#g); stroke: url(\'#g\')"/></svg>', 8];
        yield 'a link draws nothing' => ['<svg><g id="g"><rect/></g><a href="#g"><rect/></a></svg>', 5];
        yield 'a link to its own ancestor' => ['<svg id="top"><a href="#top"><rect/></a></svg>', 3];
        yield 'a missing target' => ['<svg><use href="#nowhere"/><rect fill="url(#nowhere)"/></svg>', 3];
        yield 'the first of two ids' => ['<svg><g id="g"/><g id="g"><rect/><rect/></g><use href="#g"/></svg>', 7];
        yield 'an empty fragment' => ['<svg><use href="#"/></svg>', 2];
        yield 'a removed target' => ['<svg><script id="s"/><use href="#s"/></svg>', 2];
        yield 'a url written as text draws nothing' => ['<svg><linearGradient id="g"><stop/></linearGradient><text>url(#svg-g)</text></svg>', 4];
    }

    /**
     * Each drawing is accepted at its exact count of elements drawn, and refused one below it.
     */
    #[DataProvider('drawings')]
    public function testCountsEveryElementDrawn(string $svg, int $drawn): void
    {
        self::assertNotSame('', new SvgSanitizer(new Policy(maxInstances: $drawn))->sanitize($svg)->svg);

        if ($drawn > 1) {
            self::assertSame([RemovalReason::TooManyInstances], $this->reasons(new SvgSanitizer(new Policy(maxInstances: $drawn - 1))->sanitize($svg)));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function loops(): iterable
    {
        yield 'a use of itself' => ['<svg><use id="u" href="#u"/></svg>'];
        yield 'a use of its ancestor' => ['<svg><g id="g"><use href="#g"/></g></svg>'];
        yield 'two uses of one another' => ['<svg><use id="a" href="#b"/><use id="b" href="#a"/></svg>'];
        yield 'a pattern filled with itself' => ['<svg><pattern id="p"><rect fill="url(#p)"/></pattern></svg>'];
    }

    #[DataProvider('loops')]
    public function testRefusesReferencesThatLeadBackToThemselves(string $svg): void
    {
        self::assertSame([RemovalReason::TooManyInstances], $this->reasons(new SvgSanitizer()->sanitize($svg)));
    }

    public function testCountsAUrlOfAStyleElementOnceForEachElement(): void
    {
        // Four elements (svg, style, linearGradient, stop), and the gradient's two drawn by the rule on each of them.
        $svg = '<svg><style>rect { fill: url(#g) }</style><linearGradient id="g"><stop/></linearGradient></svg>';
        $policy = new Policy()->withStyleElements(true);

        self::assertNotSame('', new SvgSanitizer($policy->withMaxInstances(12))->sanitize($svg)->svg);
        self::assertSame([RemovalReason::TooManyInstances], $this->reasons(new SvgSanitizer($policy->withMaxInstances(11))->sanitize($svg)));
        self::assertNotSame('', new SvgSanitizer($policy->withMaxInstances(3))->sanitize('<svg><style>rect { fill: url(#nowhere) }</style><rect/></svg>')->svg);
        self::assertNotSame('', new SvgSanitizer($policy->withMaxInstances(3))->sanitize('<svg><style>rect { fill: red }</style><rect fill="url(#nowhere)"/></svg>')->svg);
    }

    public function testRefusesAStyleElementOverTheLimitOnceTheTreeIsWithinIt(): void
    {
        // Three elements, and the gradient drawn by the rule on each of them.
        $svg = '<svg><style>rect { fill: url(#g) }</style><linearGradient id="g"/></svg>';
        $policy = new Policy()->withStyleElements(true);

        self::assertNotSame('', new SvgSanitizer($policy->withMaxInstances(6))->sanitize($svg)->svg);
        self::assertSame([RemovalReason::TooManyInstances], $this->reasons(new SvgSanitizer($policy->withMaxInstances(5))->sanitize($svg)));
    }

    public function testCountsAChainOfReferencesLongerThanAnyStack(): void
    {
        // Each `<use>` names the next, so that the first is counted after all the others.
        $svg = '<svg>';

        for ($link = 0; $link < 40_000; ++$link) {
            $svg .= '<use id="u'.$link.'" href="#u'.($link + 1).'"/>';
        }

        $sanitized = new SvgSanitizer(new Policy(maxInstances: \PHP_INT_MAX))->sanitize($svg.'<rect id="u40000"/></svg>');

        self::assertNotSame('', $sanitized->svg);
    }

    /**
     * An element that holds many others is read through once: the list of what it leads to is shortened in place.
     */
    public function testCountsAnElementThatHoldsManyOthersInLinearTime(): void
    {
        $svg = '<svg>'.str_repeat('<rect/>', 49_999).'</svg>';

        $started = hrtime(true);
        $sanitized = new SvgSanitizer()->sanitize($svg);

        self::assertNotSame('', $sanitized->svg);
        self::assertLessThan(5_000_000_000, hrtime(true) - $started);
    }

    /**
     * An element reached many times is counted once: an image of a few thousand references that each double what
     * they draw is refused at once, not walked billions of times.
     */
    public function testCountsAnElementReachedManyTimesOnce(): void
    {
        $svg = '<svg><rect id="u0"/>';

        for ($link = 1; $link <= 3_000; ++$link) {
            $svg .= '<g id="u'.$link.'"><use href="#u'.($link - 1).'"/><use href="#u'.($link - 1).'"/></g>';
        }

        $started = hrtime(true);
        $sanitized = new SvgSanitizer(new Policy(maxInstances: \PHP_INT_MAX))->sanitize($svg.'</svg>');

        self::assertSame([RemovalReason::TooManyInstances], $this->reasons($sanitized), 'what overflows an integer is over every limit');
        self::assertLessThan(5_000_000_000, hrtime(true) - $started);
    }

    public function testKeepsTheDefaultLimit(): void
    {
        self::assertSame(100_000, new Policy()->maxInstances);
        self::assertSame(7, new Policy()->withMaxInstances(7)->maxInstances);
    }

    /**
     * @return list<RemovalReason>
     */
    private function reasons(Sanitized $sanitized): array
    {
        return array_map(static fn (Removal $removal): RemovalReason => $removal->reason, $sanitized->removals);
    }

    /**
     * @return list<array{RemovalReason, string}>
     */
    private function removals(Sanitized $sanitized): array
    {
        return array_map(static fn (Removal $removal): array => [$removal->reason, $removal->subject], $sanitized->removals);
    }
}
