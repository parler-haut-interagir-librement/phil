<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Mailer;

use Override;
use Phil\PrivacyBundle\Application\Contract\RectificationInbox;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * Sends each rectification asked without an account to the mailbox of the person who answers the requests, its
 * `Reply-To` the verified address, so that the answer goes to the person and nowhere else. The text is
 * `@PhilPrivacy/guest/rectification.txt.twig`, its block `subject` the subject. It goes through the mailer's transports
 * at once, as the links do, rather than sit in a message queue with the person's words.
 */
final readonly class MailerRectificationInbox implements RectificationInbox
{
    public const string TEMPLATE = '@PhilPrivacy/guest/rectification.txt.twig';

    public function __construct(
        private TransportInterface $transport,
        private Environment $twig,
        private string $to,
        private ?string $from,
    ) {
    }

    #[Override]
    public function receive(GuestRectification $rectification): void
    {
        $context = [
            'id' => $rectification->requestId,
            'email' => $rectification->email,
            'correction' => $rectification->correction,
            'requested_at' => $rectification->requestedAt,
            'confirmed_at' => $rectification->confirmedAt,
        ];
        $template = $this->twig->load(self::TEMPLATE);

        $email = new Email()
            ->to(Address::create($this->to))
            ->replyTo(new Address($rectification->email))
            ->subject(trim($template->renderBlock('subject', $context)))
            ->text($template->render($context));
        if (null !== $this->from) {
            $email->from(Address::create($this->from));
        }

        $this->transport->send($email);
    }
}
