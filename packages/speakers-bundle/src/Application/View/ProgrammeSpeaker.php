<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

/**
 * A speaker as a programme names them.
 */
final readonly class ProgrammeSpeaker
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $pronouns,
        public ?string $headline,
        public ?string $biography,
        public bool $hasPage,
    ) {
    }
}
