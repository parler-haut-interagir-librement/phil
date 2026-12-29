<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\MemoryUnit;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Application\Event\SegmentChanged;
use Phil\TranslationUi\Application\SegmentEditor;
use Phil\TranslationUi\Application\TextMarks;
use Phil\TranslationUi\Domain\Enum\SegmentAction;
use Phil\TranslationUi\Domain\Enum\Standing;
use Phil\TranslationUi\Domain\Exception\SegmentRefused;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use Phil\TranslationUi\Tests\Unit\Fixture\Listener;
use Phil\TranslationUi\Tests\Unit\Fixture\Logged;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SegmentChanged::class)]
#[CoversClass(SegmentEditor::class)]
final class SegmentEditorTest extends TestCase
{
    private World $world;

    private SiteDocument $page;

    private Listener $listener;

    private Logged $logger;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->page = $this->world->page('Hello', 'World');
        $this->listener = new Listener();
        $this->logger = new Logged();
    }

    /**
     * @param string $before the state the text is in
     */
    #[DataProvider('actions')]
    public function testEachActionOnEachState(string $before, SegmentAction $action, string $text, ?SegmentState $state, ?string $target, ?string $refusal = null, ?string $author = 'ada', ?string $reviewer = null): void
    {
        $this->given($before);
        $this->world->person->name = 'ben';
        $kept = 'untranslated' === $before ? null : $this->world->record('page:1', 'fr')->segment();

        try {
            $segment = $this->apply($action, $text);
            self::assertNull($refusal);
        } catch (SegmentRefused $segmentRefused) {
            self::assertSame($refusal, $segmentRefused->translationKey);
            self::assertSame([], $this->listener->told, 'nothing is announced when nothing changed');
            self::assertEquals($kept, $kept instanceof Segment ? $this->world->record('page:1', 'fr')->segment() : null);

            return;
        }

        $record = $this->world->record('page:1', 'fr');
        self::assertSame([$state, $target, $author, $reviewer], [$segment->state, $segment->target, $record->translatedBy(), $record->reviewedBy()]);
        self::assertEquals([new SegmentChanged('page:1', LanguageTag::of('fr'), $segment, $action)], $this->listener->told);
    }

    /**
     * @return iterable<string, array{0: string, 1: SegmentAction, 2: string, 3: SegmentState|null, 4: string|null, 5?: string|null, 6?: string|null, 7?: string|null}>
     */
    public static function actions(): iterable
    {
        foreach (['untranslated', 'suggested', 'translated', 'reviewed', 'stale'] as $before) {
            yield 'save, '.$before => [$before, SegmentAction::Save, 'Salut', SegmentState::Translated, 'Salut', null, 'ben'];
            yield 'propose, '.$before => [$before, SegmentAction::Suggest, 'Salut', SegmentState::Suggested, 'Salut', null, 'ben'];
            yield 'correct and approve, '.$before => [$before, SegmentAction::Approve, 'Salut', SegmentState::Reviewed, 'Salut', null, 'ben', 'ben'];
            yield 'keep, '.$before => [$before, SegmentAction::Keep, '', SegmentState::Translated, 'Hello', null, 'ben'];
            yield 'erase, '.$before => [$before, SegmentAction::Clear, '', SegmentState::Untranslated, null, null, null];
            yield 'save nothing, '.$before => [$before, SegmentAction::Save, '', null, null, 'error.empty'];

            if ('stale' !== $before) {
                yield 'confirm, '.$before => [$before, SegmentAction::Confirm, 'Bonjour', null, null, 'error.not_stale'];
            }
        }

        yield 'approve a proposal as it is' => ['suggested', SegmentAction::Approve, 'Bonjour', SegmentState::Reviewed, 'Bonjour', null, 'ada', 'ben'];
        yield 'approve a translation as it is' => ['translated', SegmentAction::Approve, 'Bonjour', SegmentState::Reviewed, 'Bonjour', null, 'ada', 'ben'];
        yield 'approve again' => ['reviewed', SegmentAction::Approve, 'Bonjour', SegmentState::Reviewed, 'Bonjour', null, 'ada', 'ben'];
        yield 'approve an old text as it is' => ['stale', SegmentAction::Approve, 'Bonjour', null, null, 'error.nothing_to_approve'];
        yield 'confirm an old text as it is' => ['stale', SegmentAction::Confirm, 'Bonjour', SegmentState::Translated, 'Bonjour', null, 'ada'];
        yield 'confirm an old text and correct it' => ['stale', SegmentAction::Confirm, 'Salut', SegmentState::Translated, 'Salut', null, 'ben'];
    }

    public function testADecisionOnAnotherTextIsRefused(): void
    {
        $this->given('translated');
        $shown = $this->world->view($this->page, 'fr')->shown();
        $this->world->translate($this->page, 'fr', 'Salut');

        $this->assertRefused('error.changed', SegmentAction::Approve, 'Bonjour', $shown);
        self::assertSame('Salut', $this->world->record('page:1', 'fr')->segment()->target);
        $this->assertRefused('error.changed', SegmentAction::Clear, '', '');
    }

    public function testATextThatLeftTheContentIsRefused(): void
    {
        $this->assertRefused('error.gone', SegmentAction::Save, 'Bonjour', '', 'p9/text');
        $this->assertRefused('error.gone', SegmentAction::Save, 'Bonjour', '', "p1/text\0");
    }

    public function testOnlyAReviewerApproves(): void
    {
        $this->given('translated');
        $this->world->policy->canReview = false;

        $this->assertRefused('error.not_reviewer', SegmentAction::Approve, 'Bonjour');
        self::assertSame(SegmentState::Translated, $this->apply(SegmentAction::Save, 'Salut')->state);
    }

    #[DataProvider('texts')]
    public function testWhatAFormMaySend(string $text, ?string $written, ?string $refusal = null): void
    {
        if (null !== $refusal) {
            $this->assertRefused($refusal, SegmentAction::Save, $text);

            return;
        }

        self::assertSame($written, $this->apply(SegmentAction::Save, $text)->target);
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null, 2?: string}>
     */
    public static function texts(): iterable
    {
        yield 'the lines of a form' => ["Un\r\ndeux\rtrois\n\tquatre", "Un\ndeux\ntrois\n\tquatre"];
        yield 'as long as accepted' => [str_repeat('é', 99_999)."\r\n", str_repeat('é', 99_999)."\n"];
        yield 'one character too long' => [str_repeat('é', 100_001), null, 'error.unusable'];
        yield 'not UTF-8' => ["Bonjour \xE9", null, 'error.unusable'];
        yield 'a null character, which PostgreSQL refuses' => ["Bon\0jour", null, 'error.unusable'];
        yield 'a control character, which XLIFF cannot hold' => ["Bon\x08jour", null, 'error.unusable'];
        yield 'white space' => [" \r\n ", null, 'error.empty'];
        yield 'tags alone' => ['<b> </b>', null, 'error.empty'];
        yield 'marks copied from a page' => [TextMarks::wrap(12, 'Bonjour'), 'Bonjour'];
        yield 'a mark cut in two by another' => ['Un java%F4%8F%BF%F4%8F%BF%B0%B0script:x', 'Un java%EF%BF%BDscript:x'];
        yield 'marks alone' => [TextMarks::wrap(12, ''), null, 'error.empty'];
        yield 'an arabic text with its direction' => ["مرحبا\u{200F}", "مرحبا\u{200F}"];
    }

    /**
     * A text stored with other line breaks is the one shown: sending the form back as it is keeps its author, and approves
     * no old text.
     */
    #[DataProvider('lineBreaks')]
    public function testLineBreaksAreNoCorrection(string $break): void
    {
        $this->world->translate($this->page, 'fr', 'Un'.$break.'deux');
        $this->world->person->name = 'ben';
        $this->apply(SegmentAction::Approve, "Un\r\ndeux");

        self::assertSame(['ada', 'ben'], [$this->world->record('page:1', 'fr')->translatedBy(), $this->world->record('page:1', 'fr')->reviewedBy()]);

        $this->page = $this->world->rewrite($this->page, Documents::page('Hello!', 'World'));
        $this->assertRefused('error.nothing_to_approve', SegmentAction::Approve, "Un\r\ndeux");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lineBreaks(): iterable
    {
        yield 'Unix' => ["\n"];
        yield 'Windows' => ["\r\n"];
        yield 'a carriage return alone' => ["\r"];
    }

    /**
     * Nothing is stored yet: the preparation proposes the text of the memory, but the text approved is the one of the form.
     */
    public function testTheTextOfTheFormIsApprovedNotTheOneOfTheMemory(): void
    {
        $this->world->store->add(new MemoryUnit(LanguageTag::of('en'), LanguageTag::of('fr'), 'Hello', 'Allô'));

        $segment = $this->apply(SegmentAction::Approve, 'Bonjour');

        self::assertSame(['Bonjour', SegmentState::Reviewed], [$segment->target, $segment->state]);
    }

    public function testATextTheSameOnPurposeIsNoLongerOnceItIsTranslated(): void
    {
        $this->apply(SegmentAction::Keep, '');
        self::assertSame(Standing::Kept, $this->world->view($this->page, 'fr')->standing);
        $this->apply(SegmentAction::Save, '<b>Hello</b>');
        self::assertSame(Standing::Kept, $this->world->view($this->page, 'fr')->standing, 'the words are still the same');

        foreach ([SegmentAction::Save, SegmentAction::Suggest] as $action) {
            $this->apply(SegmentAction::Keep, '');
            $this->apply($action, 'Bonjour');
            self::assertFalse($this->world->record('page:1', 'fr')->flags()->has('ignore-same'), $action->value);
            $this->apply(SegmentAction::Save, 'Hello');
            self::assertSame(Standing::Copied, $this->world->view($this->page, 'fr')->standing);
        }
    }

    public function testAListenerThatFailsDoesNotSayThatNothingWasSaved(): void
    {
        $this->listener->fails = true;

        self::assertSame('Bonjour', $this->apply(SegmentAction::Save, 'Bonjour')->target);
        self::assertSame('Bonjour', $this->world->record('page:1', 'fr')->segment()->target);
        self::assertSame(['error', 'A listener of a changed segment failed; the segment is changed.'], \array_slice($this->logger->lines[0], 0, 2));
        self::assertSame('page:1', $this->logger->lines[0][2]['document'] ?? null);
        self::assertInstanceOf(RuntimeException::class, $this->logger->lines[0][2]['exception'] ?? null);
    }

    public function testNobodyHasToListen(): void
    {
        $editor = new SegmentEditor($this->world->translations, $this->world->reader, $this->world->policy);

        self::assertSame('Bonjour', $editor->apply($this->page, LanguageTag::of('fr'), 'p1/text', SegmentAction::Save, 'Bonjour', $this->world->view($this->page, 'fr')->shown())->target);

        $this->listener->fails = true;
        $editor = new SegmentEditor($this->world->translations, $this->world->reader, $this->world->policy, $this->listener);
        self::assertSame('Salut', $editor->apply($this->page, LanguageTag::of('fr'), 'p1/text', SegmentAction::Save, 'Salut', $this->world->view($this->page, 'fr')->shown())->target);
    }

    private function given(string $state): void
    {
        match ($state) {
            'untranslated' => null,
            'suggested' => $this->world->suggest($this->page, 'fr', 'Bonjour'),
            default => $this->world->translate($this->page, 'fr', 'Bonjour'),
        };

        if ('reviewed' === $state) {
            $this->world->review($this->page, 'fr');
        }

        if ('stale' === $state) {
            $this->world->translate($this->world->page('Hi', 'World'), 'fr', 'Bonjour');
            $this->page = $this->world->page('Hello', 'World');
            $this->world->prepare($this->page, 'fr');
        }
    }

    private function apply(SegmentAction $action, string $text, ?string $shown = null, string $key = 'p1/text'): Segment
    {
        $editor = new SegmentEditor($this->world->translations, $this->world->reader, $this->world->policy, $this->listener, $this->logger);

        return $editor->apply($this->page, LanguageTag::of('fr'), $key, $action, $text, $shown ?? $this->world->view($this->page, 'fr', $key)->shown());
    }

    private function assertRefused(string $refusal, SegmentAction $action, string $text, ?string $shown = null, string $key = 'p1/text'): void
    {
        try {
            $this->apply($action, $text, $shown, $key);
            self::fail('The change was made.');
        } catch (SegmentRefused $segmentRefused) {
            self::assertSame($refusal, $segmentRefused->translationKey);
        }
    }

    /**
     * Between the check of what was shown and the approval, someone else writes another text: it is not approved.
     */
    #[TestWith(['translated', SegmentState::Translated])]
    #[TestWith(['translated', SegmentState::Suggested])]
    #[TestWith(['untranslated', SegmentState::Translated])]
    public function testATextChangedAtTheSameMomentIsNotApproved(string $before, SegmentState $written): void
    {
        $this->given($before);
        $shown = $this->world->view($this->page, 'fr')->shown();
        $this->world->policy->meanwhile = function () use ($written): void {
            $this->world->policy->meanwhile = null;
            SegmentState::Suggested === $written ? $this->world->suggest($this->page, 'fr', 'Salut') : $this->world->translate($this->page, 'fr', 'Salut');
        };

        $this->assertRefused('error.changed', SegmentAction::Approve, 'Bonjour', $shown);
        $segment = $this->world->record('page:1', 'fr')->segment();
        self::assertSame(['Salut', $written], [$segment->target, $segment->state]);
    }

    /**
     * Two people confirm the same text: the second one is told that it changed.
     */
    public function testATextConfirmedAtTheSameMomentIsRefused(): void
    {
        $this->given('stale');
        $shown = $this->world->view($this->page, 'fr')->shown();
        $this->world->segments->beforeChange = function (): void {
            $this->world->translations->confirm('page:1', LanguageTag::of('fr'), 'p1/text');
        };

        $this->assertRefused('error.changed', SegmentAction::Confirm, 'Bonjour', $shown);
        self::assertSame(SegmentState::Translated, $this->world->record('page:1', 'fr')->segment()->state);
    }

    public function testWithoutALoggerAListenerThatFailsIsForgotten(): void
    {
        $this->listener->fails = true;
        $shown = $this->world->view($this->page, 'fr')->shown();
        new SegmentEditor($this->world->translations, $this->world->reader, $this->world->policy, $this->listener)->apply($this->page, LanguageTag::of('fr'), 'p1/text', SegmentAction::Save, 'Bonjour', $shown);

        self::assertSame('Bonjour', $this->world->record('page:1', 'fr')->segment()->target);
    }

    /**
     * The content is made ready again, then the text leaves it.
     */
    public function testATextRemovedAtTheSameMomentIsRefused(): void
    {
        $this->world->segments->meanwhile = function (): void {
            $this->world->segments->remove(...$this->world->segments->forDocument('page:1', LanguageTag::of('fr')));
        };

        $this->assertRefused('error.changed', SegmentAction::Save, 'Bonjour');
    }

    /**
     * The text is written, then someone else empties it before it is approved.
     */
    public function testATextEmptiedBeforeItsApprovalIsRefused(): void
    {
        $this->world->prepare($this->page, 'fr');
        $this->world->segments->meanwhile = function (): void {
            if ('Bonjour' === $this->world->record('page:1', 'fr')->segment()->target) {
                $this->world->segments->meanwhile = null;
                $this->world->translations->clear('page:1', LanguageTag::of('fr'), 'p1/text');
            }
        };

        $this->assertRefused('error.changed', SegmentAction::Approve, 'Bonjour');
        self::assertNull($this->world->segments->meanwhile);
    }

    /**
     * The text of the form is written, then someone else writes another one before it is approved: that one was never read.
     */
    #[TestWith(['Bonjour'])]
    #[TestWith(["\nBonjour"])]
    public function testATextReplacedBeforeItsApprovalIsNotApproved(string $written): void
    {
        $this->world->segments->meanwhile = function () use ($written): void {
            if ($written === $this->world->record('page:1', 'fr')->segment()->target) {
                $this->world->segments->meanwhile = null;
                $this->world->translations->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Salut');
            }
        };

        $this->assertRefused('error.changed', SegmentAction::Approve, $written);
        $segment = $this->world->record('page:1', 'fr')->segment();
        self::assertSame(['Salut', SegmentState::Translated], [$segment->target, $segment->state]);
    }

    /**
     * Each decision is about the text that was shown: another one written since, before the row is held, is left alone.
     */
    #[DataProvider('decisions')]
    public function testADecisionLeavesATextWrittenSinceAlone(SegmentAction $action, string $text, string $state): void
    {
        $this->given($state);
        $shown = $this->world->view($this->page, 'fr')->shown();
        $this->world->segments->beforeChange = function (): void {
            $this->world->translate($this->page, 'fr', 'Salut');
        };

        $this->assertRefused('error.changed', $action, $text, $shown);
        $segment = $this->world->record('page:1', 'fr')->segment();
        self::assertSame(['Salut', SegmentState::Translated], [$segment->target, $segment->state]);
    }

    /**
     * @return iterable<string, array{SegmentAction, string, string}>
     */
    public static function decisions(): iterable
    {
        yield 'save' => [SegmentAction::Save, 'Allô', 'translated'];
        yield 'suggest' => [SegmentAction::Suggest, 'Allô', 'translated'];
        yield 'approve' => [SegmentAction::Approve, 'Bonjour', 'translated'];
        yield 'approve another text' => [SegmentAction::Approve, 'Allô', 'translated'];
        yield 'confirm' => [SegmentAction::Confirm, 'Bonjour', 'stale'];
        yield 'confirm another text' => [SegmentAction::Confirm, 'Allô', 'stale'];
        yield 'keep' => [SegmentAction::Keep, '', 'translated'];
        yield 'clear' => [SegmentAction::Clear, '', 'translated'];
        yield 'save the first text' => [SegmentAction::Save, 'Allô', 'untranslated'];
    }

    public function testWithNobodyToTellNothingIsLogged(): void
    {
        new SegmentEditor($this->world->translations, $this->world->reader, $this->world->policy, null, $this->logger)->apply($this->page, LanguageTag::of('fr'), 'p1/text', SegmentAction::Save, 'Bonjour', $this->world->view($this->page, 'fr')->shown());

        self::assertSame([], $this->logger->lines);
    }
}
