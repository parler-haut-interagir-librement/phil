<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\FieldMapping;
use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\JournalKind;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository;
use Phil\ContractsBundle\Tests\Unit\Support\Database;
use Phil\ContractsBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Doctrine adapter on an in-memory SQLite database, each read from a fresh unit of work, and the mapping of the
 * models it stores.
 */
#[CoversClass(DoctrineContractRepository::class)]
#[CoversClass(Contract::class)]
#[CoversClass(Signer::class)]
#[CoversClass(JournalEntry::class)]
final class DoctrineContractRepositoryTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineContractRepository $repository;

    private RecordingDispatcher $dispatcher;

    private Contracts $contracts;

    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineContractRepository($this->entityManager);
        $this->dispatcher = new RecordingDispatcher();
        $this->contracts = new Contracts($this->repository, Templates::catalog(), $this->dispatcher);
    }

    public function testAContractItsSignersAndItsJournalAreStored(): void
    {
        $id = $this->signed('2026-01-02')->id;
        $this->flush();

        $contract = $this->repository->find($id);
        self::assertInstanceOf(Contract::class, $contract);
        self::assertSame(['service', 3, 'Service agreement', 'acme', DocumentFormat::Text, SigningOrder::Sequential, 14, 12, 'Ada pays 1.'], [$contract->template, $contract->templateVersion, $contract->title, $contract->party, $contract->format, $contract->signingOrder, $contract->signingDays, $contract->termMonths, $contract->document]);
        self::assertSame(hash('sha256', 'Ada pays 1.'), $contract->documentHash);
        self::assertSame(ContractStatus::InForce, $contract->statusAt(Templates::at('2026-02-01')));
        self::assertEquals([Templates::at('2026-01-02'), Templates::at('2026-01-02'), Templates::at('2026-01-16'), Templates::at('2026-01-04'), Templates::at('2027-01-04')], [$contract->draftedAt, $contract->sentAt(), $contract->signingDeadline(), $contract->completedAt(), $contract->endsAt()]);

        [$ada, $bob] = $this->repository->signersOf($id);
        self::assertSame([1, 'client', 'Ada Lovelace', 'ada@example.com', 'user-ada', 'Ada', '192.0.2.1', 'Firefox'], [$ada->position, $ada->role, $ada->name, $ada->email, $ada->reference, $ada->signedName(), $ada->ip(), $ada->userAgent()]);
        self::assertSame([2, null, $contract->documentHash, false], [$bob->position, $bob->reference, $bob->signedHash(), $bob->hasLink()]);
        self::assertEquals([Templates::at('2026-01-02'), Templates::at('2026-01-03'), Templates::at('2026-01-03')], [$ada->requestedAt(), $ada->openedAt(), $ada->signedAt()]);

        self::assertSame(['drafted', 'sent', 'requested', 'opened', 'signed', 'requested', 'signed', 'completed'], array_map(static fn (JournalEntry $entry): string => $entry->kind->value, $this->repository->journalOf($id)));
        self::assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_map(static fn (JournalEntry $entry): int => $entry->line, $this->repository->journalOf($id)));
        self::assertNull($this->repository->find('gone'));
        self::assertSame([], $this->repository->signersOf('gone'));
    }

    public function testADeclineAndATerminationAreStored(): void
    {
        $declined = $this->sent('2026-01-02');
        $this->entityManager->flush();
        $this->contracts->decline($this->tokens()[0], 'No.', Evidence::none(), Templates::at('2026-01-03'));
        $terminated = $this->signed('2026-01-02');
        $this->contracts->terminate($terminated->id, 'Moved.', Templates::at('2026-02-01'));
        $this->flush();

        self::assertEquals(Templates::at('2026-01-03'), $this->repository->find($declined->id)?->declinedAt());
        self::assertSame('No.', $this->repository->signersOf($declined->id)[0]->declineReason());
        self::assertEquals(Templates::at('2026-01-03'), $this->repository->signersOf($declined->id)[0]->declinedAt());
        self::assertEquals(Templates::at('2026-02-01'), $this->repository->find($terminated->id)?->terminatedAt());
        $journal = $this->repository->journalOf($terminated->id);
        $last = array_pop($journal);
        self::assertNotNull($last);
        self::assertSame([JournalKind::Terminated, null, 'Moved.'], [$last->kind, $last->signerPosition, $last->detail]);
    }

    public function testTheStagedLinesFollowTheStoredOnes(): void
    {
        $this->signed('2026-01-01');
        $contract = $this->signed('2026-01-02');
        $this->flush();
        $this->contracts->terminate($contract->id, 'Moved.', Templates::at('2026-02-01'));

        self::assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9], array_map(static fn (JournalEntry $entry): int => $entry->line, $this->repository->journalOf($contract->id)));
        self::assertSame([1, 2], array_map(static fn (Signer $signer): int => $signer->position, $this->repository->signersOf($contract->id)));
    }

    public function testStoredAndStagedSignersAndLinesAreSorted(): void
    {
        $details = new SignerDetails('Ada', 'ada@example.com');
        $this->repository->addSigner(Signer::of('c-1', 2, 'b', $details));
        $this->repository->record(new JournalEntry('c-1', 2, JournalKind::Sent, Templates::at('2026-01-02')));
        $this->flush();
        $this->repository->addSigner(Signer::of('c-1', 1, 'a', $details));
        $this->repository->record(new JournalEntry('c-1', 1, JournalKind::Drafted, Templates::at('2026-01-01')));

        self::assertSame([1, 2], array_map(static fn (Signer $signer): int => $signer->position, $this->repository->signersOf('c-1')));
        self::assertSame([1, 2], array_map(static fn (JournalEntry $entry): int => $entry->line, $this->repository->journalOf('c-1')));
    }

    public function testTheModelsAreMapped(): void
    {
        self::assertSame($this->sorted([
            'id' => ['id', 36, false],
            'template' => ['template', 64, false],
            'templateVersion' => ['template_version', null, false],
            'title' => ['title', 255, false],
            'party' => ['party', 255, false],
            'format' => ['format', 16, false],
            'signingOrder' => ['signing_order', 16, false],
            'signingDays' => ['signing_days', null, false],
            'termMonths' => ['term_months', null, true],
            'draftedAt' => ['drafted_at', null, false],
            'document' => ['document', null, false],
            'documentHash' => ['document_hash', 64, false],
            'sentAt' => ['sent_at', null, true],
            'signingDeadline' => ['signing_deadline', null, true],
            'completedAt' => ['completed_at', null, true],
            'declinedAt' => ['declined_at', null, true],
            'expiredAt' => ['expired_at', null, true],
            'terminatedAt' => ['terminated_at', null, true],
            'endsAt' => ['ends_at', null, true],
            'renewals' => ['renewals', null, false],
            'remindedFor' => ['reminded_for', null, true],
            'journalLength' => ['journal_length', null, false],
        ]), $this->columns(Contract::class));
        self::assertSame($this->sorted([
            'contractId' => ['contract_id', 36, false],
            'position' => ['position', null, false],
            'role' => ['role', 32, false],
            'name' => ['name', 255, false],
            'email' => ['email', 255, false],
            'reference' => ['reference', 255, true],
            'tokenHash' => ['token_hash', 64, true],
            'requestedAt' => ['requested_at', null, true],
            'openedAt' => ['opened_at', null, true],
            'signedAt' => ['signed_at', null, true],
            'signedName' => ['signed_name', 255, true],
            'signedHash' => ['signed_hash', 64, true],
            'declinedAt' => ['declined_at', null, true],
            'declineReason' => ['decline_reason', 255, true],
            'ip' => ['ip', 45, true],
            'userAgent' => ['user_agent', 512, true],
        ]), $this->columns(Signer::class));
        self::assertSame($this->sorted([
            'contractId' => ['contract_id', 36, false],
            'line' => ['line', null, false],
            'kind' => ['kind', 16, false],
            'occurredAt' => ['occurred_at', null, false],
            'signerPosition' => ['signer_position', null, true],
            'detail' => ['detail', 255, true],
        ]), $this->columns(JournalEntry::class));
    }

    public function testASignerIsFoundByTheHashOfTheirToken(): void
    {
        $contract = $this->sent('2026-01-02');
        $this->flush();

        self::assertSame([$contract->id, 1], [$this->repository->signerByTokenHash(hash('sha256', $this->tokens()[0]))?->contractId, $this->repository->signerByTokenHash(hash('sha256', $this->tokens()[0]))?->position]);
        self::assertNull($this->repository->signerByTokenHash(hash('sha256', 'other')));
    }

    public function testContractsOfAPartyOldestFirst(): void
    {
        $second = $this->sent('2026-02-01');
        $first = $this->sent('2026-01-01');
        $this->contracts->draft('service', 'other', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));
        $this->flush();

        self::assertSame([$first->id, $second->id], array_map(static fn (Contract $contract): string => $contract->id, $this->repository->ofParty('acme')));
    }

    public function testSignersByReference(): void
    {
        $this->sent('2026-01-01');
        $this->sent('2026-01-02');
        $this->flush();

        $signers = $this->repository->signersWithReference('user-ada');
        self::assertCount(2, $signers);
        self::assertSame(['client', 'client'], [$signers[0]->role, $signers[1]->role]);
        self::assertSame([], $this->repository->signersWithReference('nobody'));
    }

    public function testTheSignersToRemind(): void
    {
        $late = $this->sent('2026-01-02');
        $early = $this->sent('2026-01-01');
        $this->contracts->remind($late->id, 1, Templates::at('2026-01-03'));
        $this->sent('2026-01-04');
        $this->flush();

        self::assertSame([$early->id, $late->id], $this->remind('2026-01-03', '2026-01-10'));
        self::assertSame([$early->id], $this->remind('2026-01-02 23:59:59', '2026-01-10'));
        self::assertSame([$early->id], $this->remind('2026-01-03', '2026-01-10', 1));
        self::assertSame([$late->id], $this->remind('2026-01-03', '2026-01-15'));
        self::assertSame([], $this->remind('2026-01-03', '2026-01-16'));
    }

    public function testParallelSignersToRemindByPosition(): void
    {
        $contract = $this->contracts->draft('parallel', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));
        $this->contracts->send($contract->id, Templates::at('2026-01-01'));
        $this->flush();

        self::assertSame([1, 2], array_map(static fn (Signer $signer): int => $signer->position, $this->repository->signersToRemind(Templates::at('2026-01-01'), Templates::at('2026-01-02'), 10)));
    }

    public function testTheContractsPastTheirDeadline(): void
    {
        $later = $this->sent('2026-01-03');
        $sooner = $this->sent('2026-01-02');
        $between = $this->sent('2026-01-02 00:00:01');
        $this->contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));
        $this->signed('2026-01-01');
        $declined = $this->sent('2026-01-01');
        $this->entityManager->flush();
        $this->contracts->decline($this->tokens()[0], null, Evidence::none(), Templates::at('2026-01-02'));
        $terminated = $this->sent('2026-01-01');
        $this->contracts->terminate($terminated->id, 'Gone.', Templates::at('2026-01-02'));
        $expired = $this->sent('2026-01-01');
        $this->contracts->expire($expired->id, Templates::at('2026-01-15'));
        $this->flush();

        self::assertSame([$sooner->id, $between->id, $later->id], $this->ids($this->repository->pastDeadline(Templates::at('2026-01-17'), 10)));
        self::assertSame([$sooner->id, $between->id], $this->ids($this->repository->pastDeadline(Templates::at('2026-01-17'), 2)));
        self::assertSame([$sooner->id], $this->ids($this->repository->pastDeadline(Templates::at('2026-01-16'), 10)));
        self::assertNotContains($declined->id, $this->ids($this->repository->pastDeadline(Templates::at('2026-02-01'), 10)));
    }

    public function testTheContractsEndingSoon(): void
    {
        $later = $this->signed('2026-01-03');
        $sooner = $this->signed('2026-01-02');
        $terminated = $this->signed('2026-01-02');
        $this->contracts->terminate($terminated->id, 'Gone.', Templates::at('2026-02-01'));
        $reminded = $this->signed('2026-01-02');
        $reminded->markEndingReminded();

        $renewed = $this->signed('2026-01-02');
        $renewed->markEndingReminded();

        $this->contracts->renew($renewed->id, Templates::at('2026-06-01'), 1);
        $this->flush();

        // The first two are signed on 2027-01-04 and 2027-01-05, the renewed one ends on 2027-02-04.
        self::assertSame([$sooner->id, $later->id], $this->ids($this->repository->endingBetween(Templates::at('2027-01-04'), Templates::at('2027-01-06'), 10)));
        self::assertSame([$sooner->id], $this->ids($this->repository->endingBetween(Templates::at('2027-01-04'), Templates::at('2027-01-06'), 1)));
        self::assertSame([$later->id], $this->ids($this->repository->endingBetween(Templates::at('2027-01-04 00:00:01'), Templates::at('2027-01-06'), 10)));
        self::assertSame([$sooner->id], $this->ids($this->repository->endingBetween(Templates::at('2027-01-01'), Templates::at('2027-01-05'), 10)));
        self::assertSame([$renewed->id], $this->ids($this->repository->endingBetween(Templates::at('2027-02-01'), Templates::at('2027-03-01'), 10)));
    }

    private function sent(string $at): Contract
    {
        $contract = $this->contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at($at));
        $this->contracts->send($contract->id, Templates::at($at));

        return $contract;
    }

    private function signed(string $at): Contract
    {
        // Each link is followed in a request of its own, after the one that sent it was flushed.
        $contract = $this->sent($at);
        $first = Templates::at($at)->modify('+1 day');
        $this->entityManager->flush();
        $this->contracts->open($this->tokens()[0], $first);
        $this->contracts->sign($this->tokens()[0], 'Ada', $contract->documentHash, Evidence::of('192.0.2.1', 'Firefox'), $first);

        $this->entityManager->flush();
        $this->contracts->sign($this->tokens()[0], 'Bob', $contract->documentHash, Evidence::none(), $first->modify('+1 day'));

        return $contract;
    }

    /**
     * @return list<string> the tokens of the requests, the last first
     */
    private function tokens(): array
    {
        return array_reverse(array_map(static fn (SignatureRequested $requested): string => $requested->token, $this->dispatcher->of(SignatureRequested::class)));
    }

    /**
     * @return list<string>
     */
    private function remind(string $before, string $at, int $limit = 10): array
    {
        return array_map(static fn (Signer $signer): string => $signer->contractId, $this->repository->signersToRemind(Templates::at($before), Templates::at($at), $limit));
    }

    /**
     * @param list<Contract> $contracts
     *
     * @return list<string>
     */
    private function ids(array $contracts): array
    {
        return array_map(static fn (Contract $contract): string => $contract->id, $contracts);
    }

    /**
     * @param class-string $class
     *
     * @return array<string, array{string, int|null, bool}>
     */
    private function columns(string $class): array
    {
        return $this->sorted(array_map(
            static fn (FieldMapping $field): array => [$field->columnName, $field->length, true === $field->nullable],
            $this->entityManager->getClassMetadata($class)->fieldMappings,
        ));
    }

    /**
     * @param array<string, array{string, int|null, bool}> $columns
     *
     * @return array<string, array{string, int|null, bool}>
     */
    private function sorted(array $columns): array
    {
        ksort($columns);

        return $columns;
    }

    private function flush(): void
    {
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
