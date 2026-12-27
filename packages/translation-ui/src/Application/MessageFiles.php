<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use DateTimeImmutable;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Domain\Repository\SegmentRepository;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\TranslationMemory;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationMemory\Text;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\Ujo\Block;
use Psr\Clock\ClockInterface;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * The way between the catalogue files and the pages. The site always reads its files: a translation made on the pages
 * reaches the public once it is written to them, reviewed as code and deployed.
 */
final readonly class MessageFiles
{
    public function __construct(
        private TranslatorBagInterface $catalogues,
        private MessageDocuments $messages,
        private Translations $translations,
        private SegmentRepository $segments,
        private TranslationMemory $memory,
        private UjoSegmenter $segmenter,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Reads the translations the files already have into the segments nobody translated yet. A segment translated
     * otherwise on the pages is left alone and named.
     *
     * @throws InvalidDocument when the domain is not one the application translates, or the language is its own
     */
    public function import(string $domain, LanguageTag $language): ImportedMessages
    {
        $document = $this->document($domain, $language);
        $this->translations->prepare($document->reference, $document->source->content, $document->source->language, $language);
        $records = $this->translations->records($document->reference, $language);
        $written = $this->written($domain, $language);
        $now = new DateTimeImmutable('@'.$this->clock->now()->getTimestamp());
        $changed = [];
        $differing = [];
        $skipped = 0;

        foreach ($this->byMessage($document, array_map(static fn (SegmentRecord $record): Segment => $record->segment(), array_values($records))) as ['id' => $id, 'segments' => $segments]) {
            $target = $written[$id] ?? null;

            if (null === $target || !Text::hasWords($target)) {
                continue;
            }

            if (1 !== \count($segments)) {
                ++$skipped;

                continue;
            }

            $segment = $segments[0];
            $record = $records[$segment->key];

            // What the memory or a machine proposed gives way to the file, not what a person did.
            if (SegmentState::Untranslated === $segment->state || (SegmentState::Suggested === $segment->state && null === $record->translatedBy())) {
                $translated = $segment->translate(trim($target));
                $record->update($translated, $record->position(), $now);
                $record->attribute(null, null, false);
                $this->memory->learn($translated, $document->source->language, $language, $document->reference);
                $changed[] = $record;
            } elseif (trim($target) !== $segment->target) {
                $differing[] = $id;
            }
        }

        $this->segments->save(...$changed);

        return new ImportedMessages(\count($changed), $differing, $skipped);
    }

    /**
     * The catalogue of a domain in a language: what its files say today, with the translations of the pages in place of
     * it. A message whose source changed since its translation keeps what the files say.
     *
     * @param bool $onlyReviewed whether a translation waits for its reviewer
     *
     * @throws InvalidDocument when the domain is not one the application translates, or the language is its own
     */
    public function export(string $domain, LanguageTag $language, bool $onlyReviewed = false): ExportedMessages
    {
        $document = $this->document($domain, $language);
        $states = $onlyReviewed ? [SegmentState::Reviewed] : [SegmentState::Translated, SegmentState::Reviewed];
        $segments = $this->segments->forDocument($document->reference, $language);
        $stored = array_map(static fn (SegmentRecord $record): Segment => $record->segment(), $segments);
        $assembled = $this->segmenter->assemble($document->source->content, $stored, $states);
        $ready = $this->ready($document, $stored, $states);
        $written = $this->written($domain, $language);
        $catalogue = $this->current($domain, $language);
        $changed = 0;
        $waiting = 0;

        foreach ($assembled->blocks as $block) {
            $message = MessageDocuments::described($block);
            $text = $block->data['text'] ?? null;

            if (!isset($ready[$block->id]) || !\is_string($text)) {
                $waiting += \array_key_exists($block->id, $ready) ? 1 : 0;

                continue;
            }

            if (($written[$message['id']] ?? null) !== $text) {
                ++$changed;
                $catalogue->set($message['id'], $text, $message['icu'] ? $domain.MessageCatalogue::INTL_DOMAIN_SUFFIX : $domain);
            }
        }

        return new ExportedMessages($catalogue, $changed, $waiting);
    }

    /**
     * @throws InvalidDocument
     */
    private function document(string $domain, LanguageTag $language): SiteDocument
    {
        $document = $this->messages->find(MessageDocuments::PREFIX.$domain) ?? throw InvalidDocument::because(\sprintf('The messages of "%s" are not translated here: add the domain to "phil_translation_ui.domains".', $domain));

        return $document->isTranslatedInto($language) ? $document : throw InvalidDocument::because(\sprintf('The messages are written in "%s": they are not translated into it.', $language->value));
    }

    /**
     * Whether every segment of each message has a translation to publish, by the block of the message: `true`, or `null`
     * for a message that waits. A message without words is left out.
     *
     * @param list<Segment>      $stored
     * @param list<SegmentState> $states
     *
     * @return array<string, true|null>
     */
    private function ready(SiteDocument $document, array $stored, array $states): array
    {
        $usable = [];

        foreach ($stored as $segment) {
            if (\in_array($segment->state, $states, true)) {
                $usable[$segment->key] = $segment;
            }
        }

        $ready = [];

        foreach ($this->segmenter->segment($document->source->content) as $piece) {
            $block = explode('/', $piece->key)[0];
            $segment = $usable[$piece->key] ?? null;
            $isReady = $segment instanceof Segment && $segment->fingerprint->equals(Segment::fromSource($piece)->fingerprint);
            $ready[$block] = $isReady && (!\array_key_exists($block, $ready) || true === $ready[$block]) ? true : null;
        }

        return $ready;
    }

    /**
     * @param list<Segment> $segments
     *
     * @return array<string, array{id: string, segments: non-empty-list<Segment>}> the segments of each message, by its block
     */
    private function byMessage(SiteDocument $document, array $segments): array
    {
        $grouped = [];

        foreach ($segments as $segment) {
            $block = $document->source->content->find(explode('/', $segment->key)[0]);

            if ($block instanceof Block) {
                $grouped[$block->id] ??= ['id' => MessageDocuments::described($block)['id'], 'segments' => []];
                $grouped[$block->id]['segments'][] = $segment;
            }
        }

        return $grouped;
    }

    /**
     * The messages the files of the language itself hold, without those of the languages it falls back to.
     *
     * @return array<array-key, string>
     */
    private function written(string $domain, LanguageTag $language): array
    {
        return array_filter($this->catalogue($language)->all($domain), is_string(...));
    }

    private function current(string $domain, LanguageTag $language): MessageCatalogue
    {
        $current = $this->catalogue($language);
        $catalogue = new MessageCatalogue($current->getLocale());
        // `all()` gives the messages of both formats: added again as ICU, those that are leave the other domain.
        $catalogue->add($current->all($domain), $domain);
        $catalogue->add($current->all($domain.MessageCatalogue::INTL_DOMAIN_SUFFIX), $domain.MessageCatalogue::INTL_DOMAIN_SUFFIX);

        return $catalogue;
    }

    private function catalogue(LanguageTag $language): MessageCatalogueInterface
    {
        return $this->catalogues->getCatalogue(strtr($language->value, '-', '_'));
    }
}
