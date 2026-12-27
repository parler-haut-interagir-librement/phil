<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Mailer;

use Phil\AccessLinks\IssuedLink;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The mails of the bundle, in plain text and in the language of who reads them: the personal link of a speaker, and
 * the message of a speaker to an attendee.
 */
final readonly class SpeakerMail
{
    public const string DOMAIN = 'phil_speakers';

    public function __construct(
        private TranslatorInterface $translator,
        private ?Address $from = null,
        private string $defaultLocale = 'en',
    ) {
    }

    public function link(Speaker $speaker, string $to, SpeakerEvent $event, IssuedLink $link): Email
    {
        $locale = $speaker->locale() ?? $this->defaultLocale;
        $parameters = ['%name%' => $speaker->name(), '%event%' => $event->name(), '%link%' => $link->url->toString()];

        return $this->mail(new Address($to, $speaker->name()), $this->translator->trans('mail.link.subject', $parameters, self::DOMAIN, $locale), $this->translator->trans('mail.link.body', $parameters, self::DOMAIN, $locale));
    }

    public function message(AttendeeMessage $message, Speaker $speaker, Talk $talk, SpeakerEvent $event, Attendee $attendee, string $to): Email
    {
        $locale = $attendee->locale ?? $this->defaultLocale;
        $footer = $this->translator->trans('mail.message.footer', ['%speaker%' => $speaker->name(), '%talk%' => $talk->title(), '%event%' => $event->name()], self::DOMAIN, $locale);

        return $this->mail(new Address($to, $attendee->name), $message->subject, $message->body."\n\n-- \n".$footer);
    }

    private function mail(Address $to, string $subject, string $text): Email
    {
        $email = new Email()->to($to)->subject($subject)->text($text."\n");

        return $this->from instanceof Address ? $email->from($this->from) : $email;
    }
}
