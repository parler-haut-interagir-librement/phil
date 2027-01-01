<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\NewsletterBundle\Application\Consents;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\EngagementRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The newsletter's part of an access or erasure request of `phil/privacy-bundle`, the data subject being the external
 * id the application gave its subscribers, on every site. The export lists each subscription — address, state,
 * lists —, the consents with the text agreed to, the messages sent and the clicks counted per recipient. The erasure
 * deletes all of them but the consents, which the sender must be able to prove (CASL, s. 13): they stay under a keyed
 * hash of the address, which names nobody, until `Consents::purge()`; so does the suppression of an address that
 * bounced or complained. Running it again finds nothing more and
 * reports the same.
 */
final readonly class NewsletterPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'newsletter';

    public function __construct(
        private SubscriberRepository $subscribers,
        private MailingListRepository $lists,
        private DeliveryRepository $deliveries,
        private EngagementRepository $engagement,
        private Subscriptions $subscriptions,
        private Consents $consents,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $subscriptions = array_map($this->exported(...), $this->subscribers->withExternalId($subject->value));

        return [] === $subscriptions ? [] : ['subscriptions' => $subscriptions];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->subscribers->withExternalId($subject->value) as $subscriber) {
            $this->subscriptions->forget($subscriber);
        }

        $this->subscribers->forgetPendingExternalId($subject->value);

        return ErasureReport::of(self::MODULE, [
            'subscribers' => ErasureEffect::Deleted,
            'memberships' => ErasureEffect::Deleted,
            'deliveries' => ErasureEffect::Deleted,
            'recipient clicks' => ErasureEffect::Deleted,
            'suppressions' => ErasureEffect::Pseudonymised,
            'consents' => ErasureEffect::Pseudonymised,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function exported(Subscriber $subscriber): array
    {
        return [
            'site' => $subscriber->site->key,
            'email' => $subscriber->email,
            'status' => $subscriber->status->value,
            'subscribed_at' => $subscriber->createdAt->format(DateTimeInterface::ATOM),
            'confirmed_at' => $subscriber->confirmedAt?->format(DateTimeInterface::ATOM),
            'paused_until' => $subscriber->pausedUntil?->format(DateTimeInterface::ATOM),
            'last_action_at' => $subscriber->actedAt?->format(DateTimeInterface::ATOM),
            'asked_to_stay_at' => $subscriber->stayAskedAt?->format(DateTimeInterface::ATOM),
            'lists' => array_map(fn (Membership $membership): array => ['list' => $this->listName($membership->listId), 'status' => $membership->status->value, 'since' => $membership->changedAt->format(DateTimeInterface::ATOM)], $this->subscribers->memberships($subscriber->id)),
            'consents' => array_map(fn (ConsentRecord $record): array => [
                'list' => $record->listName,
                'list_name_now' => $this->listName($record->listId),
                'act' => $record->act->value,
                'source' => $record->evidence->source->value,
                'text' => $record->evidence->wording,
                'form_version' => $record->evidence->formVersion,
                'implied' => $record->evidence->implied?->value,
                'at' => $record->at->format(DateTimeInterface::ATOM),
            ], $this->consents->history($subscriber->site, $subscriber->email)),
            'messages' => array_map(static fn (Delivery $delivery): array => [
                'campaign' => $delivery->campaignId,
                'template' => $delivery->template,
                'status' => $delivery->status->value,
                'sent_at' => $delivery->sentAt?->format(DateTimeInterface::ATOM),
            ], $this->deliveries->ofSubscriber($subscriber->id)),
            'clicks' => array_map(static fn (array $click): array => ['campaign' => $click['campaign'], 'link' => $click['link'], 'at' => $click['at']->format(DateTimeInterface::ATOM)], $this->engagement->recipientClicks($subscriber->id)),
        ];
    }

    private function listName(string $listId): string
    {
        return $this->lists->get($listId)->name ?? $listId;
    }
}
