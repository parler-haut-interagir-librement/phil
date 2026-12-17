<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Mailer;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkSender;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use SensitiveParameter;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Sends the claim link as a plain text email with Symfony Mailer, from the configured address, in the buyer's locale:
 * the template `@PhilCommerceStorefront/email/claim.txt.twig`, which the application overrides.
 *
 * The email goes through Mailer's transports, never `MailerInterface`: with `SendEmailMessage` routed to a Messenger
 * transport, the address and the link would wait in a queue. A refusal of the transport is thrown, so that Messenger
 * retries the `SendClaimLink` message, which carries identifiers only.
 */
final readonly class MailerClaimLinkSender implements ClaimLinkSender
{
    public function __construct(
        private TransportInterface $transport,
        private Environment $twig,
        private TranslatorInterface $translator,
        private string $from,
    ) {
    }

    #[Override]
    public function send(EmailAddress $to, #[SensitiveParameter] string $url, string $orderNumber, ?string $locale): void
    {
        $this->transport->send(new Email()
            ->from(new Address($this->from))
            ->to(new Address($to->value))
            ->subject($this->translator->trans('storefront.claim.email.subject', ['%number%' => $orderNumber], 'phil_commerce_storefront', $locale))
            ->text($this->twig->render('@PhilCommerceStorefront/email/claim.txt.twig', ['url' => $url, 'number' => $orderNumber, 'locale' => $locale])));
    }
}
