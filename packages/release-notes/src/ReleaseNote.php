<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A release note as members read it: its text in one locale, its category and audience, and when it was announced.
 *
 * Its identifier comes from what it says and the day it was announced: the same note announced twice the same day —
 * a run of migrations replayed, two channels of one locale — is kept once.
 */
final readonly class ReleaseNote
{
    public string $id;

    public string $locale;

    public DateTimeImmutable $publishedAt;

    public function __construct(
        public NoteLine $line,
        string $locale,
        DateTimeImmutable $publishedAt,
    ) {
        $this->locale = Locale::check($locale);
        $this->publishedAt = $publishedAt->setTimezone(new DateTimeZone('UTC'));
        $this->id = hash('xxh128', implode("\n", [$this->locale, $line->category->value, $line->audience->value, $line->text, $this->publishedAt->format('Y-m-d')]));
    }
}
