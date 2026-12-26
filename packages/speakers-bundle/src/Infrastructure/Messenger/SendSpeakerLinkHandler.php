<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Messenger;

use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Infrastructure\Mailer\SpeakerMail;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Mails a speaker a fresh personal link. One without an address, or no longer invited, is skipped.
 */
final readonly class SendSpeakerLinkHandler
{
    public function __construct(
        private ParticipationRepository $participations,
        private SpeakerRepository $speakers,
        private SpeakerEventRepository $events,
        private SpeakerLinks $links,
        private SpeakerMail $mail,
        private MailerInterface $mailer,
    ) {
    }

    public function __invoke(SendSpeakerLink $message): void
    {
        $participation = $this->participations->get($message->participation);

        if (!$participation instanceof Participation) {
            return;
        }

        $speaker = $this->speakers->get($participation->speaker);
        $event = $this->events->get($participation->event);
        $email = $speaker?->email();

        if (!$speaker instanceof Speaker || !$event instanceof SpeakerEvent || null === $email) {
            return;
        }

        $this->mailer->send($this->mail->link($speaker, $email, $event, $this->links->issueTo($participation)));
    }
}
