<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Membership;

use Phil\MembershipBundle\Domain\Exception\MembershipRefused;

/**
 * The provenance of a membership: its kind, and the subscription, order or import record it comes from.
 */
final readonly class Source
{
    private function __construct(
        public SourceKind $kind,
        public ?string $reference,
    ) {
    }

    public static function of(SourceKind $kind, ?string $reference): self
    {
        $valid = null === $reference
            ? SourceKind::Manual === $kind
            : '' !== $reference && \strlen($reference) <= 255;

        if (!$valid) {
            throw MembershipRefused::invalidSource();
        }

        return new self($kind, $reference);
    }

    public static function subscription(string $id): self
    {
        return self::of(SourceKind::Subscription, $id);
    }

    public static function purchase(string $orderNumber): self
    {
        return self::of(SourceKind::Purchase, $orderNumber);
    }

    public static function manual(?string $note = null): self
    {
        return self::of(SourceKind::Manual, $note);
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->reference === $other->reference;
    }
}
