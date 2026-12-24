<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Sending;

use Phil\MailAuthCheck\SenderProfile as MailAuthProfile;
use Phil\NewsletterBundle\Application\Exception\SenderNotIdentified;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\ValueObject\SenderIdentity;
use Phil\NewsletterBundle\Domain\ValueObject\SendWindow;

/**
 * Who a message comes from and how it goes out: the sender's address and name, the reply address, the one Mailer
 * transport it uses — never another, there is no rotation —, the hours it sends in, its daily ceiling, the pace per
 * recipient domain, what the DNS of its domain should say before a campaign starts, and who sends, which every message
 * says: a profile that lacks it sends nothing.
 */
final readonly class SenderProfile
{
    public SendWindow $window;

    /**
     * @param array<string, int> $domainRates      messages per minute to a recipient domain, `gmail.com` => 60; every other
     *                                             domain takes `$rate`, each counted on its own
     * @param list<string>       $dkimSelectors    the selectors its transport signs with, such as `s1`
     * @param list<string>       $spfIncludes      the domains its SPF record should include, such as the provider's
     * @param ?string            $returnPathDomain the domain bounces go to; the sender's when null
     */
    public function __construct(
        public string $name,
        public string $from,
        public string $fromName = '',
        public ?string $replyTo = null,
        public ?string $transport = null,
        ?SendWindow $window = null,
        public ?int $dailyCap = null,
        public int $rate = 120,
        public array $domainRates = [],
        public ?string $unsubscribeMailbox = null,
        public array $dkimSelectors = [],
        public array $spfIncludes = [],
        public ?string $returnPathDomain = null,
        public ?SenderIdentity $identity = null,
    ) {
        $this->window = $window ?? SendWindow::always();

        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $name)) {
            throw InvalidNewsletterValue::because(\sprintf('"%s" is not a sender profile name.', $name));
        }

        if ($rate < 1 || (null !== $dailyCap && $dailyCap < 1) || [] !== array_filter($domainRates, static fn (int $limit): bool => $limit < 1)) {
            throw InvalidNewsletterValue::because(\sprintf('The rates and the daily ceiling of the sender profile "%s" are positive.', $name));
        }
    }

    /**
     * Who sends the messages of the profile.
     *
     * @throws SenderNotIdentified when the profile does not say it
     */
    public function identified(): SenderIdentity
    {
        return $this->identity ?? throw SenderNotIdentified::of($this->name);
    }

    /**
     * The domain of the sender's address.
     */
    public function domain(): string
    {
        return substr((string) strrchr($this->from, '@'), 1);
    }

    /**
     * What the DNS should say of the profile, judged as for a bulk sender.
     */
    public function authentication(): MailAuthProfile
    {
        return new MailAuthProfile($this->domain(), $this->returnPathDomain, $this->dkimSelectors, $this->spfIncludes, bulk: true);
    }

    /**
     * Messages per minute to a recipient domain.
     */
    public function rateFor(string $domain): int
    {
        return $this->domainRates[strtolower($domain)] ?? $this->rate;
    }
}
