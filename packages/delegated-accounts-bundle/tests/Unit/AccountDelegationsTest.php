<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use Phil\DelegatedAccounts\InMemoryActingStore;
use Phil\DelegatedAccounts\InMemoryDelegationStore;
use Phil\DelegatedAccountsBundle\Infrastructure\IdentityProvider\AccountDelegations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountDelegations::class)]
final class AccountDelegationsTest extends TestCase
{
    public function testThePortAnswersFromTheDelegations(): void
    {
        $accounts = new DelegatedAccounts(new InMemoryDelegationStore(), new InMemoryActingStore());
        $now = new DateTimeImmutable('2026-12-22 09:00:00');
        $accounts->grant(
            Delegation::until('d-1', DelegationKind::Assistant, 'camille', 'front-desk', ['tickets.sell'], $now, $now->modify('+8 hours'), 'manager', $now),
            ['tickets.sell'],
        );
        $accounts->switchTo('session-1', 'camille', 'front-desk', $now);

        $port = new AccountDelegations($accounts);

        self::assertSame(['front-desk'], $port->actingFor('camille', 'session-1'));
        self::assertSame([], $port->actingFor('alex', 'session-1'));
        self::assertSame([], $port->actingFor('camille', null));
        self::assertTrue($port->allows('camille', 'front-desk', $now));
        self::assertFalse($port->allows('camille', 'front-desk', $now->modify('+8 hours')));
        self::assertFalse($port->allows('front-desk', 'camille', $now));
    }
}
