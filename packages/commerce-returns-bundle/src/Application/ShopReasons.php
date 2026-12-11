<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Application;

use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ShopReason;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * The reasons of return the shop keeps, each under one of the module's reasons. A member of the staff picks one of them
 * for each line when the shop asks it; an integration, or a customer, may still give the module's reason alone.
 */
final readonly class ShopReasons
{
    /** @var array<string, ShopReason> by code */
    private array $reasons;

    /**
     * @param list<ShopReason> $reasons
     * @param bool             $requiredFromStaff whether a line asked for by the staff names one of them, when there are some
     */
    public function __construct(
        array $reasons = [],
        private bool $requiredFromStaff = true,
    ) {
        $byCode = [];

        foreach ($reasons as $reason) {
            if (isset($byCode[$reason->code])) {
                throw InvalidValue::because(\sprintf('The reason of the shop %s is listed twice.', $reason->code));
            }

            $byCode[$reason->code] = $reason;
        }

        $this->reasons = $byCode;
    }

    /**
     * @return list<ShopReason> in the order the shop lists them, for a list to pick from
     */
    public function all(): array
    {
        return array_values($this->reasons);
    }

    public function get(string $code): ShopReason
    {
        return $this->reasons[$code] ?? throw ReturnRefused::unknownShopReason($code);
    }

    /**
     * Each line with the module's reason it comes back for: the category of the shop's reason it names, or the reason
     * it gives. A line naming both gives the category of the one it names.
     *
     * @param list<array{line: string, quantity: int, reason?: ReturnReason, shop_reason?: string}> $lines
     * @param bool                                                                                  $byStaff whether a member of the staff asks for the return
     *
     * @return list<array{line: string, quantity: int, reason: ReturnReason, shop_reason: ?string}>
     */
    public function resolve(array $lines, bool $byStaff): array
    {
        $resolved = [];

        foreach ($lines as $line) {
            $shopReason = isset($line['shop_reason']) ? $this->get($line['shop_reason']) : null;

            if (!$shopReason instanceof ShopReason && $byStaff && $this->requiredFromStaff && [] !== $this->reasons) {
                throw ReturnRefused::shopReasonMissing($line['line']);
            }

            if ($shopReason instanceof ShopReason && isset($line['reason']) && $line['reason'] !== $shopReason->category) {
                throw ReturnRefused::shopReasonMismatch($line['line'], $shopReason->code, $line['reason']);
            }

            $reason = $shopReason instanceof ShopReason ? $shopReason->category : $line['reason'] ?? throw ReturnRefused::reasonMissing($line['line']);
            $resolved[] = ['line' => $line['line'], 'quantity' => $line['quantity'], 'reason' => $reason, 'shop_reason' => $shopReason?->code];
        }

        return $resolved;
    }
}
