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
            Delegation::until('d-1', DelegationKind::Assistant, 'camille', 'front-desk', ['identity.sign-in'], $now, $now->modify('+8 hours'), 'manager', $now),
            ['identity.sign-in'],
            allowWithheldRights: true,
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

    public function testADelegationWithoutTheRightToSignInGivesNoToken(): void
    {
        self::assertFalse($this->portFor(['checkin.scan'])->allows('camille', 'front-desk', new DateTimeImmutable('2026-12-22 10:00:00')));
        self::assertTrue($this->portFor(['checkin.scan', 'identity.sign-in'])->allows('camille', 'front-desk', new DateTimeImmutable('2026-12-22 10:00:00')));
    }

    /**
     * A token has nowhere to carry the context: it would hold everywhere.
     */
    public function testADelegationWithinAContextGivesNoToken(): void
    {
        self::assertFalse($this->portFor(['identity.sign-in'], 'festival-2026')->allows('camille', 'front-desk', new DateTimeImmutable('2026-12-22 10:00:00')));
    }

    public function testTheApplicationNamesTheRightToSignIn(): void
    {
        self::assertTrue($this->portFor(['sso.open'], signInRight: 'sso.open')->allows('camille', 'front-desk', new DateTimeImmutable('2026-12-22 10:00:00')));
        self::assertFalse($this->portFor(['identity.sign-in'], signInRight: 'sso.open')->allows('camille', 'front-desk', new DateTimeImmutable('2026-12-22 10:00:00')));
    }

    /**
     * @param list<string> $rights
     */
    private function portFor(array $rights, ?string $context = null, string $signInRight = DelegatedAccounts::SIGN_IN_RIGHT): AccountDelegations
    {
        $start = new DateTimeImmutable('2026-12-22 09:00:00');
        $accounts = new DelegatedAccounts(new InMemoryDelegationStore(), new InMemoryActingStore());
        $accounts->grant(Delegation::until('d-1', DelegationKind::Assistant, 'camille', 'front-desk', $rights, $start, null, 'manager', $start, $context), $rights, allowWithheldRights: true);

        return new AccountDelegations($accounts, $signInRight);
    }
}
