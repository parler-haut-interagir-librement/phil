<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\Port\BuyerAdmission;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Domain\CopiedLine;
use Phil\CommerceQuickOrderBundle\Domain\CopyOutcome;
use Phil\CommerceQuickOrderBundle\Domain\CreatedList;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\Quantity;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderPreview;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;

/**
 * Named shopping lists, each kept by an owner — a customer, or an account its buyers share: made empty, from the cart,
 * from a past order or from a pasted preview, renamed, duplicated, copied from one to another, and loaded into the
 * cart through `QuickOrder`.
 *
 * Every list is reached by its identifier **and** its owner: another owner's list answers as a missing one, and a
 * list is never picked by its name, which two lists may share.
 *
 * Nothing is committed here beyond the repository's own writes.
 */
final readonly class ShoppingLists
{
    public const int MAX_LISTS = 100;

    /**
     * @param iterable<SellableResolver> $sellables the core's resolvers, which say whether the catalogue still sells a line
     * @param int                        $maxLists  the most lists one owner keeps, 1 to 1 000
     * @param BuyerAdmission|null        $admission who may know of what is reserved; none reserves nothing
     */
    public function __construct(
        private ShoppingListRepository $lists,
        private iterable $sellables = [],
        private int $maxLists = self::MAX_LISTS,
        private ?BuyerAdmission $admission = null,
    ) {
        if ($maxLists < 1 || $maxLists > 1_000) {
            throw QuickOrderRefused::because(\sprintf('An owner keeps 1 to 1 000 shopping lists; %d is not.', $maxLists));
        }
    }

    public function create(string $owner, string $name, DateTimeImmutable $at): ShoppingList
    {
        $list = ShoppingList::create($owner, $name, $at);
        $this->checkRoomFor($owner);
        $this->lists->save($list);

        return $list;
    }

    /**
     * A list of the cart's lines; those with option values, and those past the list's 500, are left out.
     */
    public function fromCart(Order $cart, string $owner, string $name, DateTimeImmutable $at): CreatedList
    {
        return $this->fromOrderLines($cart, $owner, $name, $at);
    }

    /**
     * A list of a past order's lines, to buy it again; those with option values are left out.
     *
     * @param string $customer the stable identifier of the customer asking, who must be the order's
     *
     * @throws QuickOrderRefused when the order is not a placed or cancelled order of the customer
     */
    public function fromOrder(Order $past, string $customer, string $owner, string $name, DateTimeImmutable $at): CreatedList
    {
        if (!\in_array($past->state(), [OrderState::Placed, OrderState::Cancelled], true) || null === $past->customer() || $past->customer() !== $customer) {
            throw QuickOrderRefused::notReorderable($past->number);
        }

        return $this->fromOrderLines($past, $owner, $name, $at);
    }

    /**
     * A list of the lines a paste resolved; the others are left out, by their code.
     */
    public function fromPreview(QuickOrderPreview $preview, string $owner, string $name, DateTimeImmutable $at): CreatedList
    {
        $list = ShoppingList::create($owner, $name, $at);
        $skipped = [];

        foreach ($preview->lines as $line) {
            $reference = $line->reference();

            if ($reference instanceof SellableReference && null !== $line->quantity) {
                $list->add($reference, $line->quantity, $at);
            } else {
                $skipped[] = $line->code;
            }
        }

        $this->checkRoomFor($owner);
        $this->lists->save($list);

        return new CreatedList($list, $skipped);
    }

    /**
     * @throws QuickOrderRefused when the owner keeps no list by that identifier
     */
    public function find(string $id, string $owner): ShoppingList
    {
        $list = $this->lists->find($id);

        if (!$list instanceof ShoppingList || $list->owner !== $owner) {
            throw QuickOrderRefused::noSuchList($id);
        }

        return $list;
    }

    /**
     * @return list<ShoppingList> oldest first
     */
    public function listsOf(string $owner): array
    {
        return $this->lists->listsOf($owner, $this->maxLists);
    }

    public function rename(string $id, string $owner, string $name, DateTimeImmutable $at): ShoppingList
    {
        $list = $this->find($id, $owner);
        $list->rename($name, $at);

        $this->lists->save($list);

        return $list;
    }

    public function set(string $id, string $owner, SellableReference $reference, int $quantity, DateTimeImmutable $at): ShoppingList
    {
        $list = $this->find($id, $owner);
        $list->set($reference, $quantity, $at);

        $this->lists->save($list);

        return $list;
    }

    public function removeLine(string $id, string $owner, SellableReference $reference, DateTimeImmutable $at): ShoppingList
    {
        $list = $this->find($id, $owner);
        $list->remove($reference, $at);

        $this->lists->save($list);

        return $list;
    }

    public function duplicate(string $id, string $owner, string $name, DateTimeImmutable $at): ShoppingList
    {
        $copy = $this->find($id, $owner)->duplicate($name, $at);
        $this->checkRoomFor($owner);
        $this->lists->save($copy);

        return $copy;
    }

    public function remove(string $id, string $owner): void
    {
        $this->lists->remove($this->find($id, $owner));
    }

    /**
     * Copies lines of one of the owner's lists to another, each with what became of it; the source is left as it
     * was, so that the buyer can replace what the catalogue withdrew. A sellable reserved to others answers as one the
     * catalogue no longer sells.
     *
     * @param list<SellableReference> $references the source's lines to copy, in the order to report them
     * @param Order                   $cart       the cart of the buyer asking, which says what is reserved to others
     *
     * @return list<CopiedLine>
     */
    public function copy(string $sourceId, string $targetId, string $owner, array $references, Order $cart, DateTimeImmutable $at): array
    {
        $source = $this->find($sourceId, $owner);
        $target = $this->find($targetId, $owner);
        $copied = [];

        foreach ($references as $reference) {
            $outcome = match (true) {
                !$source->has($reference) || !$this->admits($reference, $cart) || !$this->isSold($reference) => CopyOutcome::NotFound,
                $target->has($reference) => CopyOutcome::AlreadyPresent,
                $target->isFull() => CopyOutcome::ListFull,
                default => CopyOutcome::Added,
            };

            if (CopyOutcome::Added === $outcome) {
                $target->set($reference, $source->quantityOf($reference), $at);
            }

            $copied[] = new CopiedLine($reference, $outcome);
        }

        $this->lists->save($target);

        return $copied;
    }

    private function fromOrderLines(Order $order, string $owner, string $name, DateTimeImmutable $at): CreatedList
    {
        $list = ShoppingList::create($owner, $name, $at);
        $skipped = [];

        foreach ($order->lines() as $line) {
            if (null === $line->reference->configuration && !$list->isFull()) {
                $list->set($line->reference, min($line->quantity, Quantity::MAX), $at);
            } else {
                $skipped[] = $line->reference->value();
            }
        }

        $this->checkRoomFor($owner);
        $this->lists->save($list);

        return new CreatedList($list, $skipped);
    }

    private function admits(SellableReference $reference, Order $cart): bool
    {
        return $this->admission?->admits($reference, $cart) ?? true;
    }

    private function isSold(SellableReference $reference): bool
    {
        foreach ($this->sellables as $resolver) {
            if ($resolver->supports($reference->type)) {
                return null !== $resolver->resolve($reference->unconfigured());
            }
        }

        return false;
    }

    private function checkRoomFor(string $owner): void
    {
        if ($this->lists->countOf($owner) >= $this->maxLists) {
            throw QuickOrderRefused::because(\sprintf('An owner keeps at most %d shopping lists.', $this->maxLists));
        }
    }
}
