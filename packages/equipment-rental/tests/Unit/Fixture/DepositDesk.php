<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\EquipmentRental\Contract\DepositHolder;
use Phil\EquipmentRental\Rental;
use Phil\Money\Money;
use RuntimeException;

/**
 * A payment provider that writes down what it is asked, fails on demand, and lets another request pass during a call.
 */
final class DepositDesk implements DepositHolder
{
    /** @var list<string> */
    public array $calls = [];

    public bool $fails = false;

    /** @var ?Closure(): mixed what another request does during the next call, once */
    public ?Closure $during = null;

    private int $authorizations = 0;

    #[Override]
    public function hold(Rental $rental, Money $amount): string
    {
        $this->called('hold '.$amount->minorUnits);

        return 'auth-'.++$this->authorizations;
    }

    #[Override]
    public function charge(Rental $rental, string $reference, Money $amount): void
    {
        $this->called('charge '.$reference.' '.$amount->minorUnits);
    }

    #[Override]
    public function release(Rental $rental, string $reference): void
    {
        $this->called('release '.$reference);
    }

    private function called(string $call): void
    {
        $this->calls[] = $call;
        $during = $this->during;
        $this->during = null;

        if ($during instanceof Closure) {
            $during();
        }

        if ($this->fails) {
            throw new RuntimeException('The provider does not answer.');
        }
    }
}
