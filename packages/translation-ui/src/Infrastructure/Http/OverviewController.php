<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\DocumentReader;
use Phil\TranslationUi\Application\ListPlace;
use Phil\TranslationUi\Application\PublicationReport;
use Phil\TranslationUi\Domain\ValueObject\DocumentReading;
use Phil\TranslationUi\Domain\ValueObject\LocalPath;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The pages that show many segments at once: the contents and how far each language stands, one content with its languages
 * side by side, and the publication report. The switch of the page mode is on the first.
 */
final readonly class OverviewController
{
    /** The contents of one page of the list. */
    private const int DOCUMENTS = 25;

    /** The languages shown side by side, beside the source: more would not be readable. */
    private const int COLUMNS = 3;

    /** The segments of one page of a content. */
    private const int ROWS = 100;

    public function __construct(
        private Pages $pages,
        private DocumentReader $reader,
        private PublicationReport $report,
        private ?SessionPageMode $mode = null,
    ) {
    }

    public function overview(Request $request): Response
    {
        $references = $this->pages->documents->references(...$this->pages->languages->all);
        $from = ListPlace::of($request->query->getInt('from'), \count($references), self::DOCUMENTS);
        $rows = [];

        foreach (\array_slice($references, $from, self::DOCUMENTS) as $reference) {
            $document = $this->pages->documents->get($reference);

            if ($document instanceof SiteDocument) {
                $rows[] = ['document' => $document, 'readings' => $this->readings($document, $this->pages->languages->all)];
            }
        }

        return $this->pages->render($request, 'overview.html.twig', [
            'rows' => $rows,
            'previous' => $from > 0 ? max(0, $from - self::DOCUMENTS) : null,
            'next' => $from + self::DOCUMENTS < \count($references) ? $from + self::DOCUMENTS : null,
            'has_page_mode' => $this->mode instanceof SessionPageMode,
            'is_page_mode_on' => $this->mode?->isTurnedOn($request) ?? false,
        ]);
    }

    /**
     * One content, each of its texts on a line with its translations side by side.
     */
    public function document(Request $request, string $document): Response
    {
        $allowed = array_values(array_filter($this->pages->languages->all, fn (LanguageTag $language): bool => $this->pages->canTranslate($document, $language)));

        if ([] === $allowed) {
            throw new AccessDeniedException('This user may not translate the content.');
        }

        $found = $this->pages->document($document, $this->first($document, $allowed));
        $possible = array_values(array_filter($allowed, $found->isTranslatedInto(...)));
        $asked = $request->query->all('languages');
        $chosen = array_filter($possible, static fn (LanguageTag $language): bool => \in_array($language->value, $asked, true));
        $columns = \array_slice([] === $chosen ? $possible : $chosen, 0, self::COLUMNS);
        $readings = $this->readings($found, $columns);
        $total = array_first($readings)?->total() ?? 0;
        $from = ListPlace::of($request->query->getInt('from'), $total, self::ROWS);

        return $this->pages->render($request, 'document.html.twig', [
            'document' => $found,
            'possible' => $possible,
            'columns' => array_values($readings),
            'max_columns' => self::COLUMNS,
            'positions' => $from < $total ? range($from, min($total, $from + self::ROWS) - 1) : [],
            'total' => $total,
            'previous' => $from > 0 ? max(0, $from - self::ROWS) : null,
            'next' => $from + self::ROWS < $total ? $from + self::ROWS : null,
            'chosen' => array_map(static fn (LanguageTag $language): string => $language->value, $columns),
            'return' => $this->pages->url(Routes::DOCUMENT, ['document' => $document, 'from' => $from]),
        ]);
    }

    public function publication(Request $request, string $language): Response
    {
        $target = $this->pages->language($language);
        $onlyWaiting = $request->query->getBoolean('waiting');
        $page = $this->report->page($target, $onlyWaiting, $request->query->getInt('from'));

        return $this->pages->render($request, 'publication.html.twig', [
            'language' => $target,
            'page' => $page,
            'only_waiting' => $onlyWaiting,
            'previous' => $page->from > 0 ? max(0, $page->from - PublicationReport::PER_PAGE) : null,
        ]);
    }

    /**
     * Turns the marks of the public pages on or off for this person, then goes to the page they name.
     */
    public function pageMode(Request $request): RedirectResponse
    {
        $mode = $this->mode ?? throw new NotFoundHttpException('The texts of the public pages are not marked here.');
        $this->pages->assertSentFromHere($request);

        if ([] === $this->pages->documents->references(...$this->pages->languages->all)) {
            throw new AccessDeniedException('This user translates nothing.');
        }

        $isOn = $request->request->getBoolean('on');
        $mode->turn($request, $isOn);
        $path = LocalPath::of($request->request->getString('return'));

        return $isOn && '' !== $path ? new RedirectResponse($path, Response::HTTP_SEE_OTHER) : $this->pages->redirect(Routes::OVERVIEW, []);
    }

    /**
     * The first language the content is really translated into, to find it with.
     *
     * @param non-empty-list<LanguageTag> $allowed
     */
    private function first(string $reference, array $allowed): LanguageTag
    {
        $document = $this->pages->documents->get($reference);

        return $document instanceof SiteDocument ? array_find($allowed, $document->isTranslatedInto(...)) ?? $allowed[0] : $allowed[0];
    }

    /**
     * @param list<LanguageTag> $languages
     *
     * @return array<string, DocumentReading> by language; the languages the person or the content leaves out are missing
     */
    private function readings(SiteDocument $document, array $languages): array
    {
        $readings = [];

        foreach ($languages as $language) {
            if ($document->isTranslatedInto($language) && $this->pages->canTranslate($document->reference, $language)) {
                $readings[$language->value] = $this->reader->read($document, $language);
            }
        }

        return $readings;
    }
}
