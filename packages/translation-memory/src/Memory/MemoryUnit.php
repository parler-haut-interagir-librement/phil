<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Memory;

use Phil\TranslationMemory\Exception\InvalidSegment;
use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Text;

/**
 * One translation kept in the memory: a source text in one language, its target in another, and where it came from —
 * a document, a file — when known. The fingerprint of the source finds exact matches; its plain text, scored, the
 * close ones.
 */
final readonly class MemoryUnit
{
    public Fingerprint $fingerprint;

    public string $plain;

    /**
     * @throws InvalidSegment when the source or the target has no words, or a text is not valid UTF-8
     */
    public function __construct(
        public LanguageTag $sourceLanguage,
        public LanguageTag $targetLanguage,
        public string $source,
        public string $target,
        public ?string $origin = null,
    ) {
        $this->checkTexts($source, $target, $origin ?? '');
        $this->checkWords($source, $target);

        $this->fingerprint = Fingerprint::of($source);
        $this->plain = Text::plain($source);
    }

    /**
     * The same source translated into another language, without reading that source again.
     *
     * @internal
     *
     * @throws InvalidSegment when the target has no words, or is not valid UTF-8
     */
    public function translatedInto(LanguageTag $language, string $target): self
    {
        $this->checkTexts($target);
        $this->checkWords($target);

        return clone($this, ['targetLanguage' => $language, 'target' => $target]);
    }

    /**
     * The length of the plain source in characters, which bounds the score it can reach against another text.
     */
    public function length(): int
    {
        return mb_strlen($this->plain);
    }

    private function checkTexts(string ...$texts): void
    {
        if (!mb_check_encoding($texts, 'UTF-8')) {
            throw InvalidSegment::because('The texts of a translation unit must be valid UTF-8.');
        }
    }

    private function checkWords(string ...$texts): void
    {
        foreach ($texts as $text) {
            if (!Text::hasWords($text)) {
                throw InvalidSegment::because('A translation unit pairs a source and a target that both hold words.');
            }
        }
    }
}
