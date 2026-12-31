<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Memory;

use Override;
use Phil\WalletPasses\Apple\ChangedPasses;
use Phil\WalletPasses\Apple\PassRegistry;

/**
 * A registry kept in memory, for tests and examples: it is gone with the process.
 */
final class InMemoryPassRegistry implements PassRegistry
{
    private int $counter = 0;

    /** @var array<string, array{type: string, serial: string, key: string, change: int}> */
    private array $passes = [];

    /** @var array<array-key, string> the push token of each device */
    private array $devices = [];

    /** @var array<array-key, array<string, true>> the passes of each device */
    private array $registrations = [];

    /**
     * Records a pass given, with the name of the secret of its token.
     */
    public function add(string $passType, string $serial, string $tokenKey): void
    {
        $this->passes[$this->id($passType, $serial)] = ['type' => $passType, 'serial' => $serial, 'key' => $tokenKey, 'change' => ++$this->counter];
    }

    /**
     * Records that the content of a pass changed.
     */
    public function markChanged(string $passType, string $serial): void
    {
        $id = $this->id($passType, $serial);

        if (isset($this->passes[$id])) {
            $this->passes[$id]['change'] = ++$this->counter;
        }
    }

    #[Override]
    public function tokenKey(string $passType, string $serial): ?string
    {
        return $this->passes[$this->id($passType, $serial)]['key'] ?? null;
    }

    #[Override]
    public function register(string $device, string $pushToken, string $passType, string $serial): bool
    {
        $id = $this->id($passType, $serial);
        $new = !isset($this->registrations[$device][$id]);
        $this->devices[$device] = $pushToken;
        $this->registrations[$device][$id] = true;

        return $new;
    }

    #[Override]
    public function unregister(string $device, string $passType, string $serial): void
    {
        unset($this->registrations[$device][$this->id($passType, $serial)]);

        if ([] === ($this->registrations[$device] ?? [])) {
            unset($this->registrations[$device], $this->devices[$device]);
        }
    }

    #[Override]
    public function changedSince(string $device, string $passType, ?string $tag): ?ChangedPasses
    {
        $since = 1 === preg_match('/^[0-9]{1,18}$/D', (string) $tag) && (int) $tag <= $this->counter ? (int) $tag : 0;
        $serials = [];

        foreach (array_keys($this->registrations[$device] ?? []) as $id) {
            $pass = $this->passes[$id] ?? null;

            if (null !== $pass && $passType === $pass['type'] && $pass['change'] > $since) {
                $serials[] = $pass['serial'];
            }
        }

        return [] === $serials ? null : new ChangedPasses($serials, (string) $this->counter);
    }

    #[Override]
    public function pushTokens(string $passType, string $serial): iterable
    {
        $id = $this->id($passType, $serial);

        return array_values(array_filter($this->devices, fn (int|string $device): bool => isset($this->registrations[$device][$id]), \ARRAY_FILTER_USE_KEY));
    }

    #[Override]
    public function forgetPushToken(string $pushToken): void
    {
        foreach (array_keys($this->devices, $pushToken, true) as $device) {
            unset($this->devices[$device], $this->registrations[$device]);
        }
    }

    private function id(string $passType, string $serial): string
    {
        return $passType."\n".$serial;
    }
}
