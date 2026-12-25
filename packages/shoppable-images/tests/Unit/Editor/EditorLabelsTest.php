<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit\Editor;

use Phil\ShoppableImages\Editor\EditorLabels;
use Phil\ShoppableImages\Editor\HotspotProblem;
use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditorLabels::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class EditorLabelsTest extends TestCase
{
    private const array PROBLEMS = ['sku' => 's', 'left' => 'l', 'top' => 't', 'too_many' => '{max}, no more than {max}', 'malformed' => 'm'];

    public function testTheNumberAndTheMostHotspotsAreWrittenInTheTexts(): void
    {
        $labels = $this->labels();

        self::assertSame('H12', $labels->hotspot(12));
        self::assertSame('50, no more than 50', $labels->problem(HotspotProblem::TooMany));
        self::assertSame('m', $labels->problem(HotspotProblem::Malformed));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function withoutNumber(): iterable
    {
        yield 'name of a row' => [['hotspot' => 'A hotspot'], 'got "A hotspot"'];
        yield 'said when added' => [['added' => 'Added'], 'got "Added"'];
        yield 'said when moved' => [['moved' => 'Moved'], 'got "Moved"'];
    }

    /**
     * @param array<string, string> $changes
     */
    #[DataProvider('withoutNumber')]
    public function testATextThatNamesAHotspotHasItsNumber(array $changes, string $reason): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains($reason);

        $this->labels($changes);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        foreach (['hotspots', 'hint', 'sku', 'left', 'top', 'remove', 'earlier', 'later', 'add'] as $text) {
            yield $text => [$text];
        }
    }

    #[DataProvider('texts')]
    public function testAnEmptyTextIsRefused(string $text): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('Each text of the editor');

        $this->labels([$text => ' ']);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function incompleteProblems(): iterable
    {
        yield 'first missing' => [array_diff_key(self::PROBLEMS, ['sku' => 1]), 'problem "sku"'];
        yield 'last missing' => [array_diff_key(self::PROBLEMS, ['malformed' => 1]), 'problem "malformed"'];
        yield 'one empty' => [['top' => "\n"] + self::PROBLEMS, 'problem "top"'];
    }

    /**
     * @param array<string, string> $problems
     */
    #[DataProvider('incompleteProblems')]
    public function testEachProblemHasItsMessage(array $problems, string $reason): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains($reason);

        new EditorLabels('a', 'b', '{number}', 'c', 'd', 'e', 'f', 'g', 'h', 'i', '{number}', '{number}', $problems);
    }

    public function testEnglishAndFrenchHaveEveryText(): void
    {
        $english = EditorLabels::english();
        $french = EditorLabels::french();

        self::assertSame(['Hotspot 3', 'Point 3'], [$english->hotspot(3), $french->hotspot(3)]);
        self::assertSame('An image has at most 50 hotspots: remove some.', $english->problem(HotspotProblem::TooMany));
        self::assertSame("Une image a au plus 50 points\u{A0}: retirez-en.", $french->problem(HotspotProblem::TooMany));
        self::assertSame("Déplacé\u{A0}: c’est maintenant le point {number}.", $french->moved);
        self::assertSame([], array_intersect(array_map(serialize(...), get_object_vars($english)), array_map(serialize(...), get_object_vars($french))));
    }

    /**
     * @param array<string, string> $changes
     */
    private function labels(array $changes = []): EditorLabels
    {
        $texts = $changes + [
            'hotspots' => 'Hotspots', 'hint' => 'Hint', 'hotspot' => 'H{number}', 'sku' => 'SKU', 'left' => 'Left', 'top' => 'Top', 'remove' => 'Remove',
            'earlier' => 'Earlier', 'later' => 'Later', 'add' => 'Add', 'added' => 'Added {number}', 'moved' => 'Moved {number}',
        ];

        return new EditorLabels(
            $texts['hotspots'],
            $texts['hint'],
            $texts['hotspot'],
            $texts['sku'],
            $texts['left'],
            $texts['top'],
            $texts['remove'],
            $texts['earlier'],
            $texts['later'],
            $texts['add'],
            $texts['added'],
            $texts['moved'],
            self::PROBLEMS,
        );
    }
}
