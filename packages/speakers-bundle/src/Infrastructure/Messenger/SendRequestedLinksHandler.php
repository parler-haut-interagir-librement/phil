<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Messenger;

use Phil\SpeakersBundle\Application\Message\SendRequestedLinks;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Mails the speaker who has the address a fresh link for each event whose link opens now. One the organisers never
 * sent, or revoked, or that expired, is theirs to give again.
 */
final readonly class SendRequestedLinksHandler
{
    public function __construct(
        private SpeakerRepository $speakers,
        private ParticipationRepository $participations,
        private SpeakerLinks $links,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SendRequestedLinks $message): void
    {
        $speaker = $this->speakers->byEmail($message->email);

        foreach ($speaker instanceof Speaker ? $this->participations->ofSpeaker($speaker->id) : [] as $participation) {
            if ($this->links->isOpen($participation)) {
                $this->bus->dispatch(new SendSpeakerLink($participation->id));
            }
        }
    }
}
