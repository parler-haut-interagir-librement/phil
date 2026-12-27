<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Override;
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * The messages of the site — its buttons, titles and errors — as documents to translate, one per domain, each message a
 * block. They are read from the catalogues of Symfony's translator, which stay files under version control.
 */
final readonly class MessageDocuments implements DocumentProvider
{
    public const string PREFIX = 'messages:';

    /** The field of a block that says whether its message is written in the format of ICU. */
    private const string ICU = 'icu';

    private const string ID = 'message_id';

    /**
     * @param list<string> $domains the domains the application translates; the catalogues of a library stay out unless
     *                              named
     *
     * @throws InvalidDocument when a domain cannot be part of a reference
     */
    public function __construct(
        private TranslatorBagInterface $catalogues,
        private UjoSegmenter $segmenter,
        private string $sourceLocale,
        private array $domains,
    ) {
        foreach ($domains as $domain) {
            SiteDocument::assertReference(self::PREFIX.$domain);
        }
    }

    #[Override]
    public function references(): iterable
    {
        foreach ($this->domains as $domain) {
            yield self::PREFIX.$domain;
        }
    }

    #[Override]
    public function find(string $reference): ?SiteDocument
    {
        $domain = $this->domain($reference);

        return null === $domain ? null : new SiteDocument($reference, new SourceDocument($this->content($domain), $this->sourceLanguage(), $domain));
    }

    /**
     * The domain of a reference; `null` when the reference is not one of a translated domain.
     */
    public function domain(string $reference): ?string
    {
        $domain = str_starts_with($reference, self::PREFIX) ? substr($reference, \strlen(self::PREFIX)) : '';

        return \in_array($domain, $this->domains, true) ? $domain : null;
    }

    public function sourceLanguage(): LanguageTag
    {
        return LanguageTag::fromLocale($this->sourceLocale);
    }

    /**
     * The message of a segment and whether it is written in the format of ICU; `null` for the segment of another
     * content.
     *
     * @return array{id: string, icu: bool}|null
     */
    public function message(SiteDocument $document, string $key): ?array
    {
        if (null === $this->domain($document->reference)) {
            return null;
        }

        $block = $document->source->content->find(explode('/', $key, 2)[0]);

        return $block instanceof Block ? self::described($block) : null;
    }

    /**
     * The identifier of a message and its format, as its block keeps them.
     *
     * @return array{id: string, icu: bool}
     */
    public static function described(Block $block): array
    {
        $id = $block->data[self::ID] ?? '';

        return ['id' => \is_string($id) ? $id : '', 'icu' => true === ($block->data[self::ICU] ?? false)];
    }

    /**
     * The key of the first segment of a message; `null` when the source language does not have the message, or when it holds no
     * word.
     */
    public function key(string $domain, string $id): ?string
    {
        $catalogue = $this->catalogues->getCatalogue($this->sourceLocale);

        if (!\in_array($domain, $this->domains, true) || !$catalogue->defines($id, $domain)) {
            return null;
        }

        return ($this->segmenter->segment(new Document([self::block($id, $catalogue->get($id, $domain), false)]))[0] ?? null)?->key;
    }

    private function content(string $domain): Document
    {
        $catalogue = $this->catalogues->getCatalogue($this->sourceLocale);
        $icu = $catalogue->all($domain.MessageCatalogue::INTL_DOMAIN_SUFFIX);
        $blocks = [];

        foreach ($catalogue->all($domain) as $id => $message) {
            // The identifiers made of digits come back as integers.
            if (\is_string($message)) {
                $blocks[] = self::block((string) $id, $message, \array_key_exists($id, $icu));
            }
        }

        return new Document($blocks);
    }

    private static function block(string $id, string $message, bool $icu): Block
    {
        return new Block('m'.hash('xxh128', $id), 'paragraph', ['text' => $message, self::ID => $id, self::ICU => $icu]);
    }
}
