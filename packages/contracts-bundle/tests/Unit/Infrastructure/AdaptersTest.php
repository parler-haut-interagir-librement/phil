<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Infrastructure;

use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Application\FollowUp;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Infrastructure\Console\FollowUpCommand;
use Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository;
use Phil\ContractsBundle\Infrastructure\Privacy\ContractPrivacy;
use Phil\ContractsBundle\Tests\Unit\Support\Database;
use Phil\ContractsBundle\Tests\Unit\Support\InMemoryContracts;
use Phil\ContractsBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[CoversClass(FollowUpCommand::class)]
#[CoversClass(ContractPrivacy::class)]
final class AdaptersTest extends TestCase
{
    public function testTheCommandRunsTheFollowUpAndFlushesIt(): void
    {
        $entityManager = Database::entityManager();
        $repository = new DoctrineContractRepository($entityManager);
        $dispatcher = new RecordingDispatcher();
        $contracts = new Contracts($repository, Templates::catalog(), $dispatcher);
        $overdue = $contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));
        $contracts->send($overdue->id, Templates::at('2026-01-01'));
        $waiting = $contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-10'));
        $contracts->send($waiting->id, Templates::at('2026-01-10'));
        $entityManager->flush();
        $command = new FollowUpCommand(new FollowUp($repository, $contracts, $dispatcher, 7, 30, 10), new MockClock(Templates::at('2026-01-17')), $entityManager);
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $output)));
        self::assertStringContainsString('1 signers reminded, 1 contracts expired, 0 endings told.', $output->fetch());

        $entityManager->clear();
        self::assertEquals(Templates::at('2026-01-17'), $repository->find($overdue->id)?->expiredAt());
        self::assertSame($waiting->id, $repository->signerByTokenHash(hash('sha256', $dispatcher->lastToken()))?->contractId);
    }

    public function testTheAccessRequestHoldsThePartysContractsAndThePersonsSignatures(): void
    {
        $repository = new InMemoryContracts();
        $dispatcher = new RecordingDispatcher();
        $contracts = new Contracts($repository, Templates::catalog(), $dispatcher);
        $contract = $contracts->draft('service', 'user-ada', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));
        $contracts->send($contract->id, Templates::at('2026-01-02'));
        $token = $dispatcher->of(SignatureRequested::class)[0]->token;
        $contracts->open($token, Templates::at('2026-01-03'));
        $contracts->sign($token, 'Ada L.', $contract->documentHash, Evidence::of('192.0.2.1', 'Firefox'), Templates::at('2026-01-03'));

        $privacy = new ContractPrivacy($repository);

        self::assertSame('contracts', $privacy->module()->value);
        self::assertSame([
            'party_to' => [['contract' => $contract->id, 'title' => 'Service agreement', 'drafted_at' => '2026-01-01T00:00:00+00:00', 'completed_at' => null, 'ends_at' => null]],
            'signatures' => [[
                'contract' => $contract->id,
                'role' => 'client',
                'name' => 'Ada Lovelace',
                'email' => 'ada@example.com',
                'opened_at' => '2026-01-03T00:00:00+00:00',
                'signed_at' => '2026-01-03T00:00:00+00:00',
                'signed_name' => 'Ada L.',
                'declined_at' => null,
                'decline_reason' => null,
                'ip' => '192.0.2.1',
                'user_agent' => 'Firefox',
            ]],
        ], $privacy->export(DataSubject::fromString('user-ada')));
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));
    }

    public function testThePartyAloneIsExported(): void
    {
        $repository = new InMemoryContracts();
        $contracts = new Contracts($repository, Templates::catalog());
        $contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));

        $export = new ContractPrivacy($repository)->export(DataSubject::fromString('acme'));

        self::assertIsArray($export['party_to'] ?? null);
        self::assertCount(1, $export['party_to']);
        self::assertSame([], $export['signatures'] ?? null);
    }

    public function testTheSignerAloneIsExported(): void
    {
        $repository = new InMemoryContracts();
        $contracts = new Contracts($repository, Templates::catalog());
        $contracts->draft('service', 'acme', ['client' => 'Ada', 'fee' => '1'], Templates::signers(), Templates::at('2026-01-01'));

        $export = new ContractPrivacy($repository)->export(DataSubject::fromString('user-ada'));

        self::assertSame([], $export['party_to'] ?? null);
        self::assertIsArray($export['signatures'] ?? null);
        self::assertCount(1, $export['signatures']);
    }
}
