<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * The subject of a thread, as two mails of one conversation share it once their reply and forward prefixes are gone.
 *
 * It finds a thread only probably: two different requests may both be called "Invoice". A handler that files a reply
 * by its subject alone should say so, and look among the threads of the same correspondent, recent ones only.
 */
final class ThreadSubject
{
    public const int MAX_BYTES = 998;

    /**
     * The reply and forward prefixes of the mail programs, in English, French, German, the Nordic languages, Dutch and
     * Italian — not its one-letter "R:" and "I:", which open ordinary subjects too —, a counter such as "Re[2]:" or
     * "Re(2):" included; a space may come before the colon, as French writes it. Every prefix at the start goes at
     * once; the possessive spaces keep the regular expression from backtracking.
     */
    private const string PREFIXES = '/^\s*+(?:(?:re|fwd?|tr|réf?|aw|wg|sv|vs|vb|antw|doorst|rif)\s*+(?:\[\d{1,3}\]|\(\d{1,3}\))?\s*+:\s*+)+/iu';

    /**
     * The subject without its prefixes, its white space collapsed, in lowercase; empty when nothing else is left.
     */
    public static function normalize(string $subject): string
    {
        $subject = mb_scrub(substr($subject, 0, self::MAX_BYTES), 'UTF-8');

        return mb_strtolower(trim((string) preg_replace([self::PREFIXES, '/\s+/u'], ['', ' '], $subject)), 'UTF-8');
    }

    /**
     * Whether two subjects name the same thread: the same once normalized, and not empty.
     */
    public static function same(string $one, string $other): bool
    {
        $one = self::normalize($one);

        return '' !== $one && $one === self::normalize($other);
    }
}
