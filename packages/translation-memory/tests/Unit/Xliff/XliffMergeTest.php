<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Tests\Unit\Xliff;

use Phil\TranslationMemory\Exception\InvalidLanguage;
use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationMemory\Xliff\Conflict;
use Phil\TranslationMemory\Xliff\MergeResult;
use Phil\TranslationMemory\Xliff\Skipped;
use Phil\TranslationMemory\Xliff\SkipReason;
use Phil\TranslationMemory\Xliff\XliffFile;
use Phil\TranslationMemory\Xliff\XliffMerge;
use Phil\TranslationMemory\Xliff\XliffReader;
use Phil\TranslationMemory\Xliff\XliffUnit;
use Phil\TranslationMemory\Xliff\XliffWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(XliffMerge::class)]
#[CoversClass(MergeResult::class)]
#[CoversClass(Conflict::class)]
#[CoversClass(Skipped::class)]
#[CoversClass(SkipReason::class)]
final class XliffMergeTest extends TestCase
{
    public function testAppliesEachTargetInTheStateOfTheFile(): void
    {
        $segments = [new Segment('a', 'One'), new Segment('b', 'Two'), new Segment('c', 'Three'), new Segment('d', 'Four')];
        $result = XliffMerge::merge($segments, $this->file([
            new XliffUnit('a', 'One', 'Un', SegmentState::Translated),
            new XliffUnit('b', 'Two', 'Deux', SegmentState::Reviewed),
            new XliffUnit('c', 'Three', 'Trois', SegmentState::Suggested),
        ]), LanguageTag::of('en'), LanguageTag::of('fr'));

        self::assertSame([['a', 'translated', 'Un'], ['b', 'reviewed', 'Deux'], ['c', 'suggested', 'Trois'], ['d', 'untranslated', null]], $this->describe($result));
        self::assertSame(['a', 'b', 'c'], $result->applied);
        self::assertSame([], $result->skipped);
    }

    public function testSkipsWhatItCannotApply(): void
    {
        $segments = [new Segment('a', 'One'), new Segment('b', 'Two <b>now</b>'), new Segment('c', 'Three')->translate('Trois'), new Segment('d', 'Four')->suggest('Quatre'), new Segment('e', 'Five')->translate('Cinq')];
        $result = XliffMerge::merge($segments, $this->file([
            new XliffUnit('z', 'Other', 'Autre', SegmentState::Translated),
            new XliffUnit('b', 'Two then', 'Deux', SegmentState::Translated),
            new XliffUnit('a', 'One'),
            new XliffUnit('a', 'One', ' <br> ', SegmentState::Suggested),
            new XliffUnit('c', 'Three', 'Trois', SegmentState::Translated),
            new XliffUnit('d', 'Four', ' Quatre', SegmentState::Suggested),
            new XliffUnit('e', 'Five', 'Cinq', SegmentState::Suggested),
        ]));

        self::assertSame([
            ['z', 'unknown-key'],
            ['b', 'source-changed'],
            ['a', 'no-target'],
            ['a', 'no-target'],
            ['c', 'unchanged'],
            ['d', 'unchanged'],
            ['e', 'unchanged'],
        ], array_map(static fn (Skipped $skipped): array => [$skipped->key, $skipped->reason->value], $result->skipped));
        self::assertSame([], $result->applied);
        self::assertSame([['a', 'untranslated', null], ['b', 'untranslated', null], ['c', 'translated', 'Trois'], ['d', 'suggested', 'Quatre'], ['e', 'translated', 'Cinq']], $this->describe($result));
    }

    public function testATargetInAnotherStateOrWithOtherWordsIsApplied(): void
    {
        $segments = [new Segment('a', 'One')->translate('Un'), new Segment('b', 'Two')->translate('Deux'), new Segment('c', 'Three')->withSource('Three')];
        $result = XliffMerge::merge($segments, $this->file([
            new XliffUnit('a', 'One', 'Un', SegmentState::Reviewed),
            new XliffUnit('b', 'Two', 'Deux !', SegmentState::Translated, targetFingerprint: Fingerprint::exact('Deux')),
            new XliffUnit('c', ' Three ', 'Trois', SegmentState::Translated),
        ]));

        self::assertSame([['a', 'reviewed', 'Un'], ['b', 'translated', 'Deux !'], ['c', 'translated', 'Trois']], $this->describe($result));
    }

    public function testAnOldFileDoesNotTakeBackACorrectionMadeSince(): void
    {
        $exported = [new Segment('a', 'One')->translate('Un'), new Segment('b', 'Two')];
        $file = new XliffReader()->read(str_replace('<source>Two</source>', '<source>Two</source><target>Deux</target>', new XliffWriter()->write(XliffFile::fromSegments('d', LanguageTag::of('en'), LanguageTag::of('fr'), $exported))));
        $corrected = $exported[0]->translate('Une')->review();
        $result = XliffMerge::merge([$corrected, $exported[1]], $file);

        self::assertSame([['a', 'reviewed', 'Une'], ['b', 'suggested', 'Deux']], $this->describe($result));
        self::assertSame([['b'], []], [$result->applied, $result->skipped], 'the other units are merged as usual');
        self::assertEquals([new Conflict($corrected, 'Un', SegmentState::Translated)], $result->conflicts);
    }

    /**
     * @return iterable<string, array{Segment, string, ?string, SegmentState, string}>
     */
    public static function units(): iterable
    {
        $segment = new Segment('a', 'One <b>x</b>');
        $translated = SegmentState::Translated;
        $reviewed = SegmentState::Reviewed;

        yield 'the target of the export' => [$segment->translate('Un'), 'Une', 'Un', $translated, 'applied'];
        yield 'the target of the export, reviewed' => [$segment->translate('Un')->review(), 'Une', 'Un', $translated, 'applied'];
        yield 'no target, as in the export' => [$segment, 'Un', '', $translated, 'applied'];
        yield 'a target written since the export' => [$segment->translate('Une'), 'Un', '', $translated, 'conflict'];
        yield 'a target proposed since the export' => [$segment->suggest('Une'), 'Un', '', $translated, 'conflict'];
        yield 'a target cleared since the export' => [$segment, 'Un', 'Un', $translated, 'conflict'];
        yield 'the same text on both sides' => [$segment->translate('Une'), 'Une', 'Un', $reviewed, 'applied'];
        yield 'a stale target of the export' => [$segment->translate('Un')->withSource('Two'), 'Une', 'Un', $translated, 'applied'];
        yield 'only a non-breaking space, the same state' => [$segment->translate("Un\u{A0}!"), 'Un !', 'Un !', $translated, 'unchanged'];
        yield 'only a non-breaking space, another state' => [$segment->translate("Un\u{A0}!"), 'Un !', 'Un !', $reviewed, 'conflict'];
        yield 'no fingerprint, no target' => [$segment, 'Un', null, $translated, 'applied'];
        yield 'no fingerprint, the same text' => [$segment->translate('Un'), 'Un', null, $reviewed, 'applied'];
        yield 'no fingerprint, another text' => [$segment->translate('Un'), 'Une', null, $translated, 'conflict'];
        yield 'no fingerprint, a proposed text' => [$segment->suggest('Un'), 'Une', null, $translated, 'conflict'];
        yield 'a straight apostrophe' => [$segment->translate("l'eau"), 'l&apos;eau', null, $reviewed, 'applied'];
        yield 'a straight apostrophe, the same state' => [$segment->translate("l'eau"), 'l&apos;eau', null, $translated, 'unchanged'];
        yield 'a character reference' => [$segment->translate('l&rsquo;eau&nbsp;!'), "l’eau\u{A0}!", null, $reviewed, 'applied'];
        yield 'a tag the source does not hold' => [$segment->translate('Un'), 'U<i>n</i>', null, $reviewed, 'applied'];
        yield 'a tag of the source' => [$segment->translate('Un'), '<b>Un</b>', null, $translated, 'conflict'];
    }

    #[DataProvider('units')]
    public function testAUnitReplacesOnlyTheTargetItWasMadeFrom(Segment $segment, string $target, ?string $exported, SegmentState $state, string $outcome): void
    {
        $result = XliffMerge::merge([$segment], $this->file([new XliffUnit('a', $segment->source, $target, $state, targetFingerprint: null === $exported ? null : Fingerprint::exact($exported))]));

        self::assertSame(['applied' => [1, 0, 0], 'unchanged' => [0, 1, 0], 'conflict' => [0, 0, 1]][$outcome], [\count($result->applied), \count($result->skipped), \count($result->conflicts)]);

        if ('applied' !== $outcome) {
            self::assertSame($segment, $result->segments[0]);
        }
    }

    public function testAConflictKeepsOnlyTheTagsOfTheSource(): void
    {
        $result = XliffMerge::merge([new Segment('a', 'One')->translate('Un')], $this->file([new XliffUnit('a', 'One', 'Une <script>x</script>', SegmentState::Reviewed)]));

        self::assertSame(['Une x', SegmentState::Reviewed], [$result->conflicts[0]->target, $result->conflicts[0]->state]);
    }

    public function testAKeyRepeatedInTheFileIsAConflictWithItsFirstUnit(): void
    {
        $result = XliffMerge::merge([new Segment('a', 'One')], $this->file([
            new XliffUnit('a', 'One', 'Un', SegmentState::Translated, targetFingerprint: Fingerprint::exact('')),
            new XliffUnit('a', 'One', 'Une', SegmentState::Translated, targetFingerprint: Fingerprint::exact('')),
        ]));

        self::assertSame([['a', 'translated', 'Un']], $this->describe($result));
        self::assertSame(['Un', 'Une'], [$result->conflicts[0]->segment->target, $result->conflicts[0]->target]);
    }

    public function testTheUnitOfAConflictTakesOverTheTargetShownAndNoOther(): void
    {
        $segment = new Segment('a', 'One')->translate('Une');
        $file = $this->file([new Conflict($segment, 'Un', SegmentState::Reviewed)->unit()]);

        self::assertSame([['a', 'reviewed', 'Un']], $this->describe(XliffMerge::merge([$segment], $file)));
        self::assertSame('Uno', XliffMerge::merge([$segment->translate('Uno')], $file)->conflicts[0]->segment->target);

        $cleared = $segment->clear();
        self::assertSame(['a'], XliffMerge::merge([$cleared], $this->file([new Conflict($cleared, 'Un', SegmentState::Translated)->unit()]))->applied);
    }

    public function testAUnitHeldIsNeverApplied(): void
    {
        $segments = [new Segment('a', 'One')->translate('Une'), new Segment('b', 'Two')->translate('Deux'), new Segment('c', 'Three')];
        $result = XliffMerge::merge($segments, $this->file([
            new Conflict($segments[0], 'Un', SegmentState::Translated)->unit(),
            new Conflict($segments[1], 'Second', SegmentState::Translated)->unit(),
            new XliffUnit('c', 'Three then', 'Trois', SegmentState::Translated),
            new XliffUnit('z', 'Gone', 'Parti', SegmentState::Translated),
        ]), held: [0, 2, 3]);

        self::assertSame(['b'], $result->applied);
        self::assertEquals([new Conflict($segments[0], 'Un', SegmentState::Translated)], $result->conflicts);
        self::assertSame([SkipReason::SourceChanged, SkipReason::UnknownKey], array_map(static fn (Skipped $skipped): SkipReason => $skipped->reason, $result->skipped));
    }

    public function testComparesTheSourcesByTheirWords(): void
    {
        $segments = [new Segment('a', 'Tom &amp; Jerry&nbsp;!')];
        $result = XliffMerge::merge($segments, new XliffReader()->read(new XliffWriter()->write($this->file([new XliffUnit('a', 'Tom &amp; Jerry&nbsp;!', 'Tom et Jerry', SegmentState::Translated)]))));

        self::assertSame(['a'], $result->applied);
    }

    public function testLeavesOutTheTagsTheSourceDoesNotHold(): void
    {
        $result = XliffMerge::merge([new Segment('a', 'A <b>bold</b> word')], $this->file([new XliffUnit('a', 'A <b>bold</b> word', 'Un mot <b>gras</b> <img src="x" onerror="y">', SegmentState::Translated)]));

        self::assertSame('Un mot <b>gras</b> ', $result->segments[0]->target);
    }

    public function testRefusesAFileOfOtherLanguages(): void
    {
        try {
            XliffMerge::merge([], $this->file([]), LanguageTag::of('de'));
            self::fail('The source language was accepted.');
        } catch (InvalidLanguage $invalidLanguage) {
            self::assertSame('The source language is "de", but "en" was given.', $invalidLanguage->getMessage());
        }

        try {
            XliffMerge::merge([], $this->file([]), LanguageTag::of('en'), LanguageTag::of('fr-CA'));
            self::fail('The target language was accepted.');
        } catch (InvalidLanguage $invalidLanguage) {
            self::assertSame('The target language is "fr-CA", but "fr" was given.', $invalidLanguage->getMessage());
        }

        $this->expectException(InvalidLanguage::class);
        $this->expectExceptionMessageIsOrContains('The target language is "fr", but "none" was given.');

        XliffMerge::merge([], new XliffFile(LanguageTag::of('en'), null, 'd'), targetLanguage: LanguageTag::of('fr'));
    }

    public function testAcceptsAFileWithoutTargetLanguageWhenNoneIsAsked(): void
    {
        self::assertSame([], XliffMerge::merge([], new XliffFile(LanguageTag::of('en'), null, 'd'))->segments);
    }

    /**
     * @param list<XliffUnit> $units
     */
    private function file(array $units): XliffFile
    {
        return new XliffFile(LanguageTag::of('en'), LanguageTag::of('fr'), 'd', $units);
    }

    /**
     * @return list<array{string, string, ?string}>
     */
    private function describe(MergeResult $result): array
    {
        return array_map(static fn (Segment $segment): array => [$segment->key, $segment->state->value, $segment->target], $result->segments);
    }
}
