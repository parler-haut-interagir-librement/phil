<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

/**
 * Someone registered to a talk.
 */
final readonly class Attendee
{
    /**
     * @param string      $id    the application's identifier
     * @param string|null $email where a message reaches them, `null` when none may
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $email = null,
        public ?string $locale = null,
    ) {
    }
}
