<?php

declare(strict_types=1);

namespace App\Wallet;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Phil\WalletPasses\Apple\ChangedPasses;
use Phil\WalletPasses\Apple\PassRegistry;
use Psr\Clock\ClockInterface;

/**
 * The passes given and the devices that hold them, on MySQL, MariaDB or PostgreSQL. Call it outside a transaction: a
 * registration that meets another one is made again.
 */
final readonly class DbalPassRegistry implements PassRegistry
{
    private const int ATTEMPTS = 3;

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Records a pass before it is given, with the name of the secret of its token: `AuthenticationTokens::currentKey()`.
     */
    public function add(string $passType, string $serial, string $tokenKey): void
    {
        $this->connection->transactional(fn (): int|string => $this->connection->insert('wallet_pass', [
            'pass_type' => $passType,
            'serial' => $serial,
            'token_key' => $tokenKey,
            'change_number' => $this->nextNumber(),
            'changed_at' => $this->now(),
        ]));
    }

    /**
     * Records that what the pass shows has changed. Notify the devices after.
     */
    public function markChanged(string $passType, string $serial): void
    {
        $this->connection->transactional(fn (): int|string => $this->connection->update(
            'wallet_pass',
            ['change_number' => $this->nextNumber(), 'changed_at' => $this->now()],
            ['pass_type' => $passType, 'serial' => $serial],
        ));
    }

    public function changedAt(string $passType, string $serial): ?DateTimeImmutable
    {
        $changedAt = $this->connection->fetchOne('SELECT changed_at FROM wallet_pass WHERE pass_type = ? AND serial = ?', [$passType, $serial]);

        return \is_string($changedAt) ? new DateTimeImmutable($changedAt, new DateTimeZone('UTC')) : null;
    }

    public function tokenKey(string $passType, string $serial): ?string
    {
        $key = $this->connection->fetchOne('SELECT token_key FROM wallet_pass WHERE pass_type = ? AND serial = ?', [$passType, $serial]);

        return \is_string($key) ? $key : null;
    }

    public function register(string $device, string $pushToken, string $passType, string $serial): bool
    {
        for ($attempt = 1;; ++$attempt) {
            try {
                return $this->connection->transactional(fn (): bool => $this->registerOnce($device, $pushToken, $passType, $serial));
            } catch (RetryableException|UniqueConstraintViolationException $exception) {
                if (self::ATTEMPTS === $attempt) {
                    throw $exception;
                }
            }
        }
    }

    public function unregister(string $device, string $passType, string $serial): void
    {
        $this->connection->transactional(function () use ($device, $passType, $serial): void {
            $this->lockedPushToken($device);
            $this->connection->delete('wallet_registration', ['device' => $device, 'pass_type' => $passType, 'serial' => $serial]);

            if (false === $this->connection->fetchOne('SELECT 1 FROM wallet_registration WHERE device = ?', [$device])) {
                $this->connection->delete('wallet_device', ['device' => $device]);
            }
        });
    }

    public function changedSince(string $device, string $passType, ?string $tag): ?ChangedPasses
    {
        // Read before the passes: a change made in between is given twice rather than lost.
        $last = $this->lastNumber();
        $since = 1 === preg_match('/^[0-9]{1,18}$/D', (string) $tag) && (int) $tag <= $last ? (int) $tag : 0;
        $serials = $this->connection->fetchFirstColumn(
            'SELECT r.serial FROM wallet_registration r INNER JOIN wallet_pass p ON p.pass_type = r.pass_type AND p.serial = r.serial WHERE r.device = ? AND r.pass_type = ? AND p.change_number > ? ORDER BY p.change_number',
            [$device, $passType, $since],
        );
        $serials = array_values(array_filter($serials, is_string(...)));

        return [] === $serials ? null : new ChangedPasses($serials, (string) $last);
    }

    public function pushTokens(string $passType, string $serial): iterable
    {
        $tokens = $this->connection->fetchFirstColumn(
            'SELECT d.push_token FROM wallet_registration r INNER JOIN wallet_device d ON d.device = r.device WHERE r.pass_type = ? AND r.serial = ?',
            [$passType, $serial],
        );

        return array_values(array_filter($tokens, is_string(...)));
    }

    public function forgetPushToken(string $pushToken): void
    {
        $this->connection->delete('wallet_device', ['push_token' => $pushToken]);
    }

    private function registerOnce(string $device, string $pushToken, string $passType, string $serial): bool
    {
        $known = $this->lockedPushToken($device);

        if (null === $known) {
            $this->connection->insert('wallet_device', ['device' => $device, 'push_token' => $pushToken]);
        } elseif ($known !== $pushToken) {
            $this->connection->update('wallet_device', ['push_token' => $pushToken], ['device' => $device]);
        }

        $registration = ['device' => $device, 'pass_type' => $passType, 'serial' => $serial];

        if (false !== $this->connection->fetchOne('SELECT 1 FROM wallet_registration WHERE device = ? AND pass_type = ? AND serial = ?', array_values($registration))) {
            return false;
        }

        $this->connection->insert('wallet_registration', $registration);

        return true;
    }

    private function lockedPushToken(string $device): ?string
    {
        $token = $this->connection->fetchOne('SELECT push_token FROM wallet_device WHERE device = ? FOR UPDATE', [$device]);

        return \is_string($token) ? $token : null;
    }

    /**
     * The row stays locked until the transaction ends: no number is seen before the smaller ones.
     */
    private function nextNumber(): int
    {
        $this->connection->executeStatement('UPDATE wallet_counter SET number = number + 1');

        return $this->lastNumber();
    }

    private function lastNumber(): int
    {
        $number = $this->connection->fetchOne('SELECT number FROM wallet_counter');

        return is_numeric($number) ? (int) $number : 0;
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
