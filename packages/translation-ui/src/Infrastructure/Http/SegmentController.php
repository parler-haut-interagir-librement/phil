<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\SourceChange;
use Phil\TranslationUi\Application\DocumentReader;
use Phil\TranslationUi\Application\MarkedSegment;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\PluralPreview;
use Phil\TranslationUi\Application\SegmentEditor;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Phil\TranslationUi\Domain\Enum\SegmentAction;
use Phil\TranslationUi\Domain\Exception\SegmentRefused;
use Phil\TranslationUi\Domain\ValueObject\LocalPath;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\TranslationUi\Infrastructure\Html\MarkedHtml;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page of one segment, where a mark of a public page leads, and the preview of the content it belongs to.
 */
final readonly class SegmentController
{
    public function __construct(
        private Pages $pages,
        private DocumentReader $reader,
        private SegmentEditor $editor,
        private Translations $translations,
        private MessageDocuments $messages,
        private PluralPreview $plurals,
        private DocumentPreview $preview,
        private TranslatorInterface $translator,
    ) {
    }

    public function edit(Request $request, string $document, string $language): Response
    {
        $target = $this->pages->language($language);
        $found = $this->pages->document($document, $target);
        $done = SegmentAction::tryFrom($request->query->getString('done'));

        return $this->page($request, $found, $target, $request->query->getString('key'), LocalPath::of($request->query->getString('return')), ['done' => $done]);
    }

    public function save(Request $request, string $document, string $language): Response
    {
        $this->pages->assertSentFromHere($request);
        $target = $this->pages->language($language);
        $found = $this->pages->document($document, $target);
        $form = $request->request;
        $key = $form->getString('key');
        $return = LocalPath::of($form->getString('return'));
        $action = SegmentAction::tryFrom($form->getString('action')) ?? throw new BadRequestHttpException('There is no such action on a segment.');

        try {
            $this->editor->apply($found, $target, $key, $action, $form->getString('target'), $form->getString('shown'));
        } catch (SegmentRefused $segmentRefused) {
            // The text the person wrote stays in its field.
            return $this->page($request, $found, $target, $key, $return, ['error' => $segmentRefused, 'written' => $action->takesText() ? $form->getString('target') : null], $segmentRefused->isConflict ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $filter = QueueFilter::tryFrom($form->getString('queue_filter'));

        if ($filter instanceof QueueFilter) {
            return $this->pages->redirect(Routes::QUEUE, ['language' => $target->value, 'filter' => $filter->value, 'from' => max(0, $form->getInt('queue_from')), 'skip' => max(0, $form->getInt('queue_skip')), 'done' => 1]);
        }

        return $this->pages->redirect(Routes::SEGMENT, ['document' => $document, 'language' => $target->value, 'key' => $key, 'done' => $action->value, ...('' === $return ? [] : ['return' => $return])]);
    }

    /**
     * The whole content as the translator left it, proposals included, one segment highlighted.
     */
    public function preview(Request $request, string $document, string $language): Response
    {
        $target = $this->pages->language($language);
        $found = $this->pages->document($document, $target);

        if (null !== $this->messages->domain($document)) {
            throw new NotFoundHttpException('Messages are not a page: they have no preview.');
        }

        $key = $request->query->getString('key');
        $html = $this->preview->html(
            $this->reader->read($found, $target),
            fn (MarkedSegment $segment): string => $this->pages->url(Routes::SEGMENT, ['document' => $document, 'language' => $target->value, 'key' => $segment->key]),
            fn (string $excerpt): string => $this->translator->trans('mark.label', ['%text%' => $excerpt], 'phil_translation_ui'),
            $this->translator->trans('mark.hidden', [], 'phil_translation_ui'),
            $key,
        );

        return $this->pages->render($request, 'preview.html.twig', [
            'document' => $found,
            'language' => $target,
            'key' => $key,
            'preview' => $html,
            'is_highlighted' => str_contains($html, MarkedHtml::HIGHLIGHT),
        ]);
    }

    /**
     * @param array{done?: SegmentAction|null, error?: SegmentRefused, written?: string|null} $context
     */
    private function page(Request $request, SiteDocument $document, LanguageTag $language, string $key, string $return, array $context, int $status = Response::HTTP_OK): Response
    {
        $reading = $this->reader->read($document, $language);
        $view = $reading->find($key) ?? throw new NotFoundHttpException('The content has no such text any more.');
        $segment = $view->segment;
        $source = $document->source->language;
        $message = $this->messages->message($document, $key);

        return $this->pages->render($request, 'segment.html.twig', [
            'done' => null,
            'error' => null,
            'written' => null,
            ...$context,
            'document' => $document,
            'language' => $language,
            'view' => $view,
            'before' => $reading->views[$view->position - 1] ?? null,
            'after' => $reading->views[$view->position + 1] ?? null,
            'total' => $reading->total(),
            'others' => $this->others($document, $language, $key),
            'change' => new SourceChange()->of($segment),
            'suggestions' => $this->translations->matches($segment, $source, $language),
            'terms' => $this->translations->glossary($source, $language)->find($segment->source),
            'checks' => $this->translations->check($segment, $source, $language, $view->flags),
            'message' => $message,
            'source_plurals' => null === $message ? [] : $this->plurals->rows($segment->source, $source, $message['icu']),
            'target_plurals' => null === $message || null === $segment->target ? [] : $this->plurals->rows($segment->target, $language, $message['icu']),
            'can_review' => $this->pages->canReview($document->reference, $language),
            'max_target' => SegmentEditor::MAX_TARGET,
            'return' => $return,
        ], $status);
    }

    /**
     * The same segment in the other languages the person translates.
     *
     * @return list<SegmentView>
     */
    private function others(SiteDocument $document, LanguageTag $language, string $key): array
    {
        $others = [];

        foreach ($this->pages->languages->all as $other) {
            if (!$other->equals($language) && $document->isTranslatedInto($other) && $this->pages->canTranslate($document->reference, $other)) {
                $view = $this->reader->read($document, $other)->find($key);

                if ($view instanceof SegmentView && null !== $view->segment->target) {
                    $others[] = $view;
                }
            }
        }

        return $others;
    }
}
