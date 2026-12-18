<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Subscription;

use Phil\ShareLinks\ShareLink;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Infrastructure\Http\ShareController;
use Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController;
use SensitiveParameter;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * The two emails of a subscription, in plain text and in the language it was asked in: the link of its confirmation,
 * then each change. A change carries the headers of a one-click unsubscription (RFC 8058).
 */
final readonly class SubscriptionMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $sender,
        private LinkOrigin $origin = new LinkOrigin(),
    ) {
    }

    public function confirmation(Subscription $subscription, ShareLink $link, #[SensitiveParameter] string $token): void
    {
        $this->mailer->send($this->email($subscription, 'confirmation', [
            'label' => $link->label,
            'confirm_url' => $this->url(SubscriptionController::CONFIRM, ['token' => $token]),
        ]));
    }

    public function change(Subscription $subscription, ShareLink $link, #[SensitiveParameter] string $token, #[SensitiveParameter] string $address, string $summary): void
    {
        $stop = $this->url(SubscriptionController::STOP, ['token' => $token]);
        $email = $this->email($subscription, 'change', [
            'label' => $link->label,
            'summary' => $summary,
            'page_url' => $this->url(ShareController::OPEN, ['address' => $address]),
            'stop_url' => $stop,
        ]);
        $email->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$stop.'>');
        $email->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

        $this->mailer->send($email);
    }

    /**
     * @param array<string, string> $context
     */
    private function email(Subscription $subscription, string $template, array $context): Email
    {
        $context = ['locale' => $subscription->locale, ...$context];

        return new Email()
            ->from($this->sender)
            ->to($subscription->email)
            ->subject(trim($this->twig->render('@PhilShareLinks/subscription/'.$template.'.subject.txt.twig', $context)))
            ->text($this->twig->render('@PhilShareLinks/subscription/'.$template.'.txt.twig', $context));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(string $route, array $parameters): string
    {
        return $this->origin->link($this->urls, $route, $parameters);
    }
}
