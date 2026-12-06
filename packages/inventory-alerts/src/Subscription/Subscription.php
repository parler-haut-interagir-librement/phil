<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Subscription;

use DateTimeImmutable;
use Phil\EmailAddress\EmailAddress;
use Phil\InventoryAlerts\Exception\InvalidInput;
use Phil\InventoryAlerts\Internal\Check;
use Symfony\Component\Uid\Uuid;

/**
 * A customer's explicit request to be told once about a SKU. The address serves this alert only; the subscription
 * ends when the alert is sent, or with the one-click unsubscription.
 */
final readonly class Subscription
{
    /**
     * An identifier: a lowercase UUID in RFC 9562 form, or the 32 lowercase hexadecimal characters of a subscription
     * made before 0.1.2.
     */
    public const string ID = '(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})';

    public function __construct(
        public string $id,
        public SubscriptionKind $kind,
        public string $sku,
        public EmailAddress $email,
        public DateTimeImmutable $subscribedAt,
        public ?Price $threshold = null,
        public ?DateTimeImmutable $notifiedAt = null,
    ) {
        if (1 !== preg_match('/^'.self::ID.'$/D', $id)) {
            throw InvalidInput::because('subscription identifier', 'must be a lowercase UUID, or 32 lowercase hexadecimal characters');
        }

        Check::code('SKU', $sku);

        if ((SubscriptionKind::PriceDrop === $kind) !== ($threshold instanceof Price)) {
            throw InvalidInput::because('price threshold', 'must be given for a price-drop alert, and only for one');
        }
    }

    /**
     * A new identifier: a UUID v7, 36 characters ordered by subscription time.
     */
    public static function newId(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public function isActive(): bool
    {
        return !$this->notifiedAt instanceof DateTimeImmutable;
    }

    public function notified(DateTimeImmutable $at): self
    {
        return new self($this->id, $this->kind, $this->sku, $this->email, $this->subscribedAt, $this->threshold, $at);
    }
}
