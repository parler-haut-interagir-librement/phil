<?php

declare(strict_types=1);

namespace Phil\ApiContractBundle\Tests\Unit\Infrastructure\Fixture;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A controller whose access check is a method of its own: `mayOrderFor()` grants the accounts in `$granted` and writes
 * down the arguments it got, `denyUnlessAdmin()` throws, `hidden()` is private.
 */
final class AccountOrders
{
    /** @var list<string> */
    public array $granted = ['acme'];

    /** @var list<array<string, mixed>> */
    public array $checks = [];

    public function create(string $account, int $quantity): Response
    {
        return new Response($account.':'.$quantity, Response::HTTP_CREATED);
    }

    public function mayOrderFor(string $account): bool
    {
        $this->checks[] = ['account' => $account];

        return \in_array($account, $this->granted, true);
    }

    public function noOpinion(int $quantity, string $account): void
    {
        $this->checks[] = ['quantity' => $quantity, 'account' => $account];
    }

    public function denyUnlessAdmin(): never
    {
        throw new RuntimeException('Admins only.');
    }
}
