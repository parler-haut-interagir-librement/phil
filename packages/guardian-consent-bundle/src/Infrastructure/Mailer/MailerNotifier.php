<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Mailer;

use Override;
use Phil\GuardianConsent\ConfirmationToken;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Application\Contract\MemberDirectory;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController;
use Phil\GuardianConsentBundle\Infrastructure\Http\MemberController;
use SensitiveParameter;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * The two messages, written by the templates `email/confirmation.html.twig` and `email/handover.html.twig`, each with
 * the blocks `subject`, `text` and `html`, in the language of the request that sends them.
 *
 * They go through the mailer's transports at once, never through Messenger: the confirmation carries the token, which
 * would otherwise rest, readable, in a queue.
 */
final readonly class MailerNotifier implements Notifier
{
    public function __construct(
        private TransportInterface $transport,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private FeatureCatalog $catalog,
        private MemberDirectory $directory,
        private string $from,
        private LinkOrigin $origin = new LinkOrigin(),
    ) {
    }

    #[Override]
    public function sendConfirmation(ConsentRequest $request, #[SensitiveParameter] ConfirmationToken $token): void
    {
        $this->send($request->guardian->email, 'confirmation', [
            'link' => $this->origin->link($this->urls, ConfirmationController::OPEN, ['token' => $token->toString()]),
            'member_name' => $this->directory->nameOf($request->member),
            'features' => array_map(fn (Feature $feature): string => $this->catalog->labels[$feature->name] ?? $feature->name, $request->features),
            'expires_at' => $request->expiresAt,
        ]);
    }

    #[Override]
    public function sendHandoverNotice(MemberId $member): bool
    {
        $address = $this->directory->addressOf($member);

        if (null === $address) {
            return false;
        }

        $this->send($address, 'handover', ['link' => $this->origin->link($this->urls, MemberController::HANDOVER_FORM)]);

        return true;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(string $to, string $message, array $context): void
    {
        $template = $this->twig->load('@PhilGuardianConsent/email/'.$message.'.html.twig');

        $this->transport->send(new Email()
            ->from(Address::create($this->from))
            ->to(new Address($to))
            ->subject(trim($template->renderBlock('subject', $context)))
            ->text($template->renderBlock('text', $context))
            ->html($template->renderBlock('html', $context)));
    }
}
