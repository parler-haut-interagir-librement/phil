<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use LogicException;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineTransactions;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineTransactions::class)]
final class DoctrineTransactionsTest extends TestCase
{
    public function testTheWorkIsCommittedAndItsResultReturned(): void
    {
        $entities = Database::entityManager();
        $minors = new DoctrineMinorStore($entities);

        $result = new DoctrineTransactions($entities)->run(static function () use ($minors): string {
            $minors->save(self::minor());

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertFalse($entities->getConnection()->isTransactionActive());
        self::assertNotNull($minors->get(new MemberId('member-1')));
    }

    public function testAFailedWorkIsRolledBackAndItsErrorThrownAgain(): void
    {
        $entities = Database::entityManager();
        $minors = new DoctrineMinorStore($entities);
        $failure = new LogicException('The work failed.');

        $this->expectExceptionObject($failure);

        try {
            new DoctrineTransactions($entities)->run(static function () use ($minors, $failure): string {
                $minors->save(self::minor());

                throw $failure;
            });
        } finally {
            self::assertFalse($entities->getConnection()->isTransactionActive());
            self::assertNull($minors->get(new MemberId('member-1')));
            self::assertTrue($entities->isOpen());
        }
    }

    private static function minor(): Minor
    {
        return new Minor(new MemberId('member-1'), 'CA-QC', CalendarDate::fromString('2028-03-10'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'));
    }
}
