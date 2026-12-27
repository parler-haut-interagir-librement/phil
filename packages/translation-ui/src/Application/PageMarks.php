<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Override;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Text;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The segments marked in the page being drawn, each under a number.
 */
final class PageMarks implements ResetInterface
{
    /** The most segments marked in a page; the texts after them are left as they are. */
    public const int MAX_MARKS = 5000;

    private const int EXCERPT = 60;

    /** @var array<int, MarkedSegment> */
    private array $segments = [];

    /** @var array<string, int> */
    private array $numbers = [];

    /**
     * The text with the marks of its segment.
     */
    public function mark(string $document, LanguageTag $language, string $key, string $text): string
    {
        $name = $document."\0".$language->value."\0".$key;

        if (!isset($this->numbers[$name])) {
            if (\count($this->numbers) >= self::MAX_MARKS) {
                return $text;
            }

            $number = \count($this->numbers) + 1;
            $this->numbers[$name] = $number;
            $this->segments[$number] = new MarkedSegment($document, $language, $key, mb_strimwidth(Text::plain(TextMarks::strip($text)), 0, self::EXCERPT, '…', 'UTF-8'));
        }

        return TextMarks::wrap($this->numbers[$name], $text);
    }

    /**
     * @return array<int, MarkedSegment>
     */
    public function all(): array
    {
        return $this->segments;
    }

    #[Override]
    public function reset(): void
    {
        $this->segments = [];
        $this->numbers = [];
    }
}
