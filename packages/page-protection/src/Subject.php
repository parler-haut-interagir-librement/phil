<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\PageProtection\Exception\InvalidProtection;

/**
 * The identifier of what a protection guards: the application's page identifier, or `title:<slug>` for a title kept
 * from creation. Between 1 and 255 bytes, without a control character; the library compares it exactly.
 */
final class Subject
{
    public const int MAX_BYTES = 255;

    public const string TITLE_PREFIX = 'title:';

    private function __construct()
    {
    }

    /**
     * The identifier, unchanged.
     *
     * @throws InvalidProtection when it is empty, longer than 255 bytes or holds a control character
     */
    public static function check(string $subject): string
    {
        if ('' === $subject || \strlen($subject) > self::MAX_BYTES || 1 === preg_match('/[\x00-\x1F\x7F]/', $subject)) {
            throw InvalidProtection::because('the subject is empty, longer than 255 bytes or holds a control character');
        }

        return $subject;
    }

    /**
     * The subject of a title kept from creation, the gesture `Create`: `title:` and the slug the application gives.
     *
     * @throws InvalidProtection when the slug is empty, the subject longer than 255 bytes or it holds a control character
     */
    public static function title(string $slug): string
    {
        if ('' === $slug) {
            throw InvalidProtection::because('the title is empty');
        }

        return self::check(self::TITLE_PREFIX.$slug);
    }
}
