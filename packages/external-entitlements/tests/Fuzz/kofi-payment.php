<?php

declare(strict_types=1);

/*
 * Any bytes read as the data field of a Ko-fi webhook: refused with InvalidPayload, ignored as a payment other than a
 * subscription, or read into a membership that the ledger applies twice with nothing to change the second time and
 * whose entitlements end within the month paid.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\InMemoryEntitlementStore;
use Phil\ExternalEntitlements\Kofi\KofiPayment;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Membership;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $membership = KofiPayment::fromJson($input);
    } catch (InvalidPayload) {
        return;
    }

    if (!$membership instanceof Membership) {
        return;
    }

    $now = new DateTimeImmutable('2026-12-10T12:00:00Z');
    $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('ko-fi', ['gold' => ['tier-one']], ['supporter']));
    $ledger->apply($membership, $now);

    if ([] !== $ledger->apply($membership, $now)) {
        throw new LogicException('A membership applied twice changed something the second time.');
    }

    if (!$membership->paidThrough instanceof DateTimeImmutable || [] !== $ledger->features('ko-fi', $membership->memberId, max($now, $membership->paidThrough))) {
        throw new LogicException('A feature holds past the month paid.');
    }
});
