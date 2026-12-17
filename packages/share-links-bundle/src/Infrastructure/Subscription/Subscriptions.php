<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Subscription;

use Phil\EmailAddress\EmailAddress;
use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinkStatus;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinksBundle\Application\Port\SubscriptionStore;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * The subscriptions of anonymous readers to the changes of what a link shares, with a double opt-in: an address
 * receives the link of its confirmation, then nothing until that link is followed.
 *
 * Asking again for a confirmed address changes nothing and sends nothing, so a stranger learns nothing of who
 * subscribed. The application announces a change with `changed()`; only the links that still open are told, and a
 * link that covers its descendants is told of a change below it.
 */
final readonly class Subscriptions
{
    public function __construct(
        private SubscriptionStore $subscriptions,
        private ShareLinkStore $links,
        private TokenHasher $tokens,
        private Hierarchy $hierarchy,
        private SharingPolicy $policy,
        private SubscriptionSeal $seal,
        private SubscriptionMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The keyed hash an address is known by, for its subscription and the rate limiter.
     */
    public function emailKey(string $email): string
    {
        return $this->tokens->hash('email '.mb_strtolower($email));
    }

    /**
     * @param string $address the address of the link the reader opened, readable prefix included
     *
     * @throws InvalidEmailAddress when the address is not one
     */
    public function subscribe(ShareLink $link, #[SensitiveParameter] string $address, string $email, string $locale): void
    {
        $email = EmailAddress::parse($email)->toString();
        $key = $this->emailKey($email);
        $existing = $this->subscriptions->findByEmail($link->id, $key);

        if ($existing instanceof Subscription && SubscriptionStatus::Confirmed === $existing->status) {
            return;
        }

        $now = $this->clock->now();
        $token = TokenHasher::generate();
        $sealed = $this->seal->seal($token, $address);
        $subscription = $existing instanceof Subscription
            ? $existing->requestedAgain($this->tokens->hash($token), $sealed, $locale, $now)
            : new Subscription(sodium_bin2hex(random_bytes(16)), $link->id, $email, $key, $this->tokens->hash($token), $sealed, $locale, SubscriptionStatus::Pending, $now);

        $this->subscriptions->save($subscription);
        $this->mailer->confirmation($subscription, $link, $token);
    }

    /**
     * The subscription whose emails carry this token, while its link still exists.
     */
    public function find(#[SensitiveParameter] string $token): ?Subscription
    {
        if (!TokenHasher::isWellFormed($token)) {
            return null;
        }

        return $this->subscriptions->findByTokenHash($this->tokens->hash($token));
    }

    /**
     * @return bool false when the link of the confirmation expired or the subscription is not waiting for it
     */
    public function confirm(Subscription $subscription): bool
    {
        $now = $this->clock->now();
        if (!$subscription->awaitsConfirmation($now)) {
            return false;
        }

        $this->subscriptions->save($subscription->confirmed($now));

        return true;
    }

    public function stop(Subscription $subscription): void
    {
        $this->subscriptions->save($subscription->stopped());
    }

    /**
     * Tells the readers of every link that shares the resource of a change to it.
     *
     * @param string $summary what changed, in the words of the application, as plain text
     *
     * @return int the number of emails sent
     */
    public function changed(SharedResource $resource, string $summary): int
    {
        $ancestors = $this->hierarchy->ancestorsOf($resource);
        if (!$this->sharingAllowed([$resource, ...$ancestors])) {
            return 0;
        }

        $now = $this->clock->now();
        $sent = 0;
        $links = $this->links->forResource($resource);
        foreach ($ancestors as $ancestor) {
            $links = [...$links, ...array_filter($this->links->forResource($ancestor), static fn (ShareLink $link): bool => $link->includesDescendants)];
        }

        foreach ($links as $link) {
            if (ShareLinkStatus::Active !== $link->status($now)) {
                continue;
            }

            foreach ($this->subscriptions->confirmedFor($link->id) as $subscription) {
                $opened = $this->seal->open($subscription->sealed);
                if (null === $opened) {
                    continue;
                }

                $this->mailer->change($subscription, $link, $opened[0], $opened[1], $summary);
                ++$sent;
            }
        }

        return $sent;
    }

    /**
     * @param list<SharedResource> $resources
     */
    private function sharingAllowed(array $resources): bool
    {
        return array_all($resources, fn (SharedResource $resource): bool => $this->policy->allowsSharing($resource));
    }
}
