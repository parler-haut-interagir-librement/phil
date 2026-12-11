<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Fixture;

use DateTimeImmutable;
use Override;
use Phil\Money\Money;
use Phil\TradeInBundle\Application\Port\CreditPayout;
use RuntimeException;

final class RecordingPayout implements CreditPayout
{
    /** @var list<array{string, Money, DateTimeImmutable, string, string}> */
    public array $grants = [];

    public bool $fail = false;

    #[Override]
    public function grant(string $holder, Money $credit, DateTimeImmutable $at, string $note, string $idempotencyKey): void
    {
        if ($this->fail) {
            throw new RuntimeException('The credit could not be granted.');
        }

        $this->grants[] = [$holder, $credit, $at, $note, $idempotencyKey];
    }
}
