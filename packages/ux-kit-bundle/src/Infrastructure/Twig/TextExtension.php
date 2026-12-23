<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\Twig;

use Phil\UxKitBundle\Application\Quantities;
use Phil\UxKitBundle\Application\TermHighlighter;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * The filters of numbers and texts Twig and its extensions do not have. Each writes in the language given, or in that
 * of PHP, which Symfony sets to that of the request; nothing is written for a missing value.
 */
final readonly class TextExtension
{
    public function __construct(
        private Quantities $quantities = new Quantities(),
        private TermHighlighter $highlighter = new TermHighlighter(),
        private ?TranslatorInterface $translator = null,
    ) {
    }

    #[AsTwigFilter(name: 'signed')]
    public function signed(int|float|null $number, ?string $locale = null): string
    {
        return null === $number ? '' : $this->quantities->signed($number, $locale);
    }

    /**
     * A value and the one it becomes, with their difference: `12 ➜ 7 (−5)`, the arrow read as a word.
     */
    #[AsTwigFilter(name: 'value_change', isSafe: ['html'])]
    public function valueChange(int|float|null $before, int|float $after, ?string $locale = null): string
    {
        if (null === $before) {
            return '';
        }

        $word = $this->translator?->trans('value_change.becomes', [], 'phil_ux_kit', $locale) ?? 'becomes';

        return \sprintf(
            '%s <span aria-hidden="true">➜</span><span class="isVisuallyHidden">%s</span> %s (%s)',
            htmlspecialchars($this->quantities->plain($before, $locale), \ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($word, \ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($this->quantities->plain($after, $locale), \ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($this->quantities->signed($after - $before, $locale), \ENT_QUOTES, 'UTF-8'),
        );
    }

    #[AsTwigFilter(name: 'number_compact', isSafe: ['html'])]
    public function numberCompact(int|float|null $number, ?string $locale = null): string
    {
        return null === $number ? '' : $this->quantities->compact($number, $locale);
    }

    #[AsTwigFilter(name: 'bytes', isSafe: ['html'])]
    public function bytes(?int $bytes, ?string $locale = null): string
    {
        return null === $bytes ? '' : $this->quantities->bytes($bytes, $locale);
    }

    /**
     * A duration in seconds.
     */
    #[AsTwigFilter(name: 'duration_long')]
    public function durationLong(?int $seconds, ?string $locale = null): string
    {
        return null === $seconds ? '' : $this->quantities->duration($seconds, $locale);
    }

    /**
     * @param string|list<string>|null $terms words separated by spaces, or a list of words and phrases
     */
    #[AsTwigFilter(name: 'highlight_terms', isSafe: ['html'])]
    public function highlightTerms(?string $text, string|array|null $terms, bool $isWholeWord = true): string
    {
        return $this->highlighter->highlight($text ?? '', $terms, $isWholeWord);
    }
}
