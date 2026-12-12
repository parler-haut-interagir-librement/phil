<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\LineNote;
use Phil\CommercePosBundle\Domain\Repository\RegisterSaleRepository;

/**
 * The free notes the cashier writes on the lines of a cart, for the receipt. A note is written while the cart is
 * built, like the lines themselves; a line removed since keeps its note out of the receipt.
 */
final readonly class LineNotes
{
    public function __construct(
        private RegisterSaleRepository $sales,
    ) {
    }

    /**
     * Writes the note of a line, replacing any other; an empty or blank note removes it.
     */
    public function write(Order $order, SellableReference $line, string $note): void
    {
        if (OrderState::Cart !== $order->state()) {
            throw PosRefused::notACart($order->number);
        }

        if (!$order->line($line) instanceof OrderLine) {
            throw PosRefused::noSuchLine($order->number, $line->value());
        }

        $written = $this->sales->findLineNote($order->number, $line->value());

        if ('' === trim($note)) {
            if ($written instanceof LineNote) {
                $this->sales->removeLineNote($written);
            }

            return;
        }

        if ($written instanceof LineNote) {
            $written->rewrite($note);

            return;
        }

        $this->sales->addLineNote(LineNote::of($order->number, $line->value(), $note));
    }

    /**
     * @return array<string, string> the notes of the order's present lines, by the value of the line's reference
     */
    public function of(Order $order): array
    {
        $notes = [];

        foreach ($this->sales->lineNotesOf($order->number) as $note) {
            if ($order->line(SellableReference::fromValue($note->line)) instanceof OrderLine) {
                $notes[$note->line] = $note->note();
            }
        }

        return $notes;
    }
}
