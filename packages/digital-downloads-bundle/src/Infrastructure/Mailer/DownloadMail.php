<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Mailer;

use Phil\DigitalDownloads\Exception\InvalidDownload;
use SensitiveParameter;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The two emails of the bundle, in plain text, from the configured address and in the recipient's locale: the link
 * that confirms a request for a free product, and the address of the download page. Their templates,
 * `@PhilDigitalDownloads/email/confirm.txt.twig` and `email/page.txt.twig`, are the application's to override.
 *
 * They go through Mailer's transports, never `MailerInterface`: with `SendEmailMessage` routed to a Messenger
 * transport, the secret link would wait in a queue. A refusal of the transport is thrown to the caller.
 */
final readonly class DownloadMail
{
    public function __construct(
        private TransportInterface $transport,
        private Environment $twig,
        private TranslatorInterface $translator,
        private string $from,
    ) {
    }

    /**
     * Refuses an address no email can be written to, which `Email::normalize()` of phil/digital-downloads lets through:
     * it checks the shape alone.
     *
     * @throws InvalidDownload
     */
    public static function check(string $email): void
    {
        try {
            new Address($email);
        } catch (MimeException) {
            throw InvalidDownload::because('No email can be sent to the address.');
        }
    }

    /**
     * @param list<string> $titles the titles of the files the request gives
     */
    public function confirmation(string $to, #[SensitiveParameter] string $url, array $titles, ?string $locale): void
    {
        $this->send($to, 'downloads.confirm.email.subject', 'email/confirm.txt.twig', ['url' => $url, 'titles' => $titles], $locale);
    }

    public function page(string $to, #[SensitiveParameter] string $url, ?string $locale): void
    {
        $this->send($to, 'downloads.page.email.subject', 'email/page.txt.twig', ['url' => $url], $locale);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(string $to, string $subject, string $template, array $context, ?string $locale): void
    {
        $this->transport->send(new Email()
            ->from(new Address($this->from))
            ->to(new Address($to))
            ->subject($this->translator->trans($subject, [], 'phil_digital_downloads', $locale))
            ->text($this->twig->render('@PhilDigitalDownloads/'.$template, [...$context, 'locale' => $locale])));
    }
}
