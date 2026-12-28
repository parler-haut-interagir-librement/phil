<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Application;

use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Event\SmsReceived;
use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Domain\Keyword;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Notifier\Message\SmsMessage;
use Symfony\Component\Notifier\TexterInterface;

/**
 * Reads a text received: STOP withdraws the sender's consent at once, its message kept as proof; START gives it back;
 * HELP asks who writes. Each keyword is answered with the reply configured for it, if any — the answer to STOP is the
 * one text a number that withdrew may still receive —, except a STOP or a START that came too late to change the
 * consent, whose answer would be wrong. Every text received, a keyword or not, then leaves as an event.
 */
final readonly class SmsReceiver
{
    /**
     * @param array<value-of<Keyword>, ?string> $replies the answer to each keyword, `null` or missing for none
     * @param ?string                           $from    the sender of the answers when the text received names no
     *                                                   number it was sent to
     */
    public function __construct(
        private Consents $consents,
        private TexterInterface $texter,
        private ?EventDispatcherInterface $events = null,
        private array $replies = [],
        private ?string $from = null,
    ) {
    }

    /**
     * @return ?Keyword the keyword the text was, or `null` for a message
     */
    public function receive(InboundSms $sms): ?Keyword
    {
        $keyword = Keyword::fromMessage($sms->body);

        $answered = match ($keyword) {
            Keyword::Stop => $this->consents->text($sms, ConsentStatus::OptedOut),
            Keyword::Start => $this->consents->text($sms, ConsentStatus::OptedIn),
            default => true,
        };
        $reply = null === $keyword || !$answered ? null : ($this->replies[$keyword->value] ?? null);

        if (null !== $reply && '' !== trim($reply)) {
            $this->texter->send(new SmsMessage(Consents::key($sms->from), $reply, $sms->to ?? $this->from ?? ''));
        }

        $this->events?->dispatch(new SmsReceived($sms, $keyword));

        return $keyword;
    }
}
