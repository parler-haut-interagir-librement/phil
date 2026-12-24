<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Sending;

use Phil\MailAuthCheck\Finding;
use Phil\MailAuthCheck\MailAuthCheck;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Throwable;

/**
 * Warns in the log when a message sent outside a campaign, a confirmation or a template sent on its own, leaves with a
 * sender profile whose SPF, DKIM or DMARC fails. It never holds the message, even when the DNS or the counter fails:
 * `SendingCheck` holds campaigns.
 */
final readonly class AuthenticationWarning
{
    private LoggerInterface $logger;

    /**
     * @param RateLimiterFactoryInterface $limiter how often the DNS is read for one profile, by its name
     */
    public function __construct(
        private MailAuthCheck $authentication,
        private RateLimiterFactoryInterface $limiter,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function warn(SenderProfile $profile): void
    {
        try {
            if (!$this->limiter->create($profile->name)->consume()->isAccepted()) {
                return;
            }

            $failures = $this->authentication->check($profile->authentication())->failures();
        } catch (Throwable $throwable) {
            $this->logger->warning('The SPF, DKIM and DMARC of the sender profile {profile} could not be checked; the message is sent.', [
                'profile' => $profile->name,
                'exception' => $throwable,
            ]);

            return;
        }

        if ([] === $failures) {
            return;
        }

        $this->logger->warning('The sender profile {profile} sends messages receivers may refuse: {failures}', [
            'profile' => $profile->name,
            'failures' => implode(' ', array_map(static fn (Finding $finding): string => $finding->message, $failures)),
            'codes' => array_map(static fn (Finding $finding): string => $finding->code, $failures),
        ]);
    }
}
