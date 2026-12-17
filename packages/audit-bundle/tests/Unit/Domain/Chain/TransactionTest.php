<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Domain\Chain;

use DateTimeImmutable;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Chain\Transaction;
use Phil\Ddd\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Transaction::class)]
final class TransactionTest extends TestCase
{
    #[TestWith(['{"transaction_id":"0f3a"}', '0f3a'])]
    #[TestWith(['{"a":1,"transaction_id":"tx.1_a:b-C"}', 'tx.1_a:b-C'])]
    #[TestWith(['{"transaction_id":"tx-1","transaction_id":"tx-2"}', 'tx-2'])]
    #[TestWith(['{"transaction_id":"a\u0062"}', 'ab'])]
    #[TestWith(['{"transaction_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'])]
    #[TestWith(['{"transaction_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}', null])]
    #[TestWith(['{"transaction_id":""}', null])]
    #[TestWith(['{"transaction_id":"a b"}', null])]
    #[TestWith(['{"transaction_id":"é"}', null])]
    #[TestWith(['{"transaction_id":5}', null])]
    #[TestWith(['{"transaction_id":null}', null])]
    #[TestWith(['{"other":"tx-1"}', null])]
    #[TestWith(['["tx-1"]', null])]
    #[TestWith(['"tx-1"', null])]
    #[TestWith(['14:transaction_id4:s7478', null])]
    #[TestWith(['', null])]
    public function testThePayloadNamesItsTransaction(string $payload, ?string $transaction): void
    {
        $row = AuditRow::restore('orders', 1, RowKind::Event, new DateTimeImmutable('2026-12-17 UTC'), 'v1', $payload, AuditRow::GENESIS, str_repeat('a', 64));

        self::assertSame($transaction, Transaction::of($row));
    }

    public function testATransactionIsAnIdentifier(): void
    {
        foreach (['a', '0f3a9c', 'tx.1_a:b-C', str_repeat('a', 64)] as $valid) {
            self::assertTrue(Transaction::isValid($valid));
            Transaction::assert($valid);
        }

        foreach (['', 'a b', "a\n", 'é', 'a/b', str_repeat('a', 65)] as $invalid) {
            self::assertFalse(Transaction::isValid($invalid));

            try {
                Transaction::assert($invalid);
                self::fail($invalid);
            } catch (InvalidValue $invalidValue) {
                self::assertSame(\sprintf('A transaction is 1 to 64 letters, digits, ".", "_", ":" or "-"; "%s" is not.', $invalid), $invalidValue->getMessage());
            }
        }

        self::assertSame('transaction_id', Transaction::FIELD);
    }
}
