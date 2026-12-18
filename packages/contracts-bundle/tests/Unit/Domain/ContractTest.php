<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Domain;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Contract::class)]
#[CoversClass(ContractRefused::class)]
final class ContractTest extends TestCase
{
    public function testADraftKeepsItsTemplateAndItsDocumentHash(): void
    {
        $contract = $this->draft();

        self::assertSame(['c-1', 'service', 3, 'Service agreement', 'acme', DocumentFormat::Text, SigningOrder::Sequential, 14, 12], [$contract->id, $contract->template, $contract->templateVersion, $contract->title, $contract->party, $contract->format, $contract->signingOrder, $contract->signingDays, $contract->termMonths]);
        self::assertSame(['The text.', hash('sha256', 'The text.')], [$contract->document, $contract->documentHash]);
        self::assertEquals(Templates::at('2026-01-01'), $contract->draftedAt);
        self::assertSame(ContractStatus::Draft, $contract->statusAt(Templates::at('2030-01-01')));
        self::assertSame([null, null, null, null, null, null, null, 0], [$contract->sentAt(), $contract->signingDeadline(), $contract->completedAt(), $contract->declinedAt(), $contract->expiredAt(), $contract->terminatedAt(), $contract->endsAt(), $contract->renewals()]);
    }

    public function testAPartyIs1To255Characters(): void
    {
        self::assertSame(str_repeat('p', 255), Contract::draft('c', Templates::service(), str_repeat('p', 255), 'd', Templates::at('2026-01-01'))->party);

        foreach (['', str_repeat('p', 256)] as $party) {
            try {
                Contract::draft('c', Templates::service(), $party, 'd', Templates::at('2026-01-01'));
                self::fail('The party was accepted.');
            } catch (ContractRefused $refused) {
                self::assertSame('A contract names its party by a stable identifier of 1 to 255 characters.', $refused->getMessage());
            }
        }
    }

    public function testSendingSetsTheDeadlineAfterTheSigningDays(): void
    {
        $contract = $this->draft();
        $contract->send(Templates::at('2026-01-02 10:00'));

        self::assertEquals(Templates::at('2026-01-02 10:00'), $contract->sentAt());
        self::assertEquals(Templates::at('2026-01-16 10:00'), $contract->signingDeadline());
        self::assertSame(ContractStatus::Sent, $contract->statusAt(Templates::at('2026-01-16 09:59:59')));
        self::assertSame(ContractStatus::Expired, $contract->statusAt(Templates::at('2026-01-16 10:00')));
    }

    public function testOnlyADraftIsSent(): void
    {
        $contract = $this->sent();

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract c-1 is sent: it cannot be sent.');

        $contract->send(Templates::at('2026-01-03'));
    }

    public function testCompletingStartsTheTerm(): void
    {
        $contract = $this->sent();
        $contract->complete(Templates::at('2026-01-05'));

        self::assertEquals(Templates::at('2026-01-05'), $contract->completedAt());
        self::assertEquals(Templates::at('2027-01-05'), $contract->endsAt());
        self::assertSame(ContractStatus::InForce, $contract->statusAt(Templates::at('2027-01-04 23:59:59')));
        self::assertSame(ContractStatus::Ended, $contract->statusAt(Templates::at('2027-01-05')));
    }

    public function testAContractWithoutTermNeverEnds(): void
    {
        $contract = Contract::draft('c-2', Templates::service(termMonths: null), 'acme', 'd', Templates::at('2026-01-01'));
        $contract->send(Templates::at('2026-01-01'));
        $contract->complete(Templates::at('2026-01-02'));

        self::assertNull($contract->endsAt());
        self::assertSame(ContractStatus::InForce, $contract->statusAt(Templates::at('2099-01-01')));
    }

    public function testOnlyASentContractIsCompletedOrDeclined(): void
    {
        $actions = [
            'completed' => static fn (Contract $contract) => $contract->complete(Templates::at('2026-01-02')),
            'declined' => static fn (Contract $contract) => $contract->decline(Templates::at('2026-01-02')),
        ];

        foreach ($actions as $done => $action) {
            try {
                $action($this->draft());
                self::fail('A draft was '.$done.'.');
            } catch (ContractRefused $refused) {
                self::assertSame(\sprintf('The contract c-1 is draft: it cannot be %s.', $done), $refused->getMessage());
            }
        }
    }

    public function testDeclining(): void
    {
        $contract = $this->sent();
        $contract->decline(Templates::at('2026-01-03'));

        self::assertEquals(Templates::at('2026-01-03'), $contract->declinedAt());
        self::assertSame(ContractStatus::Declined, $contract->statusAt(Templates::at('2026-01-03')));
    }

    public function testExpiringIsRecordedOnceAfterTheDeadline(): void
    {
        $contract = $this->sent();

        try {
            $contract->expire(Templates::at('2026-01-15'));
            self::fail('A contract expired before its deadline.');
        } catch (ContractRefused $contractRefused) {
            self::assertSame('The contract c-1 is sent: it cannot expire.', $contractRefused->getMessage());
        }

        $contract->expire(Templates::at('2026-01-16'));
        self::assertEquals(Templates::at('2026-01-16'), $contract->expiredAt());

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract c-1 is expired: it cannot expire again.');

        $contract->expire(Templates::at('2026-01-17'));
    }

    public function testTerminatingASentOrInForceContract(): void
    {
        $sent = $this->sent();
        $sent->terminate(Templates::at('2026-01-03'));

        $inForce = $this->sent();
        $inForce->complete(Templates::at('2026-01-03'));
        $inForce->terminate(Templates::at('2026-02-01'));

        self::assertEquals(Templates::at('2026-01-03'), $sent->terminatedAt());
        self::assertSame(ContractStatus::Terminated, $sent->statusAt(Templates::at('2026-01-03')));
        self::assertSame(ContractStatus::Terminated, $inForce->statusAt(Templates::at('2026-02-01')));
    }

    public function testADraftOrADeclinedContractIsNotTerminated(): void
    {
        $declined = $this->sent();
        $declined->decline(Templates::at('2026-01-03'));

        foreach (['draft' => $this->draft(), 'declined' => $declined] as $status => $contract) {
            try {
                $contract->terminate(Templates::at('2026-01-04'));
                self::fail('A contract was terminated.');
            } catch (ContractRefused $refused) {
                self::assertSame(\sprintf('The contract c-1 is %s: it cannot be terminated.', $status), $refused->getMessage());
            }
        }
    }

    public function testRenewingMovesTheEndFromTheCurrentEnd(): void
    {
        $contract = $this->sent();
        $contract->complete(Templates::at('2026-01-05'));
        $contract->renew(1, Templates::at('2026-12-01'));
        $contract->renew(120, Templates::at('2026-12-01'));

        self::assertEquals(Templates::at('2037-02-05'), $contract->endsAt());
        self::assertSame(2, $contract->renewals());
    }

    public function testARenewalLasts1To120Months(): void
    {
        foreach ([0, 121] as $months) {
            $contract = $this->sent();
            $contract->complete(Templates::at('2026-01-05'));

            try {
                $contract->renew($months, Templates::at('2026-02-01'));
                self::fail('The renewal was accepted.');
            } catch (ContractRefused $refused) {
                self::assertSame('A renewal lasts 1 to 120 months.', $refused->getMessage());
            }
        }
    }

    public function testOnlyAContractInForceWithATermIsRenewed(): void
    {
        $ended = $this->sent();
        $ended->complete(Templates::at('2026-01-05'));

        try {
            $ended->renew(12, Templates::at('2027-01-05'));
            self::fail('An ended contract was renewed.');
        } catch (ContractRefused $contractRefused) {
            self::assertSame('The contract c-1 is ended: it cannot be renewed.', $contractRefused->getMessage());
        }

        $open = Contract::draft('c-2', Templates::service(termMonths: null), 'acme', 'd', Templates::at('2026-01-01'));
        $open->send(Templates::at('2026-01-01'));
        $open->complete(Templates::at('2026-01-02'));

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract c-2 has no term: there is nothing to renew.');

        $open->renew(12, Templates::at('2026-02-01'));
    }

    public function testTheEndingReminderIsOncePerEnd(): void
    {
        $contract = $this->sent();
        $contract->complete(Templates::at('2026-01-05'));

        self::assertFalse($contract->remindedForCurrentEnd());
        $contract->markEndingReminded();
        self::assertTrue($contract->remindedForCurrentEnd());
        $contract->renew(12, Templates::at('2026-12-01'));
        self::assertFalse($contract->remindedForCurrentEnd());
    }

    public function testADraftWithoutEndWasNeverRemindedOfIt(): void
    {
        $contract = $this->draft();
        $contract->markEndingReminded();

        self::assertFalse($contract->remindedForCurrentEnd());
    }

    public function testJournalLinesAreNumberedFromOne(): void
    {
        $contract = $this->draft();

        self::assertSame([1, 2, 3], [$contract->nextJournalLine(), $contract->nextJournalLine(), $contract->nextJournalLine()]);
    }

    private function draft(): Contract
    {
        return Contract::draft('c-1', Templates::service(), 'acme', 'The text.', Templates::at('2026-01-01'));
    }

    private function sent(): Contract
    {
        $contract = $this->draft();
        $contract->send(Templates::at('2026-01-02'));

        return $contract;
    }
}
