<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationBundle\Application\Exception\NotFound;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationMemory\Check\SameAsSource;
use Phil\TranslationMemory\Exception\InvalidSegment;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationMemory\Text;
use Phil\TranslationUi\Application\Event\SegmentChanged;
use Phil\TranslationUi\Domain\Enum\SegmentAction;
use Phil\TranslationUi\Domain\Exception\SegmentRefused;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Changes one segment, as long as it is still the one the person was looking at. The right to translate the content is
 * asked by the caller, the right to approve is asked here.
 */
final readonly class SegmentEditor
{
    /** The longest translation accepted, in bytes. */
    public const int MAX_TARGET = 100_000;

    public function __construct(
        private Translations $translations,
        private DocumentReader $reader,
        private TranslationPolicy $policy,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @param string $target the text of the form, used by the actions that write one
     * @param string $shown  what `SegmentView::shown()` gave when the form was drawn
     *
     * @throws SegmentRefused
     */
    public function apply(SiteDocument $document, LanguageTag $language, string $key, SegmentAction $action, string $target, string $shown): Segment
    {
        $view = $this->reader->read($document, $language)->find($key) ?? throw SegmentRefused::gone($document->reference, $key);

        if (!hash_equals($view->shown(), $shown)) {
            throw SegmentRefused::changed();
        }

        $text = $action->takesText() ? $this->text($target) : '';
        $this->assertAllowed($view, $action, $text);

        try {
            $this->translations->prepare($document->reference, $document->source->content, $document->source->language, $language);
            $segment = $this->change($view, $action, $text);
        } catch (NotFound) {
            throw SegmentRefused::gone($document->reference, $key);
        } catch (InvalidSegment) {
            throw SegmentRefused::unusableTarget();
        }

        $this->events?->dispatch(new SegmentChanged($document->reference, $language, $segment, $action));

        return $segment;
    }

    /**
     * @throws SegmentRefused
     */
    private function assertAllowed(SegmentView $view, SegmentAction $action, string $text): void
    {
        if (SegmentAction::Confirm === $action && SegmentState::Stale !== $view->segment->state) {
            throw SegmentRefused::notStale();
        }

        if (SegmentAction::Approve !== $action) {
            return;
        }

        if (!$this->policy->canReview($view->document->reference, $view->language)) {
            throw SegmentRefused::notReviewer();
        }

        // An old target is approved only once it is rewritten or confirmed for the new source.
        if (SegmentState::Stale === $view->segment->state && $this->isShown($view, $text)) {
            throw SegmentRefused::nothingToApprove();
        }
    }

    /**
     * @throws NotFound
     * @throws InvalidSegment
     */
    private function change(SegmentView $view, SegmentAction $action, string $text): Segment
    {
        $isShown = $this->isShown($view, $text);

        return match ($action) {
            SegmentAction::Save => $this->write($view, $text),
            SegmentAction::Suggest => $this->suggest($view, $text),
            SegmentAction::Approve => $this->approve($view, $text, $isShown),
            SegmentAction::Confirm => $isShown ? $this->translations->confirm($view->document->reference, $view->language, $view->segment->key) : $this->write($view, $text),
            SegmentAction::Keep => $this->keep($view),
            SegmentAction::Clear => $this->translations->clear($view->document->reference, $view->language, $view->segment->key),
        };
    }

    private function write(SegmentView $view, string $text): Segment
    {
        $this->forgetKept($view, $text);

        return $this->translations->translate($view->document->reference, $view->language, $view->segment->key, $text);
    }

    private function suggest(SegmentView $view, string $text): Segment
    {
        $this->forgetKept($view, $text);

        return $this->translations->suggest($view->document->reference, $view->language, $view->segment->key, $text);
    }

    /**
     * Approves the text of the form: the one that was shown keeps its author, another one is first written.
     */
    private function approve(SegmentView $view, string $text, bool $isShown): Segment
    {
        if (!$isShown) {
            $this->write($view, $text);
        }

        return $this->translations->review($view->document->reference, $view->language, $view->segment->key);
    }

    private function keep(SegmentView $view): Segment
    {
        $segment = $this->translations->translate($view->document->reference, $view->language, $view->segment->key, $view->segment->source);
        $this->translations->dismiss($view->document->reference, $view->language, $view->segment->key, SameAsSource::NAME);

        return $segment;
    }

    /**
     * Once another text is written, the word that it was the same on purpose no longer holds.
     */
    private function forgetKept(SegmentView $view, string $text): void
    {
        $flag = 'ignore-'.SameAsSource::NAME;

        if ($view->flags->has($flag) && Text::plain($text) !== Text::plain($view->segment->source)) {
            $this->translations->flag($view->document->reference, $view->language, $view->segment->key, $view->flags->without($flag));
        }
    }

    private function isShown(SegmentView $view, string $text): bool
    {
        return null !== $view->segment->target && self::unixLines($view->segment->target) === $text;
    }

    /**
     * @throws SegmentRefused when the text is empty, too long or not UTF-8
     */
    private function text(string $target): string
    {
        if (\strlen($target) > self::MAX_TARGET || !mb_check_encoding($target, 'UTF-8')) {
            throw SegmentRefused::unusableTarget();
        }

        $text = TextMarks::strip(self::unixLines($target));

        return Text::hasWords($text) ? $text : throw SegmentRefused::emptyTarget();
    }

    /**
     * A form sends each line break, whatever it was, as two characters; a stored text keeps one.
     */
    private static function unixLines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }
}
