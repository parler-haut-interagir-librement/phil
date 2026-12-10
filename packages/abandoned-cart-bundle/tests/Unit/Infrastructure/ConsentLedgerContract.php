<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use PHPUnit\Framework\TestCase;

/**
 * What every ledger keeps of the changes of consent, whatever it keeps them in.
 */
abstract class ConsentLedgerContract extends TestCase
{
    abstract protected function ledger(): ConsentLedger;

    public function testTheLatestRecordOfEachAddressIsItsLast(): void
    {
        $ledger = $this->ledger();
        $ann = EmailAddress::fromString('ann@example.org');
        $bob = EmailAddress::fromString('bob@example.org');
        $ledger->add($first = new ConsentRecord($ann, true, new DateTimeImmutable('2026-12-08T10:00:00.5Z'), ConsentSource::Checkout, 'Yes.'));
        $ledger->add($other = new ConsentRecord($bob, true, new DateTimeImmutable('2026-12-08T10:00:00.5Z'), ConsentSource::Checkout, 'Yes.'));
        $ledger->add($last = new ConsentRecord($ann, false, new DateTimeImmutable('2026-12-08T10:00:00.5Z'), ConsentSource::Unsubscribe, 'No.'));

        self::assertEquals($last, $ledger->latest($ann));
        self::assertEquals($other, $ledger->latest($bob));
        self::assertEquals([$first, $last], $ledger->history($ann));
        self::assertNull($ledger->latest(EmailAddress::fromString('cy@example.org')));
    }

    public function testTheWordingAndTheSourceAreKeptAsGiven(): void
    {
        $ledger = $this->ledger();
        $record = new ConsentRecord(EmailAddress::fromString('Zoé@example.org'), true, new DateTimeImmutable('2026-12-08T10:00:00.123456Z'), ConsentSource::Preferences, str_repeat('é', 2_000));
        $ledger->add($record);

        self::assertEquals($record, $ledger->latest(EmailAddress::fromString('Zoé@example.org')));
        self::assertNull($ledger->latest(EmailAddress::fromString('zoé@example.org')));
    }

    public function testForgettingAnAddressDeletesItsRecordsOnly(): void
    {
        $ledger = $this->ledger();
        $ann = EmailAddress::fromString('ann@example.org');
        $bob = EmailAddress::fromString('Ann@example.org');
        $ledger->add(new ConsentRecord($ann, true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Yes.'));
        $ledger->add(new ConsentRecord($ann, false, new DateTimeImmutable('2026-12-08T11:00:00Z'), ConsentSource::Unsubscribe, 'No.'));
        $ledger->add($kept = new ConsentRecord($bob, true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Yes.'));

        $ledger->forget($ann);
        $ledger->forget($ann);

        self::assertNull($ledger->latest($ann));
        self::assertSame([], $ledger->history($ann));
        self::assertEquals([$kept], $ledger->history($bob));
    }

    public function testTheAddressesWithdrawnBeforeADateAreThoseWhoseLastRecordIsAnOlderWithdrawal(): void
    {
        $ledger = $this->ledger();
        $withdrawnLater = EmailAddress::fromString('ann@example.org');
        $givenAgain = EmailAddress::fromString('bob@example.org');
        $withdrawnFirst = EmailAddress::fromString('cy@example.org');
        $tooRecent = EmailAddress::fromString('di@example.org');
        $stillGiven = EmailAddress::fromString('ed@example.org');
        $ledger->add(new ConsentRecord($withdrawnLater, true, new DateTimeImmutable('2020-01-01T00:00:00Z'), ConsentSource::Checkout, 'Yes.'));
        $ledger->add(new ConsentRecord($withdrawnLater, false, new DateTimeImmutable('2022-06-01T00:00:00Z'), ConsentSource::Unsubscribe, 'No.'));
        $ledger->add(new ConsentRecord($givenAgain, false, new DateTimeImmutable('2020-01-01T00:00:00Z'), ConsentSource::Unsubscribe, 'No.'));
        $ledger->add(new ConsentRecord($givenAgain, true, new DateTimeImmutable('2020-02-01T00:00:00Z'), ConsentSource::Preferences, 'Yes.'));
        $ledger->add(new ConsentRecord($withdrawnFirst, false, new DateTimeImmutable('2021-03-01T00:00:00Z'), ConsentSource::Erasure, 'Erased.'));
        $ledger->add(new ConsentRecord($tooRecent, false, new DateTimeImmutable('2023-01-01T00:00:00Z'), ConsentSource::Unsubscribe, 'No.'));
        $ledger->add(new ConsentRecord($stillGiven, true, new DateTimeImmutable('2019-01-01T00:00:00Z'), ConsentSource::Checkout, 'Yes.'));

        $withdrawn = $ledger->withdrawnBefore(new DateTimeImmutable('2023-01-01T00:00:00Z'), 10);

        self::assertContainsOnlyInstancesOf(EmailAddress::class, $withdrawn);
        self::assertEquals([$withdrawnFirst, $withdrawnLater], $withdrawn);
        self::assertEquals([$withdrawnFirst], $ledger->withdrawnBefore(new DateTimeImmutable('2023-01-01T00:00:00Z'), 1));
        self::assertSame([], $ledger->withdrawnBefore(new DateTimeImmutable('2021-03-01T00:00:00Z'), 10));
    }
}
