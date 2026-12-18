<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Application;

use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Application\Signing;
use Phil\ContractsBundle\Domain\Event\ContractCompleted;
use Phil\ContractsBundle\Domain\Event\ContractDeclined;
use Phil\ContractsBundle\Domain\Event\ContractEvent;
use Phil\ContractsBundle\Domain\Event\ContractExpired;
use Phil\ContractsBundle\Domain\Event\ContractRenewed;
use Phil\ContractsBundle\Domain\Event\ContractSent;
use Phil\ContractsBundle\Domain\Event\ContractTerminated;
use Phil\ContractsBundle\Domain\Event\SignatureRecorded;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Tests\Unit\Support\InMemoryContracts;
use Phil\ContractsBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(Contracts::class)]
#[CoversClass(Signing::class)]
#[CoversClass(ContractEvent::class)]
#[CoversClass(ContractSent::class)]
#[CoversClass(SignatureRequested::class)]
#[CoversClass(SignatureRecorded::class)]
#[CoversClass(ContractCompleted::class)]
#[CoversClass(ContractDeclined::class)]
#[CoversClass(ContractExpired::class)]
#[CoversClass(ContractTerminated::class)]
#[CoversClass(ContractRenewed::class)]
final class ContractsTest extends TestCase
{
    private InMemoryContracts $repository;

    private RecordingDispatcher $dispatcher;

    private Contracts $contracts;

    protected function setUp(): void
    {
        $this->repository = new InMemoryContracts();
        $this->dispatcher = new RecordingDispatcher();
        $this->contracts = new Contracts($this->repository, Templates::catalog(), $this->dispatcher);
    }

    public function testADraftRendersTheTemplateWithOneSignerPerRole(): void
    {
        $contract = $this->draft();

        self::assertTrue(Uuid::isValid($contract->id));
        self::assertSame($contract, $this->repository->find($contract->id));
        self::assertSame('Ada pays 10 $.', $contract->document);
        self::assertSame(['acme', 'service', 3], [$contract->party, $contract->template, $contract->templateVersion]);
        self::assertSame([[1, 'client', 'Ada Lovelace'], [2, 'provider', 'Bob Babbage']], array_map(static fn (Signer $signer): array => [$signer->position, $signer->role, $signer->name], $this->repository->signersOf($contract->id)));
        self::assertSame([[1, 'drafted', null, null]], $this->journal($contract));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testTheSignersAreExactlyTheRoles(): void
    {
        $extra = Templates::signers() + ['witness' => new SignerDetails('Cy', 'cy@example.com')];
        $missing = ['client' => Templates::signers()['client']];
        $other = ['client' => Templates::signers()['client'], 'witness' => Templates::signers()['provider']];

        foreach ([$extra, $missing, $other] as $signers) {
            try {
                $this->contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], $signers, Templates::at('2026-01-01'));
                self::fail('The signers were accepted.');
            } catch (ContractRefused $refused) {
                self::assertSame('The contract template "service" is signed by exactly one signer for each of the roles client, provider.', $refused->getMessage());
            }
        }

        self::assertSame([], $this->repository->contracts);
    }

    public function testSendingInOrderAsksTheFirstSigner(): void
    {
        $contract = $this->draft();
        $this->contracts->send($contract->id, Templates::at('2026-01-02'));

        self::assertSame(ContractStatus::Sent, $contract->statusAt(Templates::at('2026-01-02')));
        self::assertSame([[1, 'drafted', null, null], [2, 'sent', null, null], [3, 'requested', 1, null]], $this->journal($contract));
        [$sent, $requested] = $this->dispatcher->events;
        self::assertInstanceOf(ContractSent::class, $sent);
        self::assertSame([$contract->id, 'service', 'acme'], [$sent->contractId, $sent->template, $sent->party]);
        self::assertEquals(Templates::at('2026-01-02'), $sent->occurredAt());
        self::assertInstanceOf(SignatureRequested::class, $requested);
        self::assertSame([1, 'client', 'Ada Lovelace', 'ada@example.com', false], [$requested->signerPosition, $requested->role, $requested->name, $requested->email, $requested->reminder]);
        self::assertEquals(Templates::at('2026-01-16'), $requested->deadline);
        self::assertEquals(Templates::at('2026-01-02'), $requested->occurredAt());
        self::assertSame($this->repository->signersOf($contract->id)[0], $this->repository->signerByTokenHash(hash('sha256', $requested->token)));
        self::assertFalse($this->repository->signersOf($contract->id)[1]->hasLink());
    }

    public function testSendingInParallelAsksEverySigner(): void
    {
        $contract = $this->draft('parallel');
        $this->contracts->send($contract->id, Templates::at('2026-01-02'));

        self::assertSame([1, 2], array_map(static fn (SignatureRequested $requested): int => $requested->signerPosition, $this->dispatcher->of(SignatureRequested::class)));
    }

    public function testOpeningIsJournalledOnce(): void
    {
        [$contract, $token] = $this->sent();

        $signing = $this->contracts->open($token, Templates::at('2026-01-03'));
        $this->contracts->open($token, Templates::at('2026-01-04'));

        self::assertSame([$contract, 1], [$signing->contract, $signing->signer->position]);
        self::assertSame([4, 'opened', 1, null], $this->journal($contract)[3]);
        self::assertEquals(Templates::at('2026-01-03'), $this->repository->journalOf($contract->id)[3]->occurredAt);
        self::assertCount(4, $this->journal($contract));
    }

    public function testSigningInOrderAsksTheNextSignerThenCompletes(): void
    {
        [$contract, $token] = $this->sent();

        $this->contracts->sign($token, 'Ada Lovelace', $contract->documentHash, Evidence::of('192.0.2.1', 'Firefox'), Templates::at('2026-01-03'));
        $recorded = $this->dispatcher->of(SignatureRecorded::class)[0];
        self::assertSame([1, 'client'], [$recorded->signerPosition, $recorded->role]);
        self::assertEquals(Templates::at('2026-01-03'), $recorded->occurredAt());
        $next = $this->dispatcher->of(SignatureRequested::class)[1];
        self::assertSame([2, 'provider'], [$next->signerPosition, $next->role]);
        self::assertSame(ContractStatus::Sent, $contract->statusAt(Templates::at('2026-01-03')));

        $this->contracts->sign($next->token, 'Bob Babbage', $contract->documentHash, Evidence::none(), Templates::at('2026-01-04'));

        self::assertSame(ContractStatus::InForce, $contract->statusAt(Templates::at('2026-01-04')));
        self::assertEquals(Templates::at('2027-01-04'), $contract->endsAt());
        self::assertSame([[4, 'signed', 1, null], [5, 'requested', 2, null], [6, 'signed', 2, null], [7, 'completed', null, null]], \array_slice($this->journal($contract), 3));
        $completed = $this->dispatcher->of(ContractCompleted::class);
        self::assertCount(1, $completed);
        self::assertEquals(Templates::at('2026-01-04'), $completed[0]->occurredAt());
        self::assertCount(2, $this->dispatcher->of(SignatureRequested::class));
        self::assertSame(['Ada Lovelace', '192.0.2.1', 'Firefox'], [$this->repository->signersOf($contract->id)[0]->signedName(), $this->repository->signersOf($contract->id)[0]->ip(), $this->repository->signersOf($contract->id)[0]->userAgent()]);
    }

    public function testSigningInParallelAsksNoOneMore(): void
    {
        $contract = $this->draft('parallel');
        $this->contracts->send($contract->id, Templates::at('2026-01-02'));
        [$ada, $bob] = $this->dispatcher->of(SignatureRequested::class);

        $this->contracts->sign($bob->token, 'Bob', $contract->documentHash, Evidence::none(), Templates::at('2026-01-03'));
        self::assertCount(2, $this->dispatcher->of(SignatureRequested::class));
        $this->contracts->sign($ada->token, 'Ada', $contract->documentHash, Evidence::none(), Templates::at('2026-01-04'));

        self::assertSame(ContractStatus::InForce, $contract->statusAt(Templates::at('2026-01-04')));
    }

    public function testALinkSignsOnce(): void
    {
        [$contract, $token] = $this->sent();
        $this->contracts->sign($token, 'Ada', $contract->documentHash, Evidence::none(), Templates::at('2026-01-03'));

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The signing link is invalid, used or withdrawn.');

        $this->contracts->sign($token, 'Ada', $contract->documentHash, Evidence::none(), Templates::at('2026-01-03'));
    }

    public function testAMalformedLinkIsRefused(): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The signing link is invalid, used or withdrawn.');

        $this->contracts->open('nope', Templates::at('2026-01-03'));
    }

    public function testAnotherDocumentIsNotSigned(): void
    {
        [$contract, $token] = $this->sent();

        try {
            $this->contracts->sign($token, 'Ada', hash('sha256', 'Another text.'), Evidence::none(), Templates::at('2026-01-03'));
            self::fail('Another document was signed.');
        } catch (ContractRefused $contractRefused) {
            self::assertSame(\sprintf('The document signed is not the document of the contract %s.', $contract->id), $contractRefused->getMessage());
        }

        self::assertFalse($this->repository->signersOf($contract->id)[0]->hasSigned());
    }

    public function testALinkOpensNothingAfterTheDeadline(): void
    {
        [$contract, $token] = $this->sent();

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The contract %s is expired: it cannot be signed.', $contract->id));

        $this->contracts->open($token, Templates::at('2026-01-16'));
    }

    public function testDecliningClosesTheContractAndEveryLink(): void
    {
        $contract = $this->draft('parallel');
        $this->contracts->send($contract->id, Templates::at('2026-01-02'));
        [$ada, $bob] = $this->dispatcher->of(SignatureRequested::class);

        $this->contracts->decline($bob->token, 'Too dear.', Evidence::of('192.0.2.9', null), Templates::at('2026-01-03'));

        self::assertSame(ContractStatus::Declined, $contract->statusAt(Templates::at('2026-01-03')));
        self::assertNull($this->repository->signerByTokenHash(hash('sha256', $ada->token)));
        self::assertSame([5, 'declined', 2, 'Too dear.'], $this->journal($contract)[4]);
        $declined = $this->dispatcher->of(ContractDeclined::class)[0];
        self::assertSame([2, 'provider', 'Too dear.'], [$declined->signerPosition, $declined->role, $declined->reason]);
        self::assertEquals(Templates::at('2026-01-03'), $declined->occurredAt());
        self::assertSame('192.0.2.9', $this->repository->signersOf($contract->id)[1]->ip());
    }

    public function testARemindSendsANewLinkThatReplacesTheFirst(): void
    {
        [$contract, $token] = $this->sent();

        $this->contracts->remind($contract->id, 1, Templates::at('2026-01-09'));

        $reminder = $this->dispatcher->of(SignatureRequested::class)[1];
        self::assertTrue($reminder->reminder);
        self::assertNotSame($token, $reminder->token);
        self::assertNull($this->repository->signerByTokenHash(hash('sha256', $token)));
        self::assertSame([4, 'requested', 1, 'reminder'], $this->journal($contract)[3]);
    }

    public function testOnlyASignerAwaitingASignatureIsReminded(): void
    {
        [$contract] = $this->sent();

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A signer is invalid: the signer 2 of the contract %s is not awaiting a signature.', $contract->id));

        $this->contracts->remind($contract->id, 2, Templates::at('2026-01-09'));
    }

    public function testOnlyASentContractIsReminded(): void
    {
        $contract = $this->draft();

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The contract %s is draft: it cannot be reminded.', $contract->id));

        $this->contracts->remind($contract->id, 1, Templates::at('2026-01-09'));
    }

    public function testExpiringClosesEveryLink(): void
    {
        [$contract, $token] = $this->sent();

        $this->contracts->expire($contract->id, Templates::at('2026-01-16'));

        self::assertEquals(Templates::at('2026-01-16'), $contract->expiredAt());
        self::assertNull($this->repository->signerByTokenHash(hash('sha256', $token)));
        self::assertSame([4, 'expired', null, null], $this->journal($contract)[3]);
        self::assertEquals(Templates::at('2026-01-16'), $this->dispatcher->of(ContractExpired::class)[0]->occurredAt());
    }

    public function testTerminatingWithdrawsTheLinks(): void
    {
        [$contract, $token] = $this->sent();

        $this->contracts->terminate($contract->id, str_repeat('é', 255), Templates::at('2026-01-05'));

        self::assertSame(ContractStatus::Terminated, $contract->statusAt(Templates::at('2026-01-05')));
        self::assertNull($this->repository->signerByTokenHash(hash('sha256', $token)));
        self::assertSame([4, 'terminated', null, str_repeat('é', 255)], $this->journal($contract)[3]);
        $terminated = $this->dispatcher->of(ContractTerminated::class)[0];
        self::assertSame(str_repeat('é', 255), $terminated->reason);
        self::assertEquals(Templates::at('2026-01-05'), $terminated->occurredAt());
    }

    public function testATerminationHasAReasonOf1To255Characters(): void
    {
        [$contract] = $this->sent();

        foreach ([' ', str_repeat('é', 256)] as $reason) {
            try {
                $this->contracts->terminate($contract->id, $reason, Templates::at('2026-01-05'));
                self::fail('The reason was accepted.');
            } catch (ContractRefused $refused) {
                self::assertSame('A reason is 1 to 255 characters.', $refused->getMessage());
            }
        }
    }

    public function testRenewingByTheTermOrByMonths(): void
    {
        $contract = $this->signed();

        $this->contracts->renew($contract->id, Templates::at('2026-12-01'));
        self::assertEquals(Templates::at('2028-01-04'), $contract->endsAt());
        $this->contracts->renew($contract->id, Templates::at('2026-12-01'), 2);
        self::assertEquals(Templates::at('2028-03-04'), $contract->endsAt());

        self::assertSame([[8, 'renewed', null, '2028-01-04T00:00:00+00:00'], [9, 'renewed', null, '2028-03-04T00:00:00+00:00']], \array_slice($this->journal($contract), 7));
        $renewed = $this->dispatcher->of(ContractRenewed::class);
        self::assertEquals(Templates::at('2028-03-04'), $renewed[1]->endsAt);
        self::assertEquals(Templates::at('2026-12-01'), $renewed[1]->occurredAt());
    }

    public function testAContractWithoutTermIsNotRenewed(): void
    {
        $contract = $this->contracts->draft('open-ended', 'acme', ['client' => 'Ada'], ['client' => Templates::signers()['client']], Templates::at('2026-01-01'));
        $this->contracts->send($contract->id, Templates::at('2026-01-02'));
        $this->contracts->sign($this->dispatcher->of(SignatureRequested::class)[0]->token, 'Ada', $contract->documentHash, Evidence::none(), Templates::at('2026-01-03'));

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The contract %s has no term: there is nothing to renew.', $contract->id));

        $this->contracts->renew($contract->id, Templates::at('2026-02-01'));
    }

    public function testTheCertificateOfASignedContract(): void
    {
        $contract = $this->signed();

        $certificate = $this->contracts->certificate($contract->id, Templates::at('2026-02-01'));

        self::assertSame([1, 2], array_column($certificate->toArray()['signers'], 'position'));
        self::assertCount(7, $certificate->journal);
    }

    public function testAnUnknownContractIsRefused(): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('No contract is known as "c-0".');

        $this->contracts->get('c-0');
    }

    public function testWithoutADispatcherNothingIsDispatched(): void
    {
        $contracts = new Contracts($this->repository, Templates::catalog());
        $contract = $contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));
        $contracts->send($contract->id, Templates::at('2026-01-02'));

        self::assertSame([], $this->dispatcher->events);
        self::assertTrue($this->repository->signersOf($contract->id)[0]->hasLink());
    }

    private function draft(string $template = 'service'): Contract
    {
        return $this->contracts->draft($template, 'acme', ['client' => 'Ada', 'fee' => '10 $'], Templates::signers(), Templates::at('2026-01-01'));
    }

    /**
     * @return array{Contract, string}
     */
    private function sent(): array
    {
        $contract = $this->draft();
        $this->contracts->send($contract->id, Templates::at('2026-01-02'));

        return [$contract, $this->dispatcher->of(SignatureRequested::class)[0]->token];
    }

    private function signed(): Contract
    {
        [$contract, $token] = $this->sent();
        $this->contracts->sign($token, 'Ada', $contract->documentHash, Evidence::none(), Templates::at('2026-01-03'));
        $this->contracts->sign($this->dispatcher->of(SignatureRequested::class)[1]->token, 'Bob', $contract->documentHash, Evidence::none(), Templates::at('2026-01-04'));

        return $contract;
    }

    /**
     * @return list<array{int, string, int|null, string|null}>
     */
    private function journal(Contract $contract): array
    {
        return array_map(static fn (JournalEntry $entry): array => [$entry->line, $entry->kind->value, $entry->signerPosition, $entry->detail], $this->repository->journalOf($contract->id));
    }
}
