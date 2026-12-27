<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

/**
 * The public page of a speaker.
 */
final readonly class SpeakerPage
{
    /**
     * @param list<PublicTalk> $talks of every event, the most recent first
     */
    public function __construct(
        public string $id,
        public SpeakerProfile $profile,
        public array $talks,
    ) {
    }
}
