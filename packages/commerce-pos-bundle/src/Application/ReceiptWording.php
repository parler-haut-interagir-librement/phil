<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

/**
 * The words of the thermal receipt, in the store's language, and how its amounts read.
 */
final readonly class ReceiptWording
{
    /**
     * @param array<string, string> $methods how each payment method reads, by method; a method not named reads as is
     */
    public function __construct(
        public string $order = 'Order',
        public string $subtotal = 'Subtotal',
        public string $total = 'Total',
        public string $included = 'Incl.',
        public string $rounding = 'Rounding',
        public string $tendered = 'Tendered',
        public string $change = 'Change',
        public string $youSave = 'You save',
        public string $decimalSeparator = '.',
        public array $methods = [],
    ) {
    }

    public function method(string $method): string
    {
        return $this->methods[$method] ?? $method;
    }
}
