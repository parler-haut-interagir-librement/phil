<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit\Editor;

use Phil\ShoppableImages\Editor\EditedImage;
use Phil\ShoppableImages\Editor\HotspotDraft;
use Phil\ShoppableImages\Editor\HotspotProblem;
use Phil\ShoppableImages\Editor\SubmittedHotspots;
use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\Position;
use Phil\ShoppableImages\ShoppableImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubmittedHotspots::class)]
#[CoversClass(HotspotDraft::class)]
#[CoversClass(EditedImage::class)]
final class SubmittedHotspotsTest extends TestCase
{
    private const array LAMP = ['sku' => 'LAMP', 'left' => '12.5', 'top' => '40'];

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformed(): iterable
    {
        yield 'field missing from the request' => [null];
        yield 'text' => ['LAMP'];
        yield 'no row' => [[]];
        yield 'row that is not an array' => [['LAMP']];
        yield 'row before a good one' => [['LAMP', self::LAMP]];
        yield 'SKU that is an array' => [[['sku' => ['LAMP']] + self::LAMP]];
        yield 'left that is an array' => [[['left' => ['1']] + self::LAMP]];
        yield 'top that is an array' => [[['top' => ['1']] + self::LAMP]];
        yield 'SKU missing' => [[['left' => '1', 'top' => '1']]];
        yield 'left missing' => [[['sku' => 'LAMP', 'top' => '1']]];
        yield 'top missing' => [[['sku' => 'LAMP', 'left' => '1']]];
        yield 'field missing before a good row' => [[['sku' => 'LAMP'], self::LAMP]];
    }

    #[DataProvider('malformed')]
    public function testWhatTheEditorDoesNotSendIsMalformedAndKeepsTheHotspotsOfTheImage(mixed $sent): void
    {
        $submitted = SubmittedHotspots::read($sent);

        self::assertSame(HotspotProblem::Malformed, $submitted->problem);
        self::assertFalse($submitted->isValid());

        $image = EditedImage::of($this->image());
        $again = $image->with($submitted);
        self::assertSame([$image->drafts, HotspotProblem::Malformed], [$again->drafts, $again->problem]);
    }

    public function testTheGoodRowsAfterAMalformedOneAreStillRead(): void
    {
        self::assertCount(1, SubmittedHotspots::read(['LAMP', self::LAMP])->drafts);
        self::assertCount(1, SubmittedHotspots::read([['sku' => 'LAMP'], self::LAMP])->drafts);
    }

    public function testBlankAndRemovedRowsAreDroppedAndTheOthersKeepTheirOrder(): void
    {
        $submitted = SubmittedHotspots::read([
            7 => ['sku' => ' SOFA ', 'left' => ' 0 ', 'top' => '100'],
            3 => ['sku' => ' ', 'left' => '', 'top' => ''],
            4 => ['remove' => '1', 'sku' => 'GONE', 'left' => 'x', 'top' => '1'],
            5 => ['remove' => '1'],
            0 => self::LAMP,
        ]);

        self::assertTrue($submitted->isValid());
        self::assertEquals([new Hotspot(new Position(0, 10_000), 'SOFA'), new Hotspot(new Position(1250, 4000), 'LAMP')], $submitted->hotspots());
        self::assertEquals([new HotspotDraft('SOFA', '0', '100'), new HotspotDraft('LAMP', '12.5', '40')], $submitted->drafts);
    }

    public function testARowFilledInPartIsNotDropped(): void
    {
        $drafts = SubmittedHotspots::read([
            ['sku' => 'LAMP', 'left' => '', 'top' => ''],
            ['sku' => '', 'left' => '1', 'top' => ''],
            ['sku' => '', 'left' => '', 'top' => '1'],
        ])->drafts;

        self::assertSame(
            [[HotspotProblem::Left, HotspotProblem::Top], [HotspotProblem::Sku, HotspotProblem::Top], [HotspotProblem::Sku, HotspotProblem::Left]],
            array_map(static fn (HotspotDraft $draft): array => $draft->problems, $drafts),
        );
    }

    public function testRemovingEveryHotspotIsValidAndLeavesNone(): void
    {
        $submitted = SubmittedHotspots::read([['remove' => '1'] + self::LAMP]);

        self::assertTrue($submitted->isValid());
        self::assertSame([], $submitted->hotspots());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function acceptedPositions(): iterable
    {
        foreach (self::positions()['accepted'] as $text => $hundredths) {
            yield json_encode((string) $text, \JSON_THROW_ON_ERROR) => [(string) $text, $hundredths];
        }
    }

    #[DataProvider('acceptedPositions')]
    public function testAPositionIsReadAsTyped(string $text, int $hundredths): void
    {
        $hotspots = SubmittedHotspots::read([
            ['sku' => 'LAMP', 'left' => $text, 'top' => '1'],
            ['sku' => 'LAMP', 'left' => '1', 'top' => $text],
        ])->hotspots();

        self::assertSame([$hundredths, $hundredths], [$hotspots[0]->position->x, $hotspots[1]->position->y]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPositions(): iterable
    {
        foreach (self::positions()['refused'] as $text) {
            yield $text => [$text];
        }
        yield 'nothing' => [''];
    }

    #[DataProvider('refusedPositions')]
    public function testAnythingElseIsNotAPosition(string $text): void
    {
        $submitted = SubmittedHotspots::read([
            ['sku' => 'LAMP', 'left' => $text, 'top' => '1'],
            ['sku' => 'LAMP', 'left' => '1', 'top' => $text],
        ]);

        self::assertFalse($submitted->isValid());
        self::assertNull($submitted->problem);
        self::assertSame([[HotspotProblem::Left], [HotspotProblem::Top]], array_map(static fn (HotspotDraft $draft): array => $draft->problems, $submitted->drafts));
    }

    public function testARowToCorrectKeepsWhatWasTypedWithThePointANumberFieldShows(): void
    {
        $submitted = SubmittedHotspots::read([['sku' => '', 'left' => '120,5', 'top' => 'x,y'], self::LAMP]);

        self::assertEquals(
            [new HotspotDraft('', '120.5', 'x.y', [HotspotProblem::Sku, HotspotProblem::Left, HotspotProblem::Top]), new HotspotDraft('LAMP', '12.5', '40')],
            $submitted->drafts,
        );
        self::assertTrue($submitted->drafts[0]->has(HotspotProblem::Left));
        self::assertFalse($submitted->drafts[1]->has(HotspotProblem::Left));
        self::assertSame($submitted->drafts, EditedImage::of($this->image())->with($submitted)->drafts);
    }

    public function testInvalidHotspotsCannotBeTaken(): void
    {
        $submitted = SubmittedHotspots::read([['sku' => ''] + self::LAMP]);

        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('not valid');

        $submitted->hotspots();
    }

    public function testATypedValueIsCutLongAfterItsLimit(): void
    {
        $submitted = SubmittedHotspots::read([['sku' => '  '.str_repeat('A', 300), 'left' => '1', 'top' => '1']]);

        self::assertSame(str_repeat('A', 256), $submitted->drafts[0]->sku);
        self::assertSame([HotspotProblem::Sku], $submitted->drafts[0]->problems);
    }

    public function testAnImageTakesFiftyHotspotsAndShowsTheFiftyFirstAgain(): void
    {
        $fifty = SubmittedHotspots::read(array_fill(0, 50, self::LAMP));
        $one = SubmittedHotspots::read(array_fill(0, 51, self::LAMP));

        self::assertCount(50, $fifty->hotspots());
        self::assertSame([HotspotProblem::TooMany, false], [$one->problem, $one->isValid()]);
        self::assertCount(51, $one->drafts);
    }

    public function testRemovedRowsDoNotCountAmongTheFifty(): void
    {
        $submitted = SubmittedHotspots::read([...array_fill(0, 150, ['remove' => '1']), ...array_fill(0, 50, self::LAMP)]);

        self::assertCount(50, $submitted->hotspots());
    }

    public function testNoMoreThanTwoHundredRowsAreRead(): void
    {
        $submitted = SubmittedHotspots::read([...array_fill(0, 200, ['remove' => '1']), self::LAMP]);

        self::assertSame([HotspotProblem::TooMany, []], [$submitted->problem, $submitted->drafts]);
    }

    public function testMalformedOutweighsTooMany(): void
    {
        self::assertSame(HotspotProblem::Malformed, SubmittedHotspots::read([...array_fill(0, 51, self::LAMP), 'x'])->problem);
    }

    public function testTheHotspotsOfAnImageComeBackTheSameFromTheEditor(): void
    {
        $image = $this->image();
        $rows = array_map(
            static fn (HotspotDraft $draft): array => ['sku' => $draft->sku, 'left' => $draft->left, 'top' => $draft->top],
            EditedImage::of($image)->drafts,
        );

        self::assertEquals($image->hotspots, SubmittedHotspots::read($rows)->hotspots());
    }

    /**
     * The cases the editor's script reads as well, in `tests/js/positions.test.mjs`.
     *
     * @return array{accepted: array<int|string, int>, refused: list<string>}
     */
    private static function positions(): array
    {
        /** @var array{accepted: array<int|string, int>, refused: list<string>} $positions */
        $positions = json_decode((string) file_get_contents(\dirname(__DIR__, 2).'/Fixtures/positions.json'), true, 8, \JSON_THROW_ON_ERROR);

        return $positions;
    }

    private function image(): ShoppableImage
    {
        return new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, [
            new Hotspot(new Position(7, 10_000), 'LAMP'),
            new Hotspot(new Position(1205, 1250), 'SOFA'),
        ]);
    }
}
