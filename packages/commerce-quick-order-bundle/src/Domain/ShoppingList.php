<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\Identifier;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;

/**
 * A named list of what to buy again, kept by its owner — a customer, or an account its buyers share — and loaded into
 * the cart when they choose. It is also how a past order is bought again: the order becomes a list, never a button
 * that orders blindly.
 *
 * A line keeps its reference even once the catalogue withdraws it: loading reports it as unknown, so the buyer sees
 * what to replace. Lines are sellables without option values; one that needs them is added from its page.
 */
final class ShoppingList
{
    public const int MAX_LINES = 500;

    /**
     * @param array<string, int> $lines units by reference value, in the order first added
     */
    private function __construct(
        public readonly string $id,
        public readonly string $owner,
        private string $name,
        private array $lines,
        public readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $changedAt,
        private int $version,
    ) {
    }

    /**
     * @param string $owner the stable identifier of a customer or an account, never an email address
     */
    public static function create(string $owner, string $name, DateTimeImmutable $at): self
    {
        return new self(sodium_bin2hex(random_bytes(16)), self::checkedOwner($owner), self::checkedName($name), [], $at, $at, 0);
    }

    /**
     * A list as it was stored: what a storage adapter rebuilds.
     *
     * @param array<string, int> $lines units by reference value
     */
    public static function stored(string $id, string $owner, string $name, array $lines, DateTimeImmutable $createdAt, DateTimeImmutable $changedAt, int $version): self
    {
        if (1 !== preg_match('/^[0-9a-f]{32}$/D', $id)) {
            throw QuickOrderRefused::because(\sprintf('"%s" is not the identifier of a shopping list.', $id));
        }

        $list = new self($id, self::checkedOwner($owner), self::checkedName($name), [], $createdAt, $changedAt, $version);

        foreach ($lines as $reference => $quantity) {
            $list->put(SellableReference::fromValue($reference), $quantity);
        }

        return $list;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function rename(string $name, DateTimeImmutable $at): void
    {
        $this->name = self::checkedName($name);
        $this->changedAt = $at;
    }

    /**
     * Sets the units of a line, adding it when the list does not hold it.
     */
    public function set(SellableReference $reference, int $quantity, DateTimeImmutable $at): void
    {
        $this->put($reference, $quantity);
        $this->changedAt = $at;
    }

    /**
     * Adds units to a line, or the line itself.
     */
    public function add(SellableReference $reference, int $quantity, DateTimeImmutable $at): void
    {
        if (!Quantity::isValid($quantity)) {
            throw $this->quantityRefused($reference);
        }

        $this->set($reference, $this->quantityOf($reference) + $quantity, $at);
    }

    public function remove(SellableReference $reference, DateTimeImmutable $at): void
    {
        unset($this->lines[$reference->value()]);
        $this->changedAt = $at;
    }

    public function has(SellableReference $reference): bool
    {
        return isset($this->lines[$reference->value()]);
    }

    public function quantityOf(SellableReference $reference): int
    {
        return $this->lines[$reference->value()] ?? 0;
    }

    public function isFull(): bool
    {
        return \count($this->lines) >= self::MAX_LINES;
    }

    /**
     * @return list<ShoppingListLine> in the order first added
     */
    public function lines(): array
    {
        $lines = [];

        foreach ($this->lines as $reference => $quantity) {
            $lines[] = new ShoppingListLine(SellableReference::fromValue($reference), $quantity);
        }

        return $lines;
    }

    /**
     * A new list of the owner's with the same lines, under its own name.
     */
    public function duplicate(string $name, DateTimeImmutable $at): self
    {
        return new self(sodium_bin2hex(random_bytes(16)), $this->owner, self::checkedName($name), $this->lines, $at, $at, 0);
    }

    public function changedAt(): DateTimeImmutable
    {
        return $this->changedAt;
    }

    /**
     * The version the list was read at: 0 until it is first stored. A store refuses to write over a newer one.
     */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * @internal what a store calls once it has written the list under this version
     */
    public function storedAs(int $version): void
    {
        $this->version = $version;
    }

    private function put(SellableReference $reference, int $quantity): void
    {
        if (null !== $reference->configuration) {
            throw QuickOrderRefused::because(\sprintf('A shopping list holds sellables without option values; %s carries some.', $reference->value()));
        }

        if (!Quantity::isValid($quantity)) {
            throw $this->quantityRefused($reference);
        }

        if (!$this->has($reference) && $this->isFull()) {
            throw QuickOrderRefused::because(\sprintf('A shopping list holds at most %d lines.', self::MAX_LINES));
        }

        $this->lines[$reference->value()] = $quantity;
    }

    private function quantityRefused(SellableReference $reference): QuickOrderRefused
    {
        return QuickOrderRefused::because(\sprintf('A shopping list holds 1 to %d units of %s.', Quantity::MAX, $reference->value()));
    }

    private static function checkedOwner(string $owner): string
    {
        return Identifier::check($owner, 'shopping list owner');
    }

    private static function checkedName(string $name): string
    {
        if ('' === trim($name) || mb_strlen($name) > 255 || 1 !== preg_match('/^\P{Cc}+$/Du', $name)) {
            throw QuickOrderRefused::because('A shopping list has a name: 1 to 255 characters on one line.');
        }

        return $name;
    }
}
