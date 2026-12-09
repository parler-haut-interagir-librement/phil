<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

use Phil\AdminNotes\Exception\InvalidNote;

/**
 * What a member asks to write: a body of 1 to 5 000 characters of plain text, line breaks kept, and who reads it.
 *
 * The body is trimmed, its line endings made `\n`; a control character other than a line break is refused. It is
 * never Markdown nor HTML: a template shows it escaped, its line breaks as breaks.
 */
final readonly class NoteDraft
{
    public const int MAX_BODY_LENGTH = 5000;

    public string $body;

    public function __construct(
        string $body,
        public Scope $scope = Scope::Staff,
    ) {
        $this->body = self::body($body);
    }

    /**
     * Reads a draft strictly from what a form, an API request or an import gives: `body`, a string, and `scope`,
     * `staff` (the default) or `personal`; any other key is refused.
     *
     * @param array<mixed> $data
     *
     * @throws InvalidNote
     */
    public static function fromArray(array $data): self
    {
        $unknown = array_diff(array_keys($data), ['body', 'scope']);

        if ([] !== $unknown) {
            throw InvalidNote::because(\sprintf('A note has no field "%s".', implode('", "', $unknown)));
        }

        $body = $data['body'] ?? null;
        $scope = $data['scope'] ?? Scope::Staff->value;

        if (!\is_string($body)) {
            throw InvalidNote::because('The body of a note is a string.');
        }

        if (!\is_string($scope) || !Scope::tryFrom($scope) instanceof Scope) {
            throw InvalidNote::because('The scope of a note is "staff" or "personal".');
        }

        return new self($body, Scope::from($scope));
    }

    /**
     * @return array{body: string, scope: string}
     */
    public function toArray(): array
    {
        return ['body' => $this->body, 'scope' => $this->scope->value];
    }

    /**
     * Checks a body as the library keeps it.
     *
     * @throws InvalidNote
     */
    public static function body(string $body): string
    {
        if (!mb_check_encoding($body, 'UTF-8')) {
            throw InvalidNote::because('The body of a note is UTF-8.');
        }

        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        $length = mb_strlen($body, 'UTF-8');

        if (0 === $length || $length > self::MAX_BODY_LENGTH || 1 === preg_match('/[^\P{C}\n]/u', $body)) {
            throw InvalidNote::because(\sprintf('The body of a note is 1 to %d characters, without a control character other than a line break.', self::MAX_BODY_LENGTH));
        }

        return $body;
    }
}
