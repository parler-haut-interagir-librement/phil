<?php

declare(strict_types=1);

/*
 * A paste as a buyer hands it, any bytes. It is read or refused whole with QuickOrderRefused, nothing else; each line
 * read keeps its number in the text, in order, and holds a valid code and quantity, or says why not. Applied twice in
 * "set to", it leaves the cart as the first apply did.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\LineOutcome;
use Phil\CommerceQuickOrderBundle\Domain\LineStatus;
use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedText;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\Quantity;
use Phil\Money\Currency;
use Phil\Money\Money;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

// Products whose SKU starts with A to M are sold; a code starting with Z answers two of them.
$resolver = new class implements SellableResolver {
    public function supports(string $type): bool
    {
        return 'product' === $type;
    }

    public function resolve(SellableReference $reference): ?Sellable
    {
        return 1 === preg_match('/^[A-M]/', $reference->id) ? Sellable::of($reference, $reference->id, Money::of(1_000, Currency::of('CAD')), 'goods') : null;
    }
};
$codes = new class implements CodeLookup {
    public function candidatesFor(string $code, Order $cart): array
    {
        return str_starts_with($code, 'Z')
            ? [SellableReference::of('product', 'A'.substr($code, 0, 127)), SellableReference::of('product', 'B'.substr($code, 0, 127))]
            : [SellableReference::of('product', $code)];
    }
};
$quickOrder = new QuickOrder($codes, new OrderModifier([$resolver], [], []), [$resolver]);
$at = new DateTimeImmutable('2026-12-08T12:00:00Z');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($quickOrder, $at): void {
    try {
        $lines = PastedText::parse($input, 500, 65_536)->lines;
    } catch (QuickOrderRefused) {
        return;
    }

    $rows = count(explode("\n", str_replace(["\r\n", "\r"], "\n", $input)));
    $previous = 0;

    foreach ($lines as $line) {
        if ($line->number <= $previous || $line->number > $rows) {
            throw new LogicException('A line read lost its number in the text.');
        }

        $previous = $line->number;
        $codeIsValid = null !== $line->code && 1 === preg_match('/^[\x21-\x7E]{1,128}$/D', $line->code);
        $valid = match ($line->problem) {
            null => $codeIsValid && null !== $line->quantity && Quantity::isValid($line->quantity),
            LineStatus::QuantityRefused => $codeIsValid && null === $line->quantity,
            LineStatus::Unreadable => null === $line->code && null === $line->quantity,
            default => false,
        };

        if (!$valid) {
            throw new LogicException('A line read holds an invalid code or quantity, or no reason.');
        }
    }

    $cart = Order::open('C-1', Currency::of('CAD'));
    $quickOrder->apply($cart, $input, PasteMode::SetTo, $at);
    $first = array_map(static fn (OrderLine $line): int => $line->quantity, $cart->lines());

    foreach ($quickOrder->apply($cart, $input, PasteMode::SetTo, $at) as $applied) {
        if (LineOutcome::Added === $applied->outcome || LineOutcome::Changed === $applied->outcome) {
            throw new LogicException('Pasting the same text twice in "set to" changed the cart.');
        }
    }

    if (array_map(static fn (OrderLine $line): int => $line->quantity, $cart->lines()) !== $first) {
        throw new LogicException('Pasting the same text twice in "set to" changed the cart.');
    }
});
