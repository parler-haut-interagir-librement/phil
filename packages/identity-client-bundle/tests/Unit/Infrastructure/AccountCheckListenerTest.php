<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\IdentityClientBundle\Application\Contract\UserProvisioner;
use Phil\IdentityClientBundle\Application\Identity\VerifiedIdentity;
use Phil\IdentityClientBundle\Infrastructure\Security\AccountCheckListener;
use Phil\IdentityClientBundle\Infrastructure\Security\IdentityUserProvider;
use Phil\IdentityClientBundle\Infrastructure\Security\TokenAttribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;

#[CoversClass(AccountCheckListener::class)]
#[CoversClass(IdentityUserProvider::class)]
final class AccountCheckListenerTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string, bool}>
     */
    public static function sessions(): iterable
    {
        $saml = [TokenAttribute::SAML_IDENTITY_PROVIDER => 'acme', TokenAttribute::SAML_SIGNED_IN_AT => 1];

        yield 'of the OpenID Connect provider' => [[TokenAttribute::SESSION_STARTED_AT => 1], 'subject-1', true];
        yield 'of SAML' => [$saml, 'acme|n-1', true];
        yield 'of SAML, with accounts kept elsewhere' => [$saml, 'ada@example.test', false];
        yield 'of SAML, under a longer key' => [$saml, 'acmex|n-1', false];
        yield 'of SAML, not dated by the bundle' => [[TokenAttribute::SAML_IDENTITY_PROVIDER => 'acme'], 'acme|n-1', false];
        yield 'dated, without identity provider' => [[TokenAttribute::SAML_SIGNED_IN_AT => 1], '|n-1', false];
        yield 'of another authenticator' => [[], 'subject-1', false];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('sessions')]
    public function testAnAccountTheProvisionerNoLongerFindsEndsItsSession(array $attributes, string $subject, bool $ended): void
    {
        $provisioner = $this->provisioner(null);
        $event = $this->event($attributes, $subject, new InMemoryUser($subject, null));

        new AccountCheckListener($provisioner, new IdentityUserProvider($provisioner, 'i', []))($event);

        self::assertSame($ended, $event->isUserChanged());
        self::assertSame($ended ? [$subject] : [], $provisioner->asked);
    }

    public function testAnAccountStillFoundKeepsItsSession(): void
    {
        $provisioner = $this->provisioner(new InMemoryUser('subject-1', null));
        $event = $this->event([TokenAttribute::SESSION_STARTED_AT => 1], 'subject-1', new InMemoryUser('subject-1', null));

        new AccountCheckListener($provisioner, new IdentityUserProvider($provisioner, 'i', []))($event);

        self::assertFalse($event->isUserChanged());
        self::assertSame(['subject-1'], $provisioner->asked);
    }

    public function testTheProvisionerIsNotAskedTwiceForTheUserItJustFound(): void
    {
        $provisioner = $this->provisioner(new InMemoryUser('subject-1', null));
        $users = new IdentityUserProvider($provisioner, 'i', []);
        $refreshed = $users->refreshUser(new InMemoryUser('subject-1', null));

        new AccountCheckListener($provisioner, $users)($this->event([TokenAttribute::SESSION_STARTED_AT => 1], 'subject-1', $refreshed));

        self::assertSame(['subject-1'], $provisioner->asked);
    }

    public function testAUserFoundInAnEarlierRequestIsAskedForAgain(): void
    {
        $provisioner = $this->provisioner(new InMemoryUser('subject-1', null));
        $users = new IdentityUserProvider($provisioner, 'i', []);
        $refreshed = $users->refreshUser(new InMemoryUser('subject-1', null));
        $users->reset();

        self::assertFalse($users->justFound($refreshed));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function event(array $attributes, string $subject, UserInterface $refreshed): CheckRefreshedUserEvent
    {
        return new CheckRefreshedUserEvent(TokenFixture::token($attributes, $subject), new InMemoryUser($subject, null), $refreshed);
    }

    /**
     * @return UserProvisioner&object{asked: list<string>}
     */
    private function provisioner(?UserInterface $account): UserProvisioner
    {
        return new class($account) implements UserProvisioner {
            /** @var list<string> */
            public array $asked = [];

            public function __construct(private readonly ?UserInterface $account)
            {
            }

            #[Override]
            public function provision(VerifiedIdentity $identity): UserInterface
            {
                return new InMemoryUser($identity->subject, null);
            }

            #[Override]
            public function find(string $subject): ?UserInterface
            {
                $this->asked[] = $subject;

                return $this->account;
            }
        };
    }
}
