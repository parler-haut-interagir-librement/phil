<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;
use Phil\VerificationMarksBundle\Infrastructure\Proof\DnsGetRecordTxt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DnsGetRecordTxt::class)]
#[CoversClass(ProofUnreachable::class)]
final class DnsGetRecordTxtTest extends TestCase
{
    public function testTheRecordsOfTheNameWithItsFinalDot(): void
    {
        $asked = [];
        $resolver = new DnsGetRecordTxt(static function (string $host, int $type) use (&$asked): array {
            $asked[] = [$host, $type];

            return [
                ['host' => 'example.org', 'type' => 'TXT', 'txt' => 'abcdef', 'entries' => ['abc', 'def']],
                ['host' => 'example.org', 'type' => 'TXT', 'txt' => 'only-txt'],
                ['host' => 'example.org', 'type' => 'TXT', 'entries' => ['a', 7, 'b']],
                ['host' => 'example.org', 'type' => 'TXT'],
                'not a record',
            ];
        });

        self::assertSame(['abcdef', 'only-txt', 'ab'], $resolver->txt('_proof.example.org'));
        self::assertSame([['_proof.example.org.', \DNS_TXT]], $asked);
    }

    public function testOnlyTheRecordsTheLibraryReadsAreKept(): void
    {
        $resolver = new DnsGetRecordTxt(static fn (): array => array_map(static fn (int $n): array => ['txt' => (string) $n], range(1, DomainProof::MAX_RECORDS + 5)));

        $records = $resolver->txt('example.org');

        self::assertCount(DomainProof::MAX_RECORDS, $records);
        self::assertSame((string) DomainProof::MAX_RECORDS, $records[DomainProof::MAX_RECORDS - 1]);
    }

    public function testAnAnswerThatIsNoRecordIsPassedOver(): void
    {
        $resolver = new DnsGetRecordTxt(static fn (): array => ['junk', ['txt' => 'a'], ['type' => 'TXT'], ['txt' => 'b']]);

        self::assertSame(['a', 'b'], $resolver->txt('example.org'));
    }

    public function testANameWithoutRecords(): void
    {
        self::assertSame([], new DnsGetRecordTxt(static fn (): array => [])->txt('example.org'));
    }

    public function testAFailedLookupIsUnreachable(): void
    {
        $this->expectException(ProofUnreachable::class);
        $this->expectExceptionMessageIsOrContains('The TXT records of "example.org" could not be read.');

        new DnsGetRecordTxt(static fn (): false => false)->txt('example.org');
    }

    public function testTheSystemResolverAnswersAName(): void
    {
        $resolver = new DnsGetRecordTxt();

        // `.invalid` never resolves (RFC 6761): the system answers without records, or the lookup fails.
        try {
            self::assertSame([], $resolver->txt('phil-verification-marks.invalid'));
        } catch (ProofUnreachable $proofUnreachable) {
            self::assertStringContainsString('phil-verification-marks.invalid', $proofUnreachable->getMessage());
        }
    }
}
