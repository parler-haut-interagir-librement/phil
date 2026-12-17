<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * Moves the rights that 0.1 kept under the address wholly in lowercase to the address as the shop received it, the key
 * of `Email::normalize()` since 0.2.0.
 *
 * Only the shop knows the case of an address: the rights of a key are matched to the addresses of their orders. A key
 * whose orders give two addresses, such as `Zoe@example.org` and `zoe@example.org`, is shared by two mailboxes: none of
 * its rights moves, and the plan lists it. The download pages and the requests for free products stay under their key:
 * a buyer whose rights moved asks for their page again.
 */
final readonly class KeyMigration
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Reads every right keyed in lowercase and decides where it goes; changes nothing.
     *
     * @param Closure(string): ?string $addressOf the address the shop received for an order, null when it gives none
     */
    public function plan(Closure $addressOf): KeyPlan
    {
        /** @var array<string, list<string>> $addresses */
        $addresses = [];
        /** @var array<string, list<array{string, string, string}>> $moves */
        $moves = [];
        /** @var array<string, ?string> $orders */
        $orders = [];
        $unknown = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, email, order_ref FROM '.DownloadTables::ENTITLEMENTS.' ORDER BY email, id') as $row) {
            [$id, $key, $order] = [$this->text($row, 'id'), $this->text($row, 'email'), $this->text($row, 'order_ref')];

            // A capital in the key: written since 0.2.0, already the address as the shop received it.
            if ($key !== mb_strtolower($key)) {
                continue;
            }

            $address = \array_key_exists($order, $orders) ? $orders[$order] : $orders[$order] = $this->normalized($addressOf($order));

            if (null === $address || mb_strtolower($address) !== $key) {
                $unknown[$order] = $order;

                continue;
            }

            $addresses[$key][] = $address;

            if ($address !== $key) {
                $moves[$key][] = [$id, $key, $address];
            }
        }

        $planned = [];
        $shared = [];

        foreach ($addresses as $key => $mailboxes) {
            $mailboxes = array_unique($mailboxes);

            if (\count($mailboxes) > 1) {
                sort($mailboxes);
                $shared[$key] = $mailboxes;

                continue;
            }

            $planned = [...$planned, ...$moves[$key] ?? []];
        }

        return new KeyPlan($planned, $shared, array_values($unknown));
    }

    /**
     * Moves the rights of the plan, in one transaction; a right whose key changed since the plan stays.
     *
     * @return int how many rights moved
     */
    public function apply(KeyPlan $plan): int
    {
        return $this->connection->transactional(static function (Connection $connection) use ($plan): int {
            $moved = 0;

            foreach ($plan->moves as [$id, $key, $address]) {
                if (0 < $connection->executeStatement('UPDATE '.DownloadTables::ENTITLEMENTS.' SET email = ? WHERE id = ? AND email = ?', [$address, $id, $key])) {
                    ++$moved;
                }
            }

            return $moved;
        });
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : throw InvalidDownload::because(\sprintf('The column %s of a right is not text.', $column));
    }

    private function normalized(?string $address): ?string
    {
        try {
            return null === $address ? null : Email::normalize($address);
        } catch (InvalidDownload) {
            return null;
        }
    }
}
