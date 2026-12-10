<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Override;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartTables;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\Row;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalConsentLedger::class)]
#[CoversClass(AbandonedCartTables::class)]
#[CoversClass(Row::class)]
final class DbalConsentLedgerTest extends ConsentLedgerContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DbalWatchedCartsTest::connection();
    }

    public function testTheChoiceIsWrittenAsAWord(): void
    {
        $ledger = $this->ledger();
        $ann = EmailAddress::fromString('ann@example.org');
        $ledger->add(new ConsentRecord($ann, true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Yes.'));
        $ledger->add(new ConsentRecord($ann, false, new DateTimeImmutable('2026-12-08T11:00:00Z'), ConsentSource::Unsubscribe, 'No.'));

        self::assertSame(['given', 'withdrawn'], $this->connection->fetchFirstColumn('SELECT choice FROM '.AbandonedCartTables::CONSENTS.' ORDER BY id'));
    }

    #[Override]
    protected function ledger(): ConsentLedger
    {
        return new DbalConsentLedger($this->connection);
    }
}
