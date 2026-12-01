<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Infrastructure\Mailer;

use Phil\ContactFormBundle\Application\ContactMessage;
use Phil\ContactFormBundle\Application\Recipients;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Sends a message to its recipients. It is sent from the site's own address — a visitor's address in `From` would
 * fail the domain's SPF and DMARC — with the visitor in `Reply-To`, so that answering answers them; never to the
 * visitor, which would make the form a relay for spam. Out-of-office replies are asked not to come back. Without a
 * sender of its own, the email takes the `From` the Mailer adds to every email, `framework.mailer.headers.From`.
 *
 * The email goes through Symfony Mailer's transports, rendered and sent in the request, never through
 * `MailerInterface`: an application that routes `SendEmailMessage` to a Messenger transport would otherwise queue the
 * email unrendered, with the visitor's name, address and message in its context, where the transport and its failure
 * transport keep them. A refusal of the transport is thrown to the caller at once.
 */
final readonly class ContactMailer
{
    public const string HTML_TEMPLATE = '@PhilContactForm/email/message.html.twig';

    public const string TEXT_TEMPLATE = '@PhilContactForm/email/message.txt.twig';

    public function __construct(
        private TransportInterface $transport,
        private Recipients $recipients,
        private ?string $sender,
        private string $subjectPrefix = '',
    ) {
    }

    /**
     * @throws TransportExceptionInterface when the transport refuses the email
     * @throws RateLimitExceededException  when the transport is past the limit of its own rate limiter
     */
    public function send(ContactMessage $message, ?string $locale = null): void
    {
        $subject = $this->line($message->subject ?? '');
        $email = new TemplatedEmail()
            ->to(...$this->recipients->for($message))
            ->replyTo(new Address((string) $message->email, $this->line((string) $message->name)))
            ->subject($this->subjectPrefix.('' === $subject ? $this->line((string) $message->name) : $subject))
            ->htmlTemplate(self::HTML_TEMPLATE)
            ->textTemplate(self::TEXT_TEMPLATE)
            ->context(['contact' => $message])
            ->locale($locale);

        if (null !== $this->sender) {
            $email->from($this->sender);
        }

        $email->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');
        $this->transport->send($email);
    }

    /**
     * A text for one header line: no line breaks, whatever the form was sent.
     */
    private function line(string $text): string
    {
        return trim(preg_replace('/[\r\n]+/', ' ', $text) ?? '');
    }
}
