<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Contract\AllowedQuantities;
use Phil\CommerceBundle\Application\Contract\SmallestQuantity;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceBundle\Domain\Exception\InvalidConfiguration;
use Phil\CommerceBundle\Domain\Exception\NotSoldThere;
use Phil\CommerceBundle\Domain\Exception\QuantityRefusal;
use Phil\CommerceBundle\Domain\Exception\UnknownSellable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\QuantityRange;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\Port\BuyerAdmission;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;
use Phil\CommerceQuickOrderBundle\Application\Port\QuickOrderThrottle;
use Phil\CommerceQuickOrderBundle\Domain\AppliedLine;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\LineOutcome;
use Phil\CommerceQuickOrderBundle\Domain\LineStatus;
use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedLine;
use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedText;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\Quantity;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderLine;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderPreview;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Domain\ThrottledAction;
use Phil\CommerceQuickOrderBundle\Domain\WantedLine;
use Symfony\Component\Clock\Clock;

/**
 * Fills a cart from many lines at once — a paste from a spreadsheet, a scan, a shopping list, a past order — with a
 * preview that writes nothing, then an apply that checks everything again.
 *
 * - **Nothing the buyer sends is trusted**: a code is looked up, a choice among ambiguous candidates must be one of
 *   them, and the price is the one `OrderModifier` asks the resolvers for.
 * - **A sale reserved to others is never told**: its line is the one an unknown code gets.
 * - **One bad line never sinks the others**: each comes back with its status, by the number the buyer sees.
 * - **"Set to" or "add"** (`PasteMode`): pasting the same list twice in "set to" leaves the cart as the first paste did.
 * - **Lines of the same sellable count together**, so the preview shows the quantity the cart will hold.
 * - **A paste and a scan are held to the buyer's rate** when a `QuickOrderThrottle` is given, before anything is
 *   looked up; a list and a past order are the buyer's own and bounded, and are not.
 *
 * Nothing is committed here: the application commits its unit of work.
 */
final readonly class QuickOrder
{
    public const int MAX_LINES = ShoppingList::MAX_LINES;

    public const int MAX_BYTES = 65_536;

    /**
     * @param iterable<SellableResolver>  $sellables  the core's resolvers, which say what a reference sells
     * @param int                         $maxLines   the most lines one paste holds, 1 to 500
     * @param int                         $maxBytes   the longest paste, 1 KiB to 1 MiB
     * @param QuickOrderThrottle|null     $throttle   what holds pastes and scans to the buyer's rate; none counts nothing
     * @param BuyerAdmission|null         $admission  who may order what is reserved; none reserves nothing
     * @param iterable<SmallestQuantity>  $quantities the core's smallest quantities, which the preview holds each line to
     * @param iterable<AllowedQuantities> $ranges     the core's allowed quantities, which the preview holds each line to
     */
    public function __construct(
        private CodeLookup $codes,
        private OrderModifier $modifier,
        private iterable $sellables,
        private SellableOffers $offers = new SellableOffers(),
        private int $maxLines = self::MAX_LINES,
        private int $maxBytes = self::MAX_BYTES,
        private ?QuickOrderThrottle $throttle = null,
        private ?BuyerAdmission $admission = null,
        private iterable $quantities = [],
        private iterable $ranges = [],
    ) {
        if ($maxLines < 1 || $maxLines > self::MAX_LINES) {
            throw QuickOrderRefused::because(\sprintf('A paste holds 1 to %d lines; %d is not.', self::MAX_LINES, $maxLines));
        }

        if ($maxBytes < 1_024 || $maxBytes > 1_048_576) {
            throw QuickOrderRefused::because(\sprintf('A paste holds 1 024 to 1 048 576 bytes; %d is not.', $maxBytes));
        }
    }

    public function preview(Order $cart, string $pasted, PasteMode $mode): QuickOrderPreview
    {
        $this->checkCart($cart);

        return $this->previewOf($cart, $this->lookUp($cart, $this->heldPaste($pasted)), $mode, Clock::get()->now());
    }

    /**
     * @param array<string, string> $choices by the key of its line in the preview, `QuickOrderLine::$key`, the value of the
     *                                       candidate chosen for an ambiguous code
     *
     * @return list<AppliedLine> one per line, in the order of the paste
     */
    public function apply(Order $cart, string $pasted, PasteMode $mode, DateTimeImmutable $at, array $choices = []): array
    {
        $this->checkCart($cart);

        return $this->applyPreview($cart, $this->previewOf($cart, $this->lookUp($cart, $this->heldPaste($pasted), $choices), $mode, $at), $at);
    }

    /**
     * Adds one unit of what answers to a scanned code: what a barcode reader at the till or in the stockroom types.
     */
    public function scan(Order $cart, string $code, DateTimeImmutable $at): AppliedLine
    {
        $this->checkCart($cart);
        $this->throttle?->hold(ThrottledAction::Scan);
        $code = trim($code);
        $line = 1 === preg_match('/^[\x21-\x7E]{1,'.PastedText::MAX_CODE_LENGTH.'}$/D', $code)
            ? PastedLine::read(1, $code, 1)
            : PastedLine::unreadable(1);

        return $this->applyPreview($cart, $this->previewOf($cart, $this->lookUp($cart, [WantedLine::pasted($line)]), PasteMode::Add, $at), $at)[0];
    }

    /**
     * What buying a past order again would do to the cart. A line with option values is left out, to be added again
     * from its page: its options may have changed since.
     *
     * @param string $customer the stable identifier of the customer asking, who must be the order's
     *
     * @throws QuickOrderRefused when the order is not a placed or cancelled order of the customer
     */
    public function previewReorder(Order $past, string $customer, Order $cart, PasteMode $mode): QuickOrderPreview
    {
        $this->checkCart($cart);

        return $this->previewOf($cart, $this->pastLines($past, $customer), $mode, Clock::get()->now());
    }

    /**
     * @return list<AppliedLine> one per line of the past order, in its order
     *
     * @throws QuickOrderRefused when the order is not a placed or cancelled order of the customer
     */
    public function reorder(Order $past, string $customer, Order $cart, PasteMode $mode, DateTimeImmutable $at): array
    {
        $this->checkCart($cart);

        return $this->applyPreview($cart, $this->previewOf($cart, $this->pastLines($past, $customer), $mode, $at), $at);
    }

    /**
     * What loading the list would do to the cart, line by line: the units the cart holds and those it would hold. The
     * cart's other lines are never touched.
     */
    public function previewList(ShoppingList $list, Order $cart, PasteMode $mode): QuickOrderPreview
    {
        $this->checkCart($cart);

        return $this->previewOf($cart, $this->listLines($list), $mode, Clock::get()->now());
    }

    /**
     * @return list<AppliedLine> one per line of the list, in its order
     */
    public function load(ShoppingList $list, Order $cart, PasteMode $mode, DateTimeImmutable $at): array
    {
        $this->checkCart($cart);

        return $this->applyPreview($cart, $this->previewOf($cart, $this->listLines($list), $mode, $at), $at);
    }

    /**
     * The lines of a paste, once the buyer's rate allows them.
     *
     * @return list<WantedLine>
     */
    private function heldPaste(string $text): array
    {
        $wanted = array_map(WantedLine::pasted(...), PastedText::parse($text, $this->maxLines, $this->maxBytes)->lines);
        // Each line is a lookup in the catalogue: a paste weighs its lines, so that one long paste costs what as many
        // short ones do. A paste with no line still counts once.
        $this->throttle?->hold(ThrottledAction::Paste, max(1, \count($wanted)));

        return WantedLine::keyed($wanted);
    }

    /**
     * @return list<WantedLine>
     */
    private function pastLines(Order $past, string $customer): array
    {
        if (!\in_array($past->state(), [OrderState::Placed, OrderState::Cancelled], true) || null === $past->customer() || $past->customer() !== $customer) {
            throw QuickOrderRefused::notReorderable($past->number);
        }

        $wanted = [];

        foreach ($past->lines() as $index => $line) {
            $wanted[] = null === $line->reference->configuration
                ? WantedLine::of($index + 1, $line->reference, $line->quantity)
                : WantedLine::refused($index + 1, $line->reference, $line->quantity, LineStatus::NeedsOptions);
        }

        return $wanted;
    }

    /**
     * @return list<WantedLine>
     */
    private function listLines(ShoppingList $list): array
    {
        $wanted = [];

        foreach ($list->lines() as $index => $line) {
            $wanted[] = WantedLine::of($index + 1, $line->reference, $line->quantity);
        }

        return $wanted;
    }

    /**
     * Looks up each pasted code; an ambiguous one takes the buyer's choice only when it is one of its candidates.
     *
     * @param list<WantedLine>      $wanted
     * @param array<string, string> $choices
     *
     * @return list<WantedLine>
     */
    private function lookUp(Order $cart, array $wanted, array $choices = []): array
    {
        $looked = [];

        foreach ($wanted as $line) {
            if (null !== $line->problem) {
                $looked[] = $line;

                continue;
            }

            $candidates = [];

            foreach ($this->codes->candidatesFor($line->code, $cart) as $candidate) {
                if ($this->admits($candidate, $cart)) {
                    $candidates[$candidate->unconfigured()->value()] = $candidate->unconfigured();
                }
            }

            $chosen = $candidates[$choices[$line->key] ?? ''] ?? null;
            $looked[] = $line->lookedUp(null === $chosen ? array_values($candidates) : [$chosen]);
        }

        return $looked;
    }

    /**
     * @param list<WantedLine> $wanted
     */
    private function previewOf(Order $cart, array $wanted, PasteMode $mode, DateTimeImmutable $at): QuickOrderPreview
    {
        $lines = [];
        $bySellable = [];
        $sellables = [];

        foreach ($wanted as $index => $line) {
            $candidates = $line->candidates ?? [];
            $status = $line->problem ?? match (\count($candidates)) {
                0 => LineStatus::Unknown,
                1 => null,
                default => LineStatus::Ambiguous,
            };

            if (null === $status) {
                $sellable = $this->admits($candidates[0], $cart) ? $this->sellable($candidates[0]) : null;
                $status = $this->statusOf($sellable, $cart);

                if (LineStatus::Resolved === $status && $sellable instanceof Sellable) {
                    $bySellable[$sellable->reference->value()][] = $index;
                    $sellables[$sellable->reference->value()] = $sellable;

                    continue;
                }
            }

            $lines[$index] = new QuickOrderLine($line->number, $line->code, $line->quantity, $status, $candidates, key: $line->key);
        }

        foreach ($bySellable as $value => $indexes) {
            $lines += $this->linesOf($sellables[$value], array_intersect_key($wanted, array_flip($indexes)), $cart, $mode, $at);
        }

        ksort($lines);

        return new QuickOrderPreview($mode, array_values($lines));
    }

    /**
     * The lines that ask for one sellable: together they make one line of the cart, which the limits hold as a whole.
     *
     * @param array<int, WantedLine> $wanted
     *
     * @return array<int, QuickOrderLine>
     */
    private function linesOf(Sellable $sellable, array $wanted, Order $cart, PasteMode $mode, DateTimeImmutable $at): array
    {
        $asked = array_sum(array_map(static fn (WantedLine $line): int => $line->quantity ?? 0, $wanted));
        $inCart = $cart->line($sellable->reference)->quantity ?? 0;
        $resulting = $mode->resulting($inCart, $asked);
        $ranges = $this->rangesOf($sellable->reference, $cart, $at);
        $fits = Quantity::isValid($resulting) && $resulting <= ($sellable->maxQuantity ?? $resulting) && array_all($ranges, static fn (QuantityRange $range): bool => $range->allows($resulting));
        $minimum = max(array_column($ranges, 'minimum'));
        $maximums = array_filter([$sellable->maxQuantity, ...array_column($ranges, 'maximum')], is_int(...));
        $step = max(array_column($ranges, 'step'));

        return array_map(static fn (WantedLine $line): QuickOrderLine => new QuickOrderLine(
            $line->number,
            $line->code,
            $line->quantity,
            $fits ? LineStatus::Resolved : LineStatus::QuantityRefused,
            [$sellable->reference],
            $sellable->description,
            $inCart,
            $fits ? $resulting : null,
            1 < $minimum ? $minimum : null,
            [] === $maximums ? null : min($maximums),
            1 < $step ? $step : null,
            $line->key,
        ), $wanted);
    }

    /**
     * @return list<AppliedLine>
     */
    private function applyPreview(Order $cart, QuickOrderPreview $preview, DateTimeImmutable $at): array
    {
        $applied = [];
        $changes = [];

        foreach ($preview->lines as $line) {
            $reference = $line->reference();

            if (!$reference instanceof SellableReference) {
                $applied[] = AppliedLine::refused($line);

                continue;
            }

            [$outcome, $status, $messages] = $changes[$reference->value()] ??= $this->change($cart, $reference, $line, $preview->mode, $at);
            $applied[] = new AppliedLine($line->number, $line->code, $outcome, $status, $reference, LineOutcome::Refused === $outcome ? null : $cart->line($reference)?->quantity, $line->quantity, $line->minimum, $line->maximum, $line->step, $messages);
        }

        return $applied;
    }

    /**
     * Brings the cart's line to what the preview computed, through the core, which prices it and refuses what it
     * no longer sells: a resolver may answer otherwise than it did for the preview.
     *
     * @return array{LineOutcome, LineStatus, list<string>}
     */
    private function change(Order $cart, SellableReference $reference, QuickOrderLine $line, PasteMode $mode, DateTimeImmutable $at): array
    {
        $resulting = $line->resulting ?? $line->inCart;

        if ($resulting === $line->inCart) {
            return [LineOutcome::Unchanged, LineStatus::Resolved, []];
        }

        $context = PricingContext::of(1, $at);

        try {
            if (0 === $line->inCart || PasteMode::Add === $mode) {
                $this->modifier->add($cart, $reference, $resulting - $line->inCart, $context);

                return [LineOutcome::Added, LineStatus::Resolved, []];
            }

            $this->modifier->changeQuantity($cart, $reference, $resulting, $context);

            return [LineOutcome::Changed, LineStatus::Resolved, []];
        } catch (InvalidConfiguration) {
            return [LineOutcome::Refused, LineStatus::NeedsOptions, []];
        } catch (UnknownSellable) {
            return [LineOutcome::Refused, LineStatus::Unknown, []];
        } catch (QuantityRefusal $quantityRefusal) {
            return [LineOutcome::Refused, LineStatus::QuantityRefused, $quantityRefusal->messages];
        } catch (NotSoldThere) {
            return [LineOutcome::Refused, LineStatus::Unavailable, []];
        }
    }

    private function sellable(SellableReference $reference): ?Sellable
    {
        foreach ($this->sellables as $resolver) {
            if ($resolver->supports($reference->type)) {
                return $resolver->resolve($reference->unconfigured());
            }
        }

        return null;
    }

    /**
     * What each rule allows a line to hold of the sellable, after what they all start from: one unit or more.
     *
     * @return non-empty-list<QuantityRange>
     */
    private function rangesOf(SellableReference $reference, Order $cart, DateTimeImmutable $at): array
    {
        $context = PricingContext::of(1, $at, $cart->customerGroup(), $cart->channel());
        $ranges = [QuantityRange::of()];

        foreach ($this->quantities as $quantity) {
            $smallest = $quantity->smallestOf($reference, $context);

            if (null !== $smallest) {
                $ranges[] = QuantityRange::of(max(1, $smallest));
            }
        }

        foreach ($this->ranges as $allowed) {
            $ranges[] = $allowed->allowedFor($reference, $context) ?? QuantityRange::of();
        }

        return $ranges;
    }

    private function admits(SellableReference $reference, Order $cart): bool
    {
        return $this->admission?->admits($reference, $cart) ?? true;
    }

    private function statusOf(?Sellable $sellable, Order $cart): LineStatus
    {
        if (!$sellable instanceof Sellable) {
            return LineStatus::Unknown;
        }

        return $this->offers->of($sellable->reference, $cart->channel())->orderable ? LineStatus::Resolved : LineStatus::Unavailable;
    }

    private function checkCart(Order $cart): void
    {
        if (OrderState::Cart !== $cart->state()) {
            throw QuickOrderRefused::notACart($cart->number);
        }
    }
}
