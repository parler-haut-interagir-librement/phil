<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinksBundle\Application\Port\SubscriptionStore;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;

/**
 * The subscriptions in the `phil_share_link_subscriptions` table, one per link and address.
 */
final readonly class DbalSubscriptionStore implements SubscriptionStore
{
    private const string DATE = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(Subscription $subscription): void
    {
        $this->connection->transactional(function (Connection $connection) use ($subscription): void {
            $connection->delete(ShareLinkTables::SUBSCRIPTIONS, ['id' => $subscription->id]);
            $connection->insert(ShareLinkTables::SUBSCRIPTIONS, [
                'id' => $subscription->id,
                'link_id' => $subscription->linkId,
                'email' => $subscription->email,
                'email_key' => $subscription->emailKey,
                'token_hash' => $subscription->tokenHash,
                'sealed' => $subscription->sealed,
                'locale' => $subscription->locale,
                'status' => $subscription->status->value,
                'requested_at' => $this->date($subscription->requestedAt),
                'confirmed_at' => $this->date($subscription->confirmedAt),
            ]);
        });
    }

    #[Override]
    public function findByTokenHash(string $tokenHash): ?Subscription
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ShareLinkTables::SUBSCRIPTIONS.' WHERE token_hash = ?', [$tokenHash]);

        return false === $row ? null : $this->subscription($row);
    }

    #[Override]
    public function findByEmail(string $linkId, string $emailKey): ?Subscription
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ShareLinkTables::SUBSCRIPTIONS.' WHERE link_id = ? AND email_key = ?', [$linkId, $emailKey]);

        return false === $row ? null : $this->subscription($row);
    }

    #[Override]
    public function confirmedFor(string $linkId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.ShareLinkTables::SUBSCRIPTIONS.' WHERE link_id = ? AND status = ? ORDER BY confirmed_at, id',
            [$linkId, SubscriptionStatus::Confirmed->value],
        );

        return array_map($this->subscription(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function subscription(array $row): Subscription
    {
        $confirmedAt = $this->optionalText($row, 'confirmed_at');

        return new Subscription(
            $this->text($row, 'id'),
            $this->text($row, 'link_id'),
            $this->text($row, 'email'),
            $this->text($row, 'email_key'),
            $this->text($row, 'token_hash'),
            $this->text($row, 'sealed'),
            $this->text($row, 'locale'),
            SubscriptionStatus::from($this->text($row, 'status')),
            $this->moment($this->text($row, 'requested_at')),
            null === $confirmedAt ? null : $this->moment($confirmedAt),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        return $this->optionalText($row, $column) ?? throw InvalidShareLink::because(\sprintf('the column %s of a subscription is not text', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function optionalText(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : null;
    }

    private function moment(string $value): DateTimeImmutable
    {
        $moment = DateTimeImmutable::createFromFormat(self::DATE, $value, new DateTimeZone('UTC'));

        return false === $moment ? throw InvalidShareLink::because(\sprintf('"%s" is not a date of a subscription', $value)) : $moment;
    }

    private function date(?DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new DateTimeZone('UTC'))->format(self::DATE);
    }
}
