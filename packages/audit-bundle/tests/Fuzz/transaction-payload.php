<?php

declare(strict_types=1);

/*
 * Payloads nobody wrote, read for the transaction they name: the reading never throws nor warns, and a transaction it
 * finds is an identifier that the payload holds under `transaction_id`, as a query by transaction accepts it.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Chain\Transaction;
use Phil\AuditBundle\Domain\Read\AuditQuery;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $row = AuditRow::restore('orders', 1, RowKind::Event, new DateTimeImmutable('2026-12-17 UTC'), 'fuzz', $input, AuditRow::GENESIS, str_repeat('0', 64));
    $transaction = Transaction::of($row);

    if (null === $transaction) {
        return;
    }

    $payload = json_decode($input, true);

    if (!is_array($payload) || ($payload[Transaction::FIELD] ?? null) !== $transaction || !AuditQuery::all()->inTransaction($transaction)->matches($row)) {
        throw new LogicException('A transaction read is not the one the payload holds.');
    }
});
$config->setMaxLen(512);
