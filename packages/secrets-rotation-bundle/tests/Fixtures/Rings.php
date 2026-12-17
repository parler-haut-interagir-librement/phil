<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Fixtures;

use DateInterval;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\InMemoryKeyRingStore;
use Symfony\Component\Clock\MockClock;

/**
 * Three secrets in memory, on a clock the test moves: `cookies` rotates every 30 days and keeps its previous key 7 days,
 * `payments` waits for its new key to be placed, `tested` is checked by a tester the test scripts.
 */
final class Rings
{
    public readonly MockClock $clock;

    public readonly InMemoryKeyRingStore $store;

    public readonly Inventory $inventory;

    public readonly Rotator $rotator;

    public readonly ScriptedTester $tester;

    public function __construct()
    {
        $this->clock = new MockClock('2026-12-01 00:00:00');
        $this->store = new InMemoryKeyRingStore();
        $this->tester = new ScriptedTester();
        $this->inventory = new Inventory(
            new SecretDefinition('cookies', RetirementPolicy::after(new DateInterval('P7D')), maxAge: new DateInterval('P30D')),
            new SecretDefinition('payments', RetirementPolicy::immediately(), placement: true),
            new SecretDefinition('tested', RetirementPolicy::immediately(), testers: [$this->tester]),
        );
        $this->rotator = new Rotator($this->inventory, $this->store, $this->clock);
    }

    /**
     * Whether the text shows a material of a ring the store holds, raw, in hexadecimal or in base64.
     */
    public function leaks(string $text): bool
    {
        foreach ($this->inventory->names() as $secret) {
            foreach ($this->store->load($secret)?->keys() ?? [] as $key) {
                $material = $key->material();

                foreach ([$material, bin2hex($material), sodium_bin2base64($material, \SODIUM_BASE64_VARIANT_ORIGINAL), sodium_bin2base64($material, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)] as $form) {
                    if (str_contains($text, $form)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
