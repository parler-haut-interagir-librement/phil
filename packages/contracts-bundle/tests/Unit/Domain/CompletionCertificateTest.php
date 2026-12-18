<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Domain;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\ContractsBundle\Domain\Signing\CompletionCertificate;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\JournalKind;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CompletionCertificate::class)]
#[CoversClass(JournalEntry::class)]
final class CompletionCertificateTest extends TestCase
{
    public function testTheCertificateRecordsTheHashTheSignaturesAndTheJournal(): void
    {
        $contract = Contract::draft('c-1', Templates::service(), 'acme', 'The text.', Templates::at('2026-01-01'));
        $contract->send(Templates::at('2026-01-02'));
        $contract->complete(Templates::at('2026-01-04'));

        $ada = Signer::of('c-1', 1, 'client', new SignerDetails('Ada', 'ada@example.com'));
        $ada->sign('Ada Lovelace', $contract->documentHash, Evidence::of('192.0.2.1', 'Firefox'), Templates::at('2026-01-03'));

        $bob = Signer::of('c-1', 2, 'provider', new SignerDetails('Bob', 'bob@example.com'));
        $bob->sign('Bob', $contract->documentHash, Evidence::none(), Templates::at('2026-01-04'));

        $journal = [
            new JournalEntry('c-1', 1, JournalKind::Sent, Templates::at('2026-01-02')),
            new JournalEntry('c-1', 2, JournalKind::Signed, Templates::at('2026-01-03'), 1, 'detail'),
        ];

        $certificate = CompletionCertificate::of($contract, [$ada, $bob], $journal, Templates::at('2026-02-01'));
        $hash = hash('sha256', 'The text.');

        self::assertSame([
            'contract' => 'c-1',
            'title' => 'Service agreement',
            'template' => 'service',
            'template_version' => 3,
            'party' => 'acme',
            'document_sha256' => $hash,
            'completed_at' => '2026-01-04T00:00:00+00:00',
            'signers' => [
                ['position' => 1, 'role' => 'client', 'name' => 'Ada', 'email' => 'ada@example.com', 'signed_name' => 'Ada Lovelace', 'signed_at' => '2026-01-03T00:00:00+00:00', 'document_sha256' => $hash, 'ip' => '192.0.2.1', 'user_agent' => 'Firefox'],
                ['position' => 2, 'role' => 'provider', 'name' => 'Bob', 'email' => 'bob@example.com', 'signed_name' => 'Bob', 'signed_at' => '2026-01-04T00:00:00+00:00', 'document_sha256' => $hash, 'ip' => null, 'user_agent' => null],
            ],
            'journal' => [
                ['line' => 1, 'kind' => 'sent', 'at' => '2026-01-02T00:00:00+00:00', 'signer' => null, 'detail' => null],
                ['line' => 2, 'kind' => 'signed', 'at' => '2026-01-03T00:00:00+00:00', 'signer' => 1, 'detail' => 'detail'],
            ],
        ], $certificate->toArray());
        self::assertSame(
            "Certificate of completion\n"
            ."Contract: Service agreement (c-1)\n"
            ."Template: service, version 3\n"
            ."Document SHA-256: {$hash}\n"
            ."Completed: 2026-01-04T00:00:00+00:00\n"
            ."Signed by Ada <ada@example.com>, client, as \"Ada Lovelace\" on 2026-01-03T00:00:00+00:00 from 192.0.2.1\n"
            ."Signed by Bob <bob@example.com>, provider, as \"Bob\" on 2026-01-04T00:00:00+00:00 from an unknown address\n"
            ."1. 2026-01-02T00:00:00+00:00 sent\n"
            ."2. 2026-01-03T00:00:00+00:00 signed, signer 1\n",
            $certificate->toText(),
        );
        self::assertSame([$contract, [$ada, $bob], $journal], [$certificate->contract, $certificate->signers, $certificate->journal]);
    }

    public function testAnUnsignedSignerReadsEmpty(): void
    {
        $contract = Contract::draft('c-1', Templates::service(), 'acme', 'The text.', Templates::at('2026-01-01'));
        $contract->send(Templates::at('2026-01-02'));
        $contract->complete(Templates::at('2026-01-04'));

        $signer = Signer::of('c-1', 1, 'client', new SignerDetails('Ada', 'ada@example.com'));

        $certificate = CompletionCertificate::of($contract, [$signer], [], Templates::at('2026-02-01'));

        self::assertStringContainsString('Signed by Ada <ada@example.com>, client, as "" on  from an unknown address', $certificate->toText());
        self::assertNull($certificate->toArray()['signers'][0]['signed_at']);
    }

    public function testAContractNotCompletedHasNoCertificate(): void
    {
        $contract = Contract::draft('c-1', Templates::service(), 'acme', 'The text.', Templates::at('2026-01-01'));

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract c-1 is draft: it cannot have a certificate of completion.');

        CompletionCertificate::of($contract, [], [], Templates::at('2026-02-01'));
    }
}
