<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Application;

use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Application\FollowUp;
use Phil\ContractsBundle\Domain\Event\ContractEnding;
use Phil\ContractsBundle\Domain\Event\ContractExpired;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Tests\Unit\Support\InMemoryContracts;
use Phil\ContractsBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FollowUp::class)]
#[CoversClass(ContractEnding::class)]
final class FollowUpTest extends TestCase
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

    public function testASignerIsRemindedEveryFewDays(): void
    {
        $contract = $this->sent('2026-01-02 12:00');

        self::assertSame(0, $this->followUp()->remindSigners(Templates::at('2026-01-09 11:59')));
        self::assertSame(1, $this->followUp()->remindSigners(Templates::at('2026-01-09 12:00')));
        self::assertSame(0, $this->followUp()->remindSigners(Templates::at('2026-01-10 12:00')));

        $reminder = $this->dispatcher->of(SignatureRequested::class)[1];
        self::assertSame([$contract->id, 1, true], [$reminder->contractId, $reminder->signerPosition, $reminder->reminder]);
        self::assertEquals(Templates::at('2026-01-09 12:00'), $this->repository->signersOf($contract->id)[0]->requestedAt());
    }

    public function testTheRemindersAreBatched(): void
    {
        $this->sent('2026-01-02');
        $this->sent('2026-01-02');

        self::assertSame(1, $this->followUp(batch: 1)->remindSigners(Templates::at('2026-01-10')));
        self::assertSame(1, $this->followUp(batch: 1)->remindSigners(Templates::at('2026-01-10')));
        self::assertSame(0, $this->followUp(batch: 1)->remindSigners(Templates::at('2026-01-10')));
    }

    public function testOverdueContractsExpireOnce(): void
    {
        $first = $this->sent('2026-01-02');
        $this->sent('2026-01-03');

        self::assertSame(0, $this->followUp()->expireOverdue(Templates::at('2026-01-15 23:59')));
        self::assertSame(1, $this->followUp(batch: 1)->expireOverdue(Templates::at('2026-01-17')));
        self::assertSame($first->id, $this->dispatcher->of(ContractExpired::class)[0]->contractId);
        self::assertSame(1, $this->followUp()->expireOverdue(Templates::at('2026-01-17')));
        self::assertSame(0, $this->followUp()->expireOverdue(Templates::at('2026-01-17')));
    }

    public function testAContractEndingSoonIsToldOncePerEnd(): void
    {
        $contract = $this->signed();

        self::assertSame(0, $this->followUp()->remindEndings(Templates::at('2026-12-05')));
        self::assertSame(1, $this->followUp()->remindEndings(Templates::at('2026-12-05 00:00:01')));
        self::assertSame(0, $this->followUp()->remindEndings(Templates::at('2026-12-06')));

        $ending = $this->dispatcher->of(ContractEnding::class)[0];
        self::assertSame([$contract->id, 'service', 'acme'], [$ending->contractId, $ending->template, $ending->party]);
        self::assertEquals(Templates::at('2027-01-04'), $ending->endsAt);
        self::assertEquals(Templates::at('2026-12-05 00:00:01'), $ending->occurredAt());

        $this->contracts->renew($contract->id, Templates::at('2026-12-10'));
        self::assertSame(1, $this->followUp()->remindEndings(Templates::at('2027-12-06')));
    }

    public function testTheEndingsAreBatched(): void
    {
        $this->signed();
        $this->signed();

        self::assertSame(1, $this->followUp(batch: 1)->remindEndings(Templates::at('2027-01-01')));
    }

    private function followUp(int $batch = 500): FollowUp
    {
        return new FollowUp($this->repository, $this->contracts, $this->dispatcher, 7, 30, $batch);
    }

    private function sent(string $at): Contract
    {
        $contract = $this->contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at($at));
        $this->contracts->send($contract->id, Templates::at($at));

        return $contract;
    }

    private function signed(): Contract
    {
        $contract = $this->sent('2026-01-02');
        $this->contracts->sign($this->dispatcher->lastToken(), 'Ada', $contract->documentHash, Evidence::none(), Templates::at('2026-01-03'));
        $this->contracts->sign($this->dispatcher->lastToken(), 'Bob', $contract->documentHash, Evidence::none(), Templates::at('2026-01-04'));

        return $contract;
    }
}
