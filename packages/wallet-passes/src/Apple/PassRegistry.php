<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * The passes given, the devices that hold them and how to reach those: the application keeps them in its own tables, and
 * verifies its implementation with `Phil\WalletPasses\Test\PassRegistryContract`.
 */
interface PassRegistry
{
    /**
     * The name of the secret the token of the pass was made with; null for a pass never given.
     */
    public function tokenKey(string $passType, string $serial): ?string;

    /**
     * Registers a device for a pass. A device has one push token: a new one replaces it for all its passes. The same
     * registration, made twice at once, does not fail.
     *
     * @return bool true when the device was not registered for this pass
     */
    public function register(string $device, string $pushToken, string $passType, string $serial): bool;

    /**
     * Removes a registration, or does nothing when there is none.
     */
    public function unregister(string $device, string $passType, string $serial): void;

    /**
     * The passes of a device that changed after a tag, or all of them without a tag or with one the registry does not
     * know. The new tag comes from a counter that only grows, never from a date, and is read before the passes: a change
     * made in between is given twice rather than lost.
     *
     * @return ChangedPasses|null null when nothing changed, or the device is unknown
     */
    public function changedSince(string $device, string $passType, ?string $tag): ?ChangedPasses;

    /**
     * The push token of each device registered for a pass.
     *
     * @return iterable<string>
     */
    public function pushTokens(string $passType, string $serial): iterable;

    /**
     * Forgets the device of a push token Apple no longer knows, with its registrations.
     */
    public function forgetPushToken(string $pushToken): void;
}
