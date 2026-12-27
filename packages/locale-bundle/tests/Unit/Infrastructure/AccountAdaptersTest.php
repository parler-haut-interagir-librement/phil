<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Infrastructure;

use Phil\LocaleBundle\Infrastructure\Privacy\LocalePrivacy;
use Phil\LocaleBundle\Infrastructure\Security\TokenCurrentAccount;
use Phil\LocaleBundle\Tests\Unit\Fixture\MemoryAccounts;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(LocalePrivacy::class)]
#[CoversClass(TokenCurrentAccount::class)]
final class AccountAdaptersTest extends TestCase
{
    /**
     * Reading the tracked storage makes the page private: only the page of an account is.
     */
    public function testOnlyAnAccountIsReadFromTheTrackedStorage(): void
    {
        $tracked = $this->createMock(TokenStorageInterface::class);
        $tracked->expects($this->once())->method('getToken')->willReturn(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));
        $untracked = new TokenStorage();
        $account = new TokenCurrentAccount($untracked, $tracked);

        self::assertNull($account->identifier());
        $untracked->setToken(new NullToken());
        self::assertNull($account->identifier());
        $untracked->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));
        self::assertSame('ada', $account->identifier());

        self::assertNull(new TokenCurrentAccount($untracked, new TokenStorage())->identifier());
    }

    public function testAnAccessRequestAndAnErasure(): void
    {
        $accounts = new MemoryAccounts(kept: ['ada' => 'fr', 'bob' => 'en']);
        $privacy = new LocalePrivacy($accounts);
        $ada = DataSubject::fromString('ada');

        self::assertSame('locale', $privacy->module()->value);
        self::assertSame(['language' => 'fr'], $privacy->export($ada));

        foreach ([1, 2] as $time) {
            self::assertEquals(ErasureReport::of('locale', ['phil_locale_account' => ErasureEffect::Deleted]), $privacy->erase($ada), (string) $time);
        }

        self::assertSame([], $privacy->export($ada));
        self::assertSame(['bob' => 'en'], $accounts->kept);
    }
}
