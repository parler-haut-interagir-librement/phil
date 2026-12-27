<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Domain;

use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\Check\Flags;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Domain\Enum\PublicationState;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Phil\TranslationUi\Domain\Enum\SegmentAction;
use Phil\TranslationUi\Domain\Enum\Standing;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Phil\TranslationUi\Domain\Exception\SegmentRefused;
use Phil\TranslationUi\Domain\ValueObject\DocumentReading;
use Phil\TranslationUi\Domain\ValueObject\LocalPath;
use Phil\TranslationUi\Domain\ValueObject\PublicationLine;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentReading::class)]
#[CoversClass(InvalidDocument::class)]
#[CoversClass(LocalPath::class)]
#[CoversClass(PublicationLine::class)]
#[CoversClass(QueueFilter::class)]
#[CoversClass(SegmentAction::class)]
#[CoversClass(SegmentRefused::class)]
#[CoversClass(SegmentView::class)]
#[CoversClass(SiteDocument::class)]
#[CoversClass(Standing::class)]
final class ValuesTest extends TestCase
{
    #[DataProvider('standings')]
    public function testWhereATextStands(Standing $expected, SegmentState $state, ?string $target, string $source = 'Hello', string $flags = '', string $from = 'en', string $to = 'fr'): void
    {
        $view = self::view($state, $target, $source, $flags, $from, $to);

        self::assertSame($expected, $view->standing);
        self::assertSame(\in_array($expected, [Standing::Kept, Standing::Translated, Standing::Reviewed], true), $view->standing->isSettled());
    }

    /**
     * @return iterable<string, array{0: Standing, 1: SegmentState, 2: string|null, 3?: string, 4?: string, 5?: string, 6?: string}>
     */
    public static function standings(): iterable
    {
        yield 'missing' => [Standing::Missing, SegmentState::Untranslated, null];
        yield 'proposed' => [Standing::Suggested, SegmentState::Suggested, 'Bonjour'];
        yield 'proposed, the same' => [Standing::Suggested, SegmentState::Suggested, 'Hello'];
        yield 'the source changed' => [Standing::Stale, SegmentState::Stale, 'Hello'];
        yield 'translated' => [Standing::Translated, SegmentState::Translated, 'Bonjour'];
        yield 'copied' => [Standing::Copied, SegmentState::Translated, 'Hello'];
        yield 'copied but for a tag' => [Standing::Copied, SegmentState::Translated, '<b>Hello</b> '];
        yield 'the same on purpose' => [Standing::Kept, SegmentState::Translated, 'Hello', 'Hello', 'ignore-same'];
        yield 'another flag' => [Standing::Copied, SegmentState::Translated, 'Hello', 'Hello', 'ignore-spaces'];
        yield 'flagged, then translated' => [Standing::Translated, SegmentState::Translated, 'Bonjour', 'Hello', 'ignore-same'];
        yield 'reviewed' => [Standing::Reviewed, SegmentState::Reviewed, 'Bonjour'];
        yield 'approved, the same' => [Standing::Kept, SegmentState::Reviewed, 'Hello'];
        yield 'a number' => [Standing::Translated, SegmentState::Translated, '2027', '2027'];
        yield 'from French to Canadian French' => [Standing::Translated, SegmentState::Translated, 'Bonjour', 'Bonjour', '', 'fr', 'fr-CA'];
        yield 'from Canadian French to French' => [Standing::Reviewed, SegmentState::Reviewed, 'Bonjour', 'Bonjour', '', 'fr-CA', 'fr'];
    }

    public function testWhatIsShownIsToldApart(): void
    {
        $shown = [
            self::view(SegmentState::Translated, 'Bonjour')->shown(),
            self::view(SegmentState::Reviewed, 'Bonjour')->shown(),
            self::view(SegmentState::Translated, 'Salut')->shown(),
            self::view(SegmentState::Translated, 'Bonjour', 'Hi')->shown(),
            self::view(SegmentState::Untranslated, null)->shown(),
        ];

        self::assertSame($shown, array_unique($shown));
        self::assertSame(hash('sha256', "translated\0Hello\0Bonjour"), $shown[0]);
        self::assertSame(hash('sha256', "untranslated\0Hello\0"), $shown[4]);
        self::assertSame('segment-'.hash('xxh3', "page:1\0p1/text"), self::view(SegmentState::Translated, 'x')->anchor());
    }

    public function testEachListTakesItsTexts(): void
    {
        $lists = [
            [QueueFilter::ToReview, self::view(SegmentState::Translated, 'Bonjour')],
            [QueueFilter::Suggested, self::view(SegmentState::Suggested, 'Bonjour')],
            [QueueFilter::Stale, self::view(SegmentState::Stale, 'Bonjour')],
            [QueueFilter::Missing, self::view(SegmentState::Untranslated, null)],
            [QueueFilter::Copied, self::view(SegmentState::Translated, 'Hello')],
        ];

        foreach ($lists as [$filter]) {
            foreach ($lists as [$own, $view]) {
                self::assertSame($filter === $own, $filter->accepts($view), $filter->value.' of '.$own->value);
            }
        }

        self::assertFalse(QueueFilter::Fallback->accepts($lists[0][1]));
        self::assertTrue(QueueFilter::Fallback->accepts(self::view(SegmentState::Untranslated, null, servedIn: 'en')));
    }

    public function testTheActionsThatTakeTheTextOfTheForm(): void
    {
        self::assertSame([SegmentAction::Save, SegmentAction::Suggest, SegmentAction::Approve, SegmentAction::Confirm], array_values(array_filter(SegmentAction::cases(), static fn (SegmentAction $action): bool => $action->takesText())));
    }

    public function testAReadingCountsItsTexts(): void
    {
        $reading = new DocumentReading(self::document(), LanguageTag::of('fr-CA'), [
            self::view(SegmentState::Translated, 'Bonjour', to: 'fr-CA', key: 'a'),
            self::view(SegmentState::Translated, 'Hello', to: 'fr-CA', key: 'b'),
            self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'fr', key: 'c'),
            self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'en', key: 'd'),
            self::view(SegmentState::Suggested, 'x', to: 'fr-CA', servedIn: 'en', key: 'e'),
            self::view(SegmentState::Reviewed, 'Allô', to: 'fr-CA', key: 'f'),
        ]);

        self::assertSame([6, 2, 33, 3, 1, 2], [$reading->total(), $reading->settled(), $reading->percent(), $reading->own(), $reading->inherited(), $reading->foreign()]);
        self::assertSame([2, 1, 1, 1, 1, 0], array_map($reading->count(...), [Standing::Missing, Standing::Suggested, Standing::Translated, Standing::Copied, Standing::Reviewed, Standing::Stale]));
        self::assertSame('c', $reading->find('c')?->segment->key);
        self::assertNull($reading->find('z'));
        self::assertSame(100, new DocumentReading(self::document(), LanguageTag::of('fr'), [])->percent());
    }

    #[DataProvider('lines')]
    public function testWhatThePublicReads(PublicationState $expected, bool $isNoted, SegmentView ...$views): void
    {
        $line = PublicationLine::of(new DocumentReading(self::document(), LanguageTag::of('fr-CA'), array_values($views)));

        self::assertSame([$expected, $isNoted, \count($views)], [$line->state, $line->isNoted(), $line->total]);
    }

    /**
     * @return iterable<string, array<int, PublicationState|bool|SegmentView>>
     */
    public static function lines(): iterable
    {
        $own = self::view(SegmentState::Translated, 'Bonjour', to: 'fr-CA');
        $copied = self::view(SegmentState::Translated, 'Hello', to: 'fr-CA');
        $inherited = self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'fr');
        $missing = self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'en');

        yield 'whole' => [PublicationState::Complete, false, $own, $own];
        yield 'whole, one text copied' => [PublicationState::Complete, true, $own, $copied];
        yield 'whole with its parent' => [PublicationState::Inherited, true, $own, $inherited];
        yield 'in part' => [PublicationState::Partial, true, $own, $missing];
        yield 'in part, from its parent' => [PublicationState::Partial, true, $inherited, $missing];
        yield 'not at all' => [PublicationState::None, true, $missing, $missing];
        yield 'without a word' => [PublicationState::Complete, false];
    }

    public function testTheCountsOfALine(): void
    {
        $line = PublicationLine::of(new DocumentReading(self::document(), LanguageTag::of('fr-CA'), [
            self::view(SegmentState::Translated, 'Hello', to: 'fr-CA'),
            self::view(SegmentState::Translated, 'Bonjour', to: 'fr-CA'),
            self::view(SegmentState::Translated, 'Salut', to: 'fr-CA'),
            self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'fr'),
            self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'fr'),
            self::view(SegmentState::Untranslated, null, to: 'fr-CA', servedIn: 'en'),
        ]));

        self::assertSame([6, 3, 2, 1, 1], [$line->total, $line->own, $line->inherited, $line->missing, $line->copied]);
        $notPlanned = PublicationLine::notPlanned(self::document());
        self::assertSame([PublicationState::NotPlanned, true, 0], [$notPlanned->state, $notPlanned->isNoted(), $notPlanned->total]);
        self::assertSame([0, 0, 0, 0], [$notPlanned->own, $notPlanned->inherited, $notPlanned->missing, $notPlanned->copied]);
    }

    #[DataProvider('paths')]
    public function testOnlyAPageOfThisSiteIsGoneBackTo(string $path, bool $isKept): void
    {
        self::assertSame($isKept ? $path : '', LocalPath::of($path));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function paths(): iterable
    {
        yield 'the home page' => ['/', true];
        yield 'a page' => ['/fr/articles?page=1000000&x=%20#p1', true];
        yield 'nothing' => ['', false];
        yield 'another site' => ['//evil.example/', false];
        yield 'another site, with a backslash' => ['/\\evil.example', false];
        yield 'a backslash further' => ['/a\\b', false];
        yield 'an address' => ['https://evil.example/', false];
        yield 'a script' => ['javascript:alert(1)', false];
        yield 'a tab' => ["/\t/evil.example", false];
        yield 'a line break' => ["/a\nb", false];
        yield 'a last line break' => ["/a\n", false];
        yield 'a space' => ['/a b', false];
        yield 'a null character' => ["/a\0", false];
        yield 'a delete character' => ["/a\x7F", false];
        yield 'relative' => ['a/b', false];
        yield 'as long as accepted' => ['/'.str_repeat('a', 1999), true];
        yield 'too long' => ['/'.str_repeat('a', 2000), false];
    }

    #[DataProvider('references')]
    public function testTheReferencesOfAContent(string $reference, bool $isAccepted): void
    {
        if (!$isAccepted) {
            $this->expectException(InvalidDocument::class);
            $this->expectExceptionMessageIs('A document is referred to by 1 to 255 letters, digits, "_", ".", ":" or "-".');
        }

        self::assertSame($reference, self::document(reference: $reference)->reference);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function references(): iterable
    {
        yield 'usual' => ['article:42', true];
        yield 'each sign' => ['aZ09_.:-', true];
        yield 'the longest' => [str_repeat('a', 255), true];
        yield 'too long' => [str_repeat('a', 256), false];
        yield 'nothing' => ['', false];
        yield 'a slash' => ['a/b', false];
        yield 'a null character' => ["a\0", false];
        yield 'a last line break' => ["a\n", false];
        yield 'an accent' => ['é', false];
    }

    public function testTheLanguagesOfAContent(): void
    {
        $canadian = self::document(language: 'fr-CA', title: 'Accueil');
        self::assertSame('Accueil', $canadian->title());
        self::assertSame('page:1', self::document()->title());
        self::assertTrue($canadian->isWrittenIn(LanguageTag::of('fr')));
        self::assertFalse($canadian->isWrittenIn(LanguageTag::of('en-CA')));
        self::assertTrue($canadian->isTranslatedInto(LanguageTag::of('fr')));
        self::assertFalse($canadian->isTranslatedInto(LanguageTag::of('fr-CA')));

        $limited = new SiteDocument('a', new SourceDocument(Documents::page('x'), LanguageTag::of('en')), languages: [LanguageTag::of('en'), LanguageTag::of('fr')]);
        self::assertTrue($limited->isPublished);
        self::assertTrue($limited->isTranslatedInto(LanguageTag::of('fr')));
        self::assertFalse($limited->isTranslatedInto(LanguageTag::of('en')));
        self::assertFalse($limited->isTranslatedInto(LanguageTag::of('de')));
    }

    public function testARefusalSaysWhatToTellThePerson(): void
    {
        $refusals = [SegmentRefused::gone('page:1', 'p1'), SegmentRefused::changed(), SegmentRefused::notReviewer(), SegmentRefused::emptyTarget(), SegmentRefused::unusableTarget(), SegmentRefused::nothingToApprove(), SegmentRefused::notStale()];

        self::assertSame(['error.gone', 'error.changed', 'error.not_reviewer', 'error.empty', 'error.unusable', 'error.nothing_to_approve', 'error.not_stale'], array_map(static fn (SegmentRefused $refused): string => $refused->translationKey, $refusals));
        self::assertSame([true, true, false, false, false, false, false], array_map(static fn (SegmentRefused $refused): bool => $refused->isConflict, $refusals));
        self::assertSame('Document "page:1" has no segment "p1".', $refusals[0]->getMessage());
    }

    private static function document(string $reference = 'page:1', string $language = 'en', string $title = ''): SiteDocument
    {
        return new SiteDocument($reference, new SourceDocument(Documents::page('Hello'), LanguageTag::of($language), $title));
    }

    private static function view(SegmentState $state, ?string $target, string $source = 'Hello', string $flags = '', string $from = 'en', string $to = 'fr', ?string $servedIn = null, string $key = 'p1/text'): SegmentView
    {
        $segment = new Segment($key, $source, $state, $target, SegmentState::Stale === $state ? 'Old' : null);

        return new SegmentView(self::document(language: $from), LanguageTag::of($to), $segment, 0, LanguageTag::of($servedIn ?? $to), $target ?? $source, Flags::parse($flags));
    }

    public function testAWholeContentIsAHundredPercent(): void
    {
        $settled = self::view(SegmentState::Reviewed, 'Bonjour');
        self::assertFalse($settled->isMachine);
        self::assertSame(100, new DocumentReading(self::document(), LanguageTag::of('fr'), [$settled])->percent());
    }

    public function testAReferenceIsCheckedBeforeItsContentExists(): void
    {
        SiteDocument::assertReference('page:1');

        $this->expectException(InvalidDocument::class);
        SiteDocument::assertReference('page 1');
    }
}
