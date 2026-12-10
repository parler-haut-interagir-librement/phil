<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryConsentLedger::class)]
final class InMemoryConsentLedgerTest extends ConsentLedgerContract
{
    public function testAResetForgetsEveryRecord(): void
    {
        $ledger = new InMemoryConsentLedger();
        $ann = EmailAddress::fromString('ann@example.org');
        $ledger->add(new ConsentRecord($ann, true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Yes.'));
        $ledger->reset();

        self::assertSame([], $ledger->history($ann));
    }

    #[Override]
    protected function ledger(): ConsentLedger
    {
        return new InMemoryConsentLedger();
    }
}
