<?php

declare(strict_types=1);

/*
 * Purge rows whose payload nobody wrote: reading one never throws nor warns, and a payload that reads is written back
 * byte for byte, so that no two payloads retire the same anchors.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Chain\RowKind;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $purge = Purge::fromRow(AuditRow::append(null, 'audit.purges', RowKind::Purge, new DateTimeImmutable('2026-12-12 UTC'), Purge::VERSION, $input));

    if ($purge instanceof Purge && $purge->payload() !== $input) {
        throw new LogicException('A purge row reads as a purge it does not write back.');
    }
});
$config->setMaxLen(1024);
