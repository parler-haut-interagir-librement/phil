<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use DateTimeImmutable;
use Phil\EmailAddress\EmailAddress;
use Phil\EmailAddress\EmailValidator;
use Phil\NewsletterBundle\Application\Contract\ConfirmationThrottle;
use Phil\NewsletterBundle\Application\Event\AudienceChanged;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SiteWithoutBaseUrl;
use Phil\NewsletterBundle\Application\Exception\SubscriptionRefused;
use Phil\NewsletterBundle\Application\Message\SendConfirmation;
use Phil\NewsletterBundle\Domain\Contract\ConsentRepository;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\EngagementRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Contract\SuppressionRepository;
use Phil\NewsletterBundle\Domain\Enum\AudienceEventType;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\Enum\UnsubscribeReason;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Subscribing, confirming, leaving, pausing and forgetting: every change of a subscriber, each saved, then announced
 * with an `AudienceChanged` event.
 *
 * An address is validated by `phil/email-address` before anything is kept. An address that bounced or complained is
 * never subscribed again and is sent nothing. A list with a double opt-in keeps the subscription pending until the
 * link of the confirmation is followed; the confirmation goes out through Messenger.
 *
 * An external id names who may read and erase what is kept of an address: an address typed by a member proves nothing of
 * it, so the subscriber takes the id once the application verified the address, or the person confirmed it.
 *
 * What the person does themselves, whatever the page, is kept as their last action, by which `Inactivity` knows who has
 * been silent for long.
 *
 * What the person agreed to is kept as proof before the subscription changes, so that no list ever receives an address
 * whose consent was not recorded.
 */
final readonly class Subscriptions
{
    public function __construct(
        private MailingListRepository $lists,
        private SubscriberRepository $subscribers,
        private SuppressionRepository $suppressions,
        private DeliveryRepository $deliveries,
        private EngagementRepository $engagement,
        private ConsentRepository $consents,
        private EmailValidator $validator,
        private MessageBusInterface $bus,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private ?ConfirmationThrottle $confirmations = null,
        private ?NewsletterUrls $urls = null,
    ) {
    }

    /**
     * @param ConsentEvidence $consent         where the person asked for the list, with the text they agreed to or the reason
     *                                         their consent is implied
     * @param string|null     $externalId      the application's id of the person, for their personal data
     * @param bool            $addressVerified whether the application knows the address to be that person's; otherwise the
     *                                         id awaits the confirmation of a double opt-in, and a single opt-in ignores it
     *
     * @throws InvalidNewsletterValue when the evidence holds neither a text nor a reason, or the external id is refused
     * @throws SubscriptionRefused    when the address is refused
     * @throws SiteWithoutBaseUrl     when the site of the list has no base address
     */
    public function subscribe(MailingList $list, string $email, ConsentEvidence $consent, ?string $externalId = null, bool $addressVerified = false): SubscribeOutcome
    {
        $this->requireProof($consent);
        Subscriber::checkedExternalId($externalId);
        $this->urls?->baseUrl($list->site);
        $address = $this->validated($email);
        $now = $this->clock->now();
        $key = Subscriber::keyOf($address);

        $subscriber = $this->subscribers->byEmail($list->site, $key);

        if ($addressVerified && null !== $externalId && $subscriber instanceof Subscriber && null === $subscriber->externalId) {
            // Whatever comes of the subscription, what is kept of the address is that person's to read and erase.
            $this->subscribers->linkExternalId($subscriber->id, $externalId);
            $subscriber = $this->subscribers->get($subscriber->id);
        }

        if ($this->suppressions->isSuppressed($list->site, $key) || true === $subscriber?->isSuppressed()) {
            return SubscribeOutcome::Suppressed;
        }

        $created = !$subscriber instanceof Subscriber;
        $subscriber ??= new Subscriber(Uuid::v7()->toRfc4122(), $list->site, $address, $addressVerified ? $externalId : null, SubscriberStatus::Pending, $now);

        $membership = $this->subscribers->membership($subscriber->id, $list->id);

        if ($membership instanceof Membership && $membership->isActive() && SubscriberStatus::Unsubscribed !== $subscriber->status) {
            return SubscribeOutcome::AlreadySubscribed;
        }

        // Whoever types an address on the form may not be its owner: an active subscriber confirms each list too, and
        // meanwhile keeps their other lists, or their pause.
        if ($list->doubleOptIn) {
            if (SubscriberStatus::Paused !== $subscriber->status) {
                $subscriber->awaitConfirmation();
            }

            $this->prove($subscriber, $list->id, ConsentAct::Requested, $consent, $now);
            $this->subscribers->save($subscriber);
            $this->subscribers->saveMembership(new Membership($subscriber->id, $list->id, MembershipStatus::Pending, $now, pendingExternalId: $this->awaiting($externalId, $subscriber, $membership)));

            if ($this->confirmations instanceof ConfirmationThrottle && !$this->confirmations->allowsConfirmation($subscriber->id, $list->id)) {
                return SubscribeOutcome::ConfirmationDelayed;
            }

            $this->bus->dispatch(new SendConfirmation($subscriber->id, $list->id));
            $this->announce(AudienceEventType::Subscribed, $subscriber, $list->id, $now);

            return SubscribeOutcome::ConfirmationSent;
        }

        if (SubscriberStatus::Paused !== $subscriber->status) {
            $subscriber->activate($now);
        }

        $membership ??= new Membership($subscriber->id, $list->id, MembershipStatus::Pending, $now);
        $membership->activate($now);
        $this->prove($subscriber, $list->id, ConsentAct::Given, $consent, $now);
        $this->subscribers->save($subscriber);
        $this->subscribers->saveMembership($membership);
        $this->subscribers->recordAction($subscriber->id, $now);

        if ($created) {
            $this->announce(AudienceEventType::Subscribed, $subscriber, $list->id, $now);
        }

        $this->announce(AudienceEventType::Confirmed, $subscriber, $list->id, $now);

        return SubscribeOutcome::Subscribed;
    }

    /**
     * The confirmation of a double opt-in, from its signed link.
     *
     * @return bool `false` when it was confirmed already, or the subscriber left meanwhile
     */
    public function confirm(string $subscriberId, string $listId, ConsentEvidence $consent = new ConsentEvidence(ConsentSource::Confirmation)): bool
    {
        $subscriber = $this->subscriber($subscriberId);
        $membership = $this->subscribers->membership($subscriberId, $listId);

        if (!$membership instanceof Membership || MembershipStatus::Pending !== $membership->status || $subscriber->isSuppressed()) {
            return false;
        }

        $now = $this->clock->now();

        if (SubscriberStatus::Paused !== $subscriber->status) {
            $subscriber->activate($now);
        }

        if (null === $subscriber->externalId) {
            $subscriber->linkExternalId($membership->pendingExternalId);
        }

        $membership->activate($now);
        $this->prove($subscriber, $listId, ConsentAct::Given, $consent, $now);
        $this->subscribers->save($subscriber);
        $this->subscribers->saveMembership($membership);
        $this->subscribers->recordAction($subscriberId, $now);
        $this->announce(AudienceEventType::Confirmed, $subscriber, $listId, $now);

        return true;
    }

    /**
     * Adds a subscriber who is already confirmed to another list, from the preference center or an automation.
     *
     * @param ConsentEvidence $consent as for `subscribe()`; an automation, which shows no text, gives its provenance only
     *
     * @return bool `false` when they were on it already, or may not receive
     *
     * @throws InvalidNewsletterValue when the evidence holds neither a text nor a reason, outside an automation
     */
    public function join(string $subscriberId, MailingList $list, ConsentEvidence $consent): bool
    {
        if (ConsentSource::Automation !== $consent->source) {
            $this->requireProof($consent);
        }

        $subscriber = $this->subscriber($subscriberId);

        if (!\in_array($subscriber->status, [SubscriberStatus::Active, SubscriberStatus::Paused], true) || !$subscriber->site->equals($list->site)) {
            return false;
        }

        $now = $this->clock->now();
        $membership = $this->subscribers->membership($subscriberId, $list->id) ?? new Membership($subscriberId, $list->id, MembershipStatus::Pending, $now);

        if ($membership->isActive()) {
            return false;
        }

        $membership->activate($now);
        $this->prove($subscriber, $list->id, ConsentAct::Given, $consent, $now);
        $this->subscribers->saveMembership($membership);

        if (ConsentSource::Automation !== $consent->source) {
            $this->subscribers->recordAction($subscriberId, $now);
        }

        $this->announce(AudienceEventType::Confirmed, $subscriber, $list->id, $now);

        return true;
    }

    /**
     * Adds a subscriber back to a list an automation removed them from, unless they asked to leave it since.
     *
     * @return bool `false` when an automation is not what removed them last, or as for `join()`
     */
    public function undoLeave(string $subscriberId, MailingList $list): bool
    {
        return $this->removedByAutomation($this->subscriber($subscriberId), $list->id)
            && $this->join($subscriberId, $list, new ConsentEvidence(ConsentSource::Automation));
    }

    /**
     * Leaves one list, or every list with `null`. A subscriber left with no list is unsubscribed. The reason, when one
     * is given, is counted for the site without anything that names who gave it.
     *
     * @return bool `false` when there was nothing to leave
     */
    public function leave(string $subscriberId, ?string $listId = null, ?UnsubscribeReason $reason = null, ConsentSource $source = ConsentSource::Unsubscribe): bool
    {
        $subscriber = $this->subscriber($subscriberId);
        $now = $this->clock->now();
        $left = false;

        foreach ($this->subscribers->memberships($subscriberId) as $membership) {
            if (null !== $listId && $membership->listId !== $listId) {
                continue;
            }

            if (MembershipStatus::Unsubscribed !== $membership->status) {
                $membership->leave($now);
                $this->subscribers->saveMembership($membership);
                $left = true;
            } elseif (ConsentSource::Automation === $source || !$this->removedByAutomation($subscriber, $membership->listId)) {
                continue;
            }

            // Kept too for a list an automation removed them from: `undoLeave()` no longer adds them back.
            $this->prove($subscriber, $membership->listId, ConsentAct::Withdrawn, new ConsentEvidence($source), $now);
        }

        // A list that anyone may have asked for with the address does not keep subscribed someone who left the others.
        $confirmed = \in_array($subscriber->status, [SubscriberStatus::Active, SubscriberStatus::Paused], true);
        $remaining = array_filter(
            $this->subscribers->memberships($subscriberId),
            static fn (Membership $membership): bool => $membership->isActive() || (!$confirmed && MembershipStatus::Pending === $membership->status),
        );

        if ([] === $remaining && SubscriberStatus::Unsubscribed !== $subscriber->status && !$subscriber->isSuppressed()) {
            $subscriber->unsubscribe();
            $this->subscribers->save($subscriber);
            $left = true;
        }

        if (!$left) {
            return false;
        }

        if (!\in_array($source, [ConsentSource::Automation, ConsentSource::Inactivity], true)) {
            $this->subscribers->recordAction($subscriberId, $now);
        }

        if ($reason instanceof UnsubscribeReason) {
            $this->engagement->countUnsubscribeReason($subscriber->site, $listId, $reason, $now);
        }

        $this->announce(AudienceEventType::Unsubscribed, $subscriber, $listId, $now);

        return true;
    }

    public function pause(string $subscriberId, DateTimeImmutable $until): void
    {
        $subscriber = $this->subscriber($subscriberId);
        $now = $this->clock->now();
        $subscriber->pause($until, $now);
        $this->subscribers->save($subscriber);
        $this->subscribers->recordAction($subscriberId, $now);
        $this->announce(AudienceEventType::Paused, $subscriber, null, $now);
    }

    public function resume(string $subscriberId): void
    {
        $subscriber = $this->subscriber($subscriberId);

        if (SubscriberStatus::Paused !== $subscriber->status) {
            return;
        }

        $now = $this->clock->now();
        $subscriber->resume();
        $this->subscribers->save($subscriber);
        $this->subscribers->recordAction($subscriberId, $now);
        $this->announce(AudienceEventType::Resumed, $subscriber, null, $now);
    }

    /**
     * Keeps that the person did something the bundle does not see: they answered a message, or used the application. It
     * also answers the message that asks an inactive subscriber to stay.
     */
    public function recordAction(string $subscriberId): void
    {
        $this->subscribers->recordAction($subscriberId, $this->clock->now());
    }

    /**
     * An inactive subscriber says they want to stay on the lists they have: an express consent, kept as proof for each.
     *
     * @return bool `false` when they have no list left, or may not receive
     *
     * @throws InvalidNewsletterValue when the evidence holds neither a text nor a reason
     */
    public function stay(string $subscriberId, ConsentEvidence $consent): bool
    {
        $this->requireProof($consent);
        $subscriber = $this->subscriber($subscriberId);
        $lists = $subscriber->isSuppressed() ? [] : $this->activeLists($subscriberId);

        if ([] === $lists) {
            return false;
        }

        $now = $this->clock->now();
        $this->subscribers->recordAction($subscriberId, $now);

        foreach ($lists as $list) {
            $this->prove($subscriber, $list->id, ConsentAct::Given, $consent, $now);
        }

        return true;
    }

    /**
     * @return list<MailingList> the lists the subscriber is active on
     */
    public function activeLists(string $subscriberId): array
    {
        $lists = [];

        foreach ($this->subscribers->memberships($subscriberId) as $membership) {
            $list = $membership->isActive() ? $this->lists->get($membership->listId) : null;

            if ($list instanceof MailingList) {
                $lists[] = $list;
            }
        }

        return $lists;
    }

    /**
     * Forgets a subscriber: their record, memberships, deliveries and clicks counted per recipient. An address that
     * bounced or complained stays suppressed, as a keyed hash, and so does the proof of the consents, withdrawn here,
     * until `Consents::purge()` deletes it.
     */
    public function forget(Subscriber $subscriber): void
    {
        $now = $this->clock->now();

        foreach ($this->subscribers->memberships($subscriber->id) as $membership) {
            if (MembershipStatus::Unsubscribed !== $membership->status) {
                $this->prove($subscriber, $membership->listId, ConsentAct::Withdrawn, new ConsentEvidence(ConsentSource::Erasure), $now);
            }
        }

        if ($subscriber->isSuppressed()) {
            $this->suppressions->suppress($subscriber->site, $subscriber->emailKey(), SubscriberStatus::Complained === $subscriber->status ? SuppressionReason::Complained : SuppressionReason::Bounced);
        }

        $this->engagement->forgetRecipientClicks($subscriber->id);
        $this->deliveries->removeOfSubscriber($subscriber->id);
        $this->subscribers->remove($subscriber->id);
        $this->announce(AudienceEventType::Erased, $subscriber, null, $now);
    }

    /**
     * Deletes the subscriptions that waited for their confirmation since before a moment, or were refused then, and
     * forgets the address of whoever confirmed nothing else: someone else may have typed it. The proof keeps the request,
     * and its end, which lets `Consents::purge()` delete both in time.
     *
     * @return int how many subscriptions were deleted
     */
    public function expireUnconfirmed(DateTimeImmutable $before, int $limit): int
    {
        $expired = 0;

        foreach ($this->subscribers->unconfirmed($before, $limit) as $membership) {
            if (!$this->subscribers->removeUnconfirmed($membership, $before)) {
                continue;
            }

            ++$expired;
            $subscriber = $this->subscribers->get($membership->subscriberId);

            if (!$subscriber instanceof Subscriber) {
                continue;
            }

            $this->prove($subscriber, $membership->listId, ConsentAct::Withdrawn, new ConsentEvidence(ConsentSource::Expiry), $this->clock->now());

            // Active or paused: they confirmed another list, or this one just now.
            if (\in_array($subscriber->status, [SubscriberStatus::Active, SubscriberStatus::Paused], true)) {
                continue;
            }

            $others = $this->subscribers->memberships($subscriber->id);

            if ([] === $others) {
                $this->forget($subscriber);
            } elseif (SubscriberStatus::Pending === $subscriber->status && !array_any($others, static fn (Membership $other): bool => $other->isActive() || MembershipStatus::Pending === $other->status)) {
                $subscriber->unsubscribe();
                $this->subscribers->save($subscriber);
            }
        }

        return $expired;
    }

    /**
     * Deletes the subscriptions left before a moment, and forgets whoever has no other. The proof keeps the consent and
     * its withdrawal, and an address that bounced or complained stays suppressed.
     *
     * @return int how many subscriptions were deleted
     */
    public function deleteEnded(DateTimeImmutable $before, int $limit): int
    {
        $deleted = 0;

        foreach ($this->subscribers->ended($before, $limit) as $membership) {
            if (!$this->subscribers->removeEnded($membership, $before)) {
                continue;
            }

            ++$deleted;
            $subscriber = $this->subscribers->get($membership->subscriberId);

            // Active or paused without a list: they are subscribing again just now.
            if ($subscriber instanceof Subscriber && !\in_array($subscriber->status, [SubscriberStatus::Active, SubscriberStatus::Paused], true) && [] === $this->subscribers->memberships($subscriber->id)) {
                $this->forget($subscriber);
            }
        }

        return $deleted;
    }

    public function list(string $listId): MailingList
    {
        return $this->lists->get($listId) ?? throw NotFound::of('list', $listId);
    }

    public function subscriber(string $subscriberId): Subscriber
    {
        return $this->subscribers->get($subscriberId) ?? throw NotFound::of('subscriber', $subscriberId);
    }

    /**
     * Announces a change once it is saved.
     */
    public function announce(AudienceEventType $type, Subscriber $subscriber, ?string $listId, DateTimeImmutable $now): void
    {
        $this->events->dispatch(new AudienceChanged($type, $subscriber->id, $subscriber->site->key, $listId, $subscriber->externalId, $now));
    }

    /**
     * The external id a subscription keeps until its confirmation. Every confirmation of one list opens the same link:
     * after a request that gave another id, or none, whoever follows it may answer that one, and no id is kept.
     */
    private function awaiting(?string $externalId, Subscriber $subscriber, ?Membership $membership): ?string
    {
        $asked = $membership instanceof Membership && MembershipStatus::Pending === $membership->status;

        return null !== $subscriber->externalId || ($asked && $externalId !== $membership->pendingExternalId) ? null : $externalId;
    }

    private function removedByAutomation(Subscriber $subscriber, string $listId): bool
    {
        $last = array_last(array_filter($this->consents->history($subscriber->site, $subscriber->emailKey()), static fn (ConsentRecord $record): bool => $record->listId === $listId));

        return ConsentAct::Withdrawn === $last?->act && ConsentSource::Automation === $last->evidence->source;
    }

    private function requireProof(ConsentEvidence $consent): void
    {
        if (!$consent->provesConsent()) {
            throw InvalidNewsletterValue::because('A subscription needs the proof of the consent: the text the person agreed to, or the reason their consent is implied.');
        }
    }

    private function prove(Subscriber $subscriber, string $listId, ConsentAct $act, ConsentEvidence $evidence, DateTimeImmutable $now): void
    {
        $this->consents->add($subscriber->site, $subscriber->emailKey(), new ConsentRecord($listId, $act, $evidence, $now, $this->lists->get($listId)?->name));
    }

    private function validated(string $email): string
    {
        $validation = $this->validator->validate($email);

        if (!$validation->isValid() || !$validation->address instanceof EmailAddress) {
            throw new SubscriptionRefused($validation->problems, $validation->suggestion?->toString());
        }

        return $validation->address->localPart.'@'.mb_strtolower($validation->address->domain);
    }
}
