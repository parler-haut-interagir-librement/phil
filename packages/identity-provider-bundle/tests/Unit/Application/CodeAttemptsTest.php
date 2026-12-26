<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application;

use Phil\IdentityProviderBundle\Application\CodeAttempts;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Security\LockoutPolicy;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingMailer;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Account::class)]
#[CoversClass(CodeAttempts::class)]
final class CodeAttemptsTest extends TestCase
{
    public function testPastTheThresholdNoCodeIsReadUntilTheWaitIsOver(): void
    {
        $services = new Services();
        $account = $services->account();
        $mailer = new RecordingMailer();
        $attempts = new CodeAttempts($services->accounts, $services->journal, $services->clock, new LockoutPolicy(3, 60, 3600), $mailer);
        $services->audit->records = [];
        $now = $services->clock->now()->getTimestamp();

        for ($try = 1; $try <= 3; ++$try) {
            self::assertFalse($attempts->attempt($account, static fn (): bool => false));
            // The password, right or new, clears nothing.
            $services->accounts()->recordSignIn($services->accounts->get($account->id()) ?? $account);
        }

        self::assertSame([
            ['identity.second_factor.failed', $account->id(), ['failures' => 1]],
            ['identity.second_factor.failed', $account->id(), ['failures' => 2]],
            ['identity.second_factor.failed', $account->id(), ['failures' => 3]],
            ['identity.second_factor.locked', $account->id(), ['until' => $now + 60]],
        ], $services->audit->records);
        self::assertSame([['codes_locked', $account->id(), '']], $mailer->sent);

        $services->clock->sleep(59);
        self::assertTrue($this->isRefused($attempts, $account));
        $services->clock->sleep(1);
        self::assertFalse($attempts->attempt($account, static fn (): bool => false));
        self::assertCount(1, $mailer->sent, 'a further wait sends no other message');

        $services->clock->sleep(119);
        self::assertTrue($this->isRefused($attempts, $account));
        $services->clock->sleep(1);
        self::assertTrue($attempts->attempt($account, static fn (): bool => true));
        $stored = $services->accounts->get($account->id());
        self::assertSame(0, $stored?->failedCodes());
        self::assertNull($stored->codesLockedUntil());
    }

    public function testTheDefaultWaitStartsAtTheTenthWrongCodeAndNeedsNoMailer(): void
    {
        $services = new Services();
        $account = $services->account();
        $attempts = new CodeAttempts($services->accounts, $services->journal, $services->clock);

        for ($try = 1; $try <= 10; ++$try) {
            self::assertFalse($attempts->attempt($account, static fn (): bool => false));
        }

        self::assertTrue($this->isRefused($attempts, $account));
    }

    public function testACodeIsCountedBeforeItIsChecked(): void
    {
        $services = new Services();
        $account = $services->account();
        $attempts = new CodeAttempts($services->accounts, $services->journal, $services->clock);
        $counted = null;
        $attempts->attempt($account, static function () use ($services, $account, &$counted): bool {
            $counted = $services->accounts->get($account->id())?->failedCodes();

            return true;
        });

        self::assertSame(1, $counted);
    }

    /**
     * @phpstan-impure
     */
    private function isRefused(CodeAttempts $attempts, Account $account): bool
    {
        try {
            $attempts->attempt($account, static fn (): bool => self::fail('No code is read during the wait.'));
        } catch (Refused $refused) {
            return ['code.locked'] === $refused->reasons;
        }

        return false;
    }
}
