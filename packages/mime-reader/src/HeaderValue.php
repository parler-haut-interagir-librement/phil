<?php

declare(strict_types=1);

namespace Phil\MimeReader;

use Phil\MimeReader\Internal\Charset;
use Phil\MimeReader\Internal\EncodedWords;

/**
 * A header value with parameters, as `Content-Type` and `Content-Disposition` carry them: the value before the first
 * semicolon, then the parameters by name in lowercase. A parameter split in sections or given with its character set
 * (RFC 2231) is joined and decoded; one written as encoded words (RFC 2047), as some mailers do for file names, is
 * decoded too, except `boundary`, which is compared as written. Comments are removed, except from the values of
 * `filename` and `name`: mailers write `filename=report (1).pdf` without quotes. Every parameter is valid UTF-8.
 */
final readonly class HeaderValue
{
    private const array FILE_NAMES = ['filename', 'name'];

    /**
     * @param array<string, string> $parameters
     * @param bool                  $incomplete whether parameters past the limit were left unread, or another reader
     *                                          could read other values: a parameter given twice, a section missing, a
     *                                          comment never closed
     */
    public function __construct(
        public string $value,
        public array $parameters = [],
        public bool $incomplete = false,
    ) {
    }

    /**
     * Reads a value and at most `$limit` parameters; a segment without `=` and a name that is not a token are skipped.
     */
    public static function parse(string $text, int $limit = 32): self
    {
        [$segments, $closed] = self::segments($text, true);
        $incomplete = !$closed;

        if (!$closed) {
            [$segments] = self::segments($text, false);
        }

        $value = self::unquote(trim(array_shift($segments)));
        $plain = [];
        /** @var array<string, array<int, array{string, bool}>> $sections */
        $sections = [];

        foreach ($segments as $segment) {
            $equals = strpos($segment, '=');

            if (false === $equals) {
                continue;
            }

            $name = strtolower(trim(substr($segment, 0, $equals)));
            $raw = trim(substr($segment, $equals + 1));

            if (1 !== preg_match('/^([!#$%&\'+.0-9^_`a-z{|}~-]+?)(?:\*(\d{1,3}))?(\*)?$/', $name, $match)) {
                continue;
            }

            $base = $match[1];

            if (!isset($plain[$base]) && !isset($sections[$base]) && \count($plain) + \count($sections) >= $limit) {
                $incomplete = true;

                continue;
            }

            $extended = isset($match[3]);
            $text = $extended ? $raw : self::unquote($raw);
            // Few readers decode an extended boundary, and one outside ASCII is not read back as it was written.
            $incomplete = $incomplete || ('boundary' === $base && ($extended || 1 === preg_match('/[^ -~]/', $text)));

            if ('' === ($match[2] ?? '') && !$extended) {
                $incomplete = $incomplete || ($plain[$base] ?? $text) !== $text;
                $plain[$base] = $text;
            } else {
                $number = (int) ($match[2] ?? 0);
                $incomplete = $incomplete || ($sections[$base][$number] ?? [$text, $extended]) !== [$text, $extended];
                $sections[$base][$number] = [$text, $extended];
            }
        }

        [$parameters, $doubtful] = self::decoded($plain, $sections);

        return new self($value, $parameters, $incomplete || $doubtful);
    }

    public function parameter(string $name): ?string
    {
        return $this->parameters[strtolower($name)] ?? null;
    }

    /**
     * Every parameter decoded, and whether a section is missing or the two forms of a name disagree.
     *
     * @param array<string, string>                          $plain
     * @param array<string, array<int, array{string, bool}>> $sections
     *
     * @return array{array<string, string>, bool}
     */
    private static function decoded(array $plain, array $sections): array
    {
        $parameters = [];
        $doubtful = false;

        foreach ($plain as $name => $text) {
            $parameters[$name] = 'boundary' === $name ? Charset::toUtf8($text, null) : EncodedWords::decode($text);
        }

        foreach ($sections as $name => $pieces) {
            ksort($pieces);
            $joined = self::joined($pieces);
            // A file name is often given in both forms, for the readers that know only the plain one.
            $doubtful = $doubtful || !array_is_list($pieces)
                || (!\in_array($name, self::FILE_NAMES, true) && ($parameters[$name] ?? $joined) !== $joined);
            $parameters[$name] = $joined;
        }

        return [$parameters, $doubtful];
    }

    /**
     * The sections in their order, those marked extended percent-decoded, the set and language of the first removed,
     * then the whole converted from that set.
     *
     * @param array<int, array{string, bool}> $pieces
     */
    private static function joined(array $pieces): string
    {
        $charset = null;
        $bytes = '';
        $first = true;

        foreach ($pieces as [$text, $extended]) {
            if ($extended && $first && 1 === preg_match("/^([^']*)'[^']*'(.*)$/s", $text, $match)) {
                $charset = $match[1];
                $text = $match[2];
            }

            $bytes .= $extended ? rawurldecode($text) : $text;
            $first = false;
        }

        return Charset::toUtf8($bytes, $charset);
    }

    /**
     * The value split at the semicolons outside quotes and, with `$comments`, outside comments, each comment replaced
     * by a space, and whether every comment is closed.
     *
     * @return array{non-empty-list<string>, bool}
     */
    private static function segments(string $value, bool $comments): array
    {
        $segments = [''];
        $quoted = false;
        $depth = 0;
        // The value before the first semicolon has no name.
        $named = true;
        $literal = false;
        $length = \strlen($value);

        for ($i = 0; $i < $length; ++$i) {
            $char = $value[$i];

            if (0 !== $depth) {
                $i += '\\' === $char ? 1 : 0;
                $depth += match ($char) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            } elseif ('\\' === $char && $quoted) {
                $segments[\count($segments) - 1] .= $char.substr($value, ++$i, 1);
            } elseif ('(' === $char && $comments && !$quoted && !$literal) {
                $depth = 1;
                $segments[\count($segments) - 1] .= ' ';
            } elseif (';' === $char && !$quoted) {
                $segments[] = '';
                $named = false;
                $literal = false;
            } else {
                if ('=' === $char && !$named) {
                    $named = true;
                    $literal = \in_array(strtolower(trim(explode('*', $segments[\count($segments) - 1])[0])), self::FILE_NAMES, true);
                }

                $quoted = '"' === $char ? !$quoted : $quoted;
                $segments[\count($segments) - 1] .= $char;
            }
        }

        return [$segments, 0 === $depth];
    }

    private static function unquote(string $value): string
    {
        if (\strlen($value) >= 2 && str_starts_with($value, '"') && str_ends_with($value, '"')) {
            return (string) preg_replace('/\\\\(.)/s', '$1', substr($value, 1, -1));
        }

        return $value;
    }
}
