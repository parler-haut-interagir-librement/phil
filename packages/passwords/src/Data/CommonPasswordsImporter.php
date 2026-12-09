<?php

declare(strict_types=1);

namespace Phil\Passwords\Data;

use Phil\Passwords\Exception\InvalidDictionary;
use Phil\Passwords\Strength\Dictionary;

/**
 * Turns a measured list of leaked passwords, such as those of SecLists, into `data/dictionaries/passwords.php`.
 *
 * The order of the list is kept: it is the count of a breach, the most common first, and the rank of an entry is its
 * position. Entries are lowercased as `Dictionary` reads them, so `Password` and `password` take the rank of the first.
 * bin/import-common-passwords.php runs it on a checkout of SecLists.
 */
final class CommonPasswordsImporter
{
    /** ASVS 5.0 6.2.4 refuses the 3 000 most common passwords. */
    public const int COUNT = 3000;

    /**
     * The first `$count` distinct entries of the list, lowercase. A line that is not UTF-8, holds a control character or
     * is longer than `Dictionary::MAX_ENTRY_LENGTH` is skipped: the estimator could never match it.
     *
     * @param iterable<string> $lines one password per line, the most common first; a trailing carriage return is dropped
     * @param positive-int     $count
     *
     * @return list<string>
     *
     * @throws InvalidDictionary when the list holds fewer than `$count` entries kept
     */
    public function select(iterable $lines, int $count = self::COUNT): array
    {
        $seen = [];

        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");

            if (1 !== preg_match(\sprintf('/\A\P{Cc}{1,%d}\z/u', Dictionary::MAX_ENTRY_LENGTH), $line)) {
                continue;
            }

            $seen[mb_strtolower($line)] = true;

            if (\count($seen) === $count) {
                return array_map(strval(...), array_keys($seen));
            }
        }

        throw new InvalidDictionary(\sprintf('The list holds %d entries the estimator can use; %d are needed.', \count($seen), $count));
    }

    /**
     * The PHP file of the dictionary, its notice — the source and its licence — as comments above the entries.
     *
     * @param list<string> $entries
     *
     * @throws InvalidDictionary when the notice holds `?>`, which ends a comment and PHP with it, a control character or
     *                           bytes that are not UTF-8
     */
    public function render(array $entries, string $notice): string
    {
        $lines = explode("\n", rtrim($notice, "\n"));

        foreach ($lines as $line) {
            if (str_contains($line, '?>') || 1 !== preg_match('/\A\P{Cc}*\z/u', $line)) {
                throw new InvalidDictionary('The notice of the dictionary is plain text, without "?>".');
            }
        }

        $php = "<?php\n\ndeclare(strict_types=1);\n\n";

        foreach ($lines as $line) {
            $php .= rtrim('// '.$line)."\n";
        }

        $php .= "\nreturn [\n";

        foreach ($entries as $entry) {
            $php .= "    '".strtr($entry, ['\\' => '\\\\', "'" => "\\'"])."',\n";
        }

        return $php."];\n";
    }
}
