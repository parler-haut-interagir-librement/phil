<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Extraction;

/**
 * The addresses of a `srcset` attribute, read as the HTML Standard reads its candidates: separated by commas, each an
 * address followed by an optional descriptor (`2x`, `640w`). An address may hold commas inside it; the commas that
 * close it are dropped. A descriptor may hold commas inside parentheses.
 *
 * A candidate whose descriptors are not valid — `0w`, `2x 640w`, a width given twice, a word — is discarded by the
 * browser, which never requests it: it is returned marked as such.
 *
 * One pass over the value, with no backtracking: linear in its length.
 *
 * @internal
 */
final class SrcsetParser
{
    private const string SPACES = " \t\n\r\f";

    private const string SPACES_AND_COMMAS = " \t\n\r\f,";

    /**
     * @return list<array{string, bool}> each address, and whether the browser discards its candidate
     */
    public static function candidates(string $srcset, int $max): array
    {
        $urls = [];
        $length = \strlen($srcset);
        $position = 0;

        while (\count($urls) < $max) {
            $position += strspn($srcset, self::SPACES_AND_COMMAS, $position);

            if ($position >= $length) {
                break;
            }

            $size = strcspn($srcset, self::SPACES, $position);
            $url = substr($srcset, $position, $size);
            $position += $size;
            $trimmed = rtrim($url, ',');

            $discarded = false;

            // An address that ends with a comma has no descriptor: the next candidate starts after it.
            if ($trimmed === $url) {
                $end = self::afterDescriptor($srcset, $position, $length);
                $discarded = !self::validDescriptors(substr($srcset, $position, $end - $position));
                $position = $end;
            }

            // The address starts after the spaces and commas skipped: it is never empty, even trimmed.
            $urls[] = [$trimmed, $discarded];
        }

        return $urls;
    }

    /**
     * The position of the comma that ends the descriptor that starts here, which the next candidate skips, or the end.
     */
    private static function afterDescriptor(string $srcset, int $position, int $length): int
    {
        $depth = 0;

        for (; $position < $length; ++$position) {
            $character = $srcset[$position];

            if ('(' === $character) {
                ++$depth;
            } elseif (')' === $character && $depth > 0) {
                --$depth;
            } elseif (',' === $character && 0 === $depth) {
                return $position;
            }
        }

        return $length;
    }

    /**
     * Whether the descriptors of a candidate are valid by the HTML Standard: at most one width (`640w`) or one density
     * (`2x`), a height (`480h`) only beside a width, each a number the standard accepts.
     */
    private static function validDescriptors(string $descriptors): bool
    {
        $seen = [];

        foreach (array_filter(explode(' ', strtr($descriptors, "\t\n\r\f", '    ')), static fn (string $token): bool => '' !== $token) as $token) {
            $kind = substr($token, -1);
            $number = substr($token, 0, -1);
            $valid = match ($kind) {
                'w', 'h' => 1 === preg_match('/^\d+$/D', $number) && (int) $number > 0,
                'x' => 1 === preg_match('/^(?:\d+(?:\.\d+)?|\.\d+)(?:[eE][+-]?\d+)?$/D', $number),
                default => false,
            };

            if (!$valid || isset($seen[$kind])) {
                return false;
            }

            $seen[$kind] = true;
        }

        return (!isset($seen['x']) || !isset($seen['w'])) && (!isset($seen['h']) || isset($seen['w']));
    }
}
