<?php

declare(strict_types=1);

/*
 * Any bytes read as a Patreon webhook body: refused with InvalidPayload, or read into a membership that the ledger
 * applies twice with nothing to change the second time, and that grants nothing to a supporter
 * who did not pay.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\InMemoryEntitlementStore;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Patreon\PatreonMember;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $membership = PatreonMember::fromJson($input);
    } catch (InvalidPayload) {
        return;
    }

    $now = new DateTimeImmutable('2026-12-10T12:00:00Z');
    $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('patreon', ['1' => ['tier-one']], ['supporter']));
    $ledger->apply($membership, $now);

    if ([] !== $ledger->apply($membership, $now)) {
        throw new LogicException('A membership applied twice changed something the second time.');
    }

    if (!$membership->status->hasPaid() && [] !== $ledger->features('patreon', $membership->memberId, $now)) {
        throw new LogicException('A feature holds for a supporter who did not pay.');
    }
});
