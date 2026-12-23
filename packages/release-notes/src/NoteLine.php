<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use Phil\ReleaseNotes\Exception\InvalidReleaseNote;

/**
 * A release note as a migration writes it with phil/migration's `note()`: an item of a Markdown list, maybe headed by
 * its category and its audience, then its text on one line.
 *
 * ```text
 * * A new calendar.
 * * [fixed] Dates in the past are refused.
 * - [improved] [admins] The export of members is twice as fast.
 * ```
 *
 * The tags come first, each once, in either order; a bracket that is not one of them begins the text. The text may
 * carry Markdown, a link to the documentation or to a demonstration video among it.
 */
final readonly class NoteLine
{
    public const int MAX_TEXT_LENGTH = 1_000;

    public string $text;

    /**
     * @throws InvalidReleaseNote when the text is empty, longer than 1 000 characters, or holds a control character or
     *                            one that turns the direction of the text
     */
    public function __construct(
        string $text,
        public Category $category = Category::New,
        public Audience $audience = Audience::Members,
    ) {
        $text = trim($text);

        // The other format characters stay: a joined emoji, a soft hyphen and Persian words hold some. One that turns the
        // direction could show a text that reads otherwise.
        $refused = 1 !== preg_match('/^[^\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+$/uD', $text);

        if ($refused || 1 !== preg_match('/[^\p{C}\p{Z}]/u', $text) || mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw InvalidReleaseNote::because(\sprintf('A release note is one line of 1 to %d visible characters, without a control character nor one that turns the direction of the text; "%s" is not.', self::MAX_TEXT_LENGTH, mb_substr($text, 0, 40)));
        }

        $this->text = $text;
    }

    /**
     * The note a line of a message holds, or null when the line is not an item of a list: a title, a blank line.
     *
     * @throws InvalidReleaseNote when the line is an item whose text the note refuses
     */
    public static function parse(string $line): ?self
    {
        if (1 !== preg_match('/^[*-] +(.*)/s', $line, $item)) {
            return null;
        }

        $rest = $item[1];
        $category = null;
        $audience = null;

        while (1 === preg_match('/^\[([a-z]+)\] *(.*)/s', $rest, $tag)) {
            $asCategory = null === $category ? Category::tryFrom($tag[1]) : null;
            $asAudience = null === $audience ? Audience::tryFrom($tag[1]) : null;

            if (null === $asCategory && null === $asAudience) {
                break;
            }

            $category ??= $asCategory;
            $audience ??= $asAudience;
            $rest = $tag[2];
        }

        return new self($rest, $category ?? Category::New, $audience ?? Audience::Members);
    }

    /**
     * The line that reads back as this note, both tags written.
     */
    public function toLine(): string
    {
        return \sprintf('* [%s] [%s] %s', $this->category->value, $this->audience->value, $this->text);
    }
}
