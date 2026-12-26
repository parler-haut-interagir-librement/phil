<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use Override;
use Phil\IdentityProviderBundle\Application\SecondFactors;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Totp\Totp;
use Phil\IdentityProviderBundle\Infrastructure\Security\SecondFactorListener;
use Phil\IdentityProviderBundle\Infrastructure\Security\SessionListener;
use Phil\IdentityProviderBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * A firewall that also signs in by a remember-me cookie and by HTTP Basic, which need no session of an earlier request.
 */
#[CoversClass(SecondFactorListener::class)]
#[CoversClass(SessionListener::class)]
final class SignInWithoutSessionTest extends FunctionalTestCase
{
    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(firewall: [
            'http_basic' => null,
            'remember_me' => ['secret' => 'a-secret-of-the-tests', 'always_remember_me' => true, 'signature_properties' => ['password', 'sessionGeneration']],
        ]);
    }

    public function testARememberMeCookieAloneLeadsToTheSecondStep(): void
    {
        $this->accountWithTotp();
        $this->signIn();
        $cookie = $this->rememberMe();

        foreach (['/account', '/oidc/authorize'] as $path) {
            $this->client->getCookieJar()->clear();
            $this->client->getCookieJar()->set($cookie);
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/two-factor');
        }

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Confirm it is you');
    }

    public function testHttpBasicAloneLeadsToTheSecondStep(): void
    {
        $this->accountWithTotp();
        $this->client->request('GET', '/account', server: ['PHP_AUTH_USER' => 'ada@example.com', 'PHP_AUTH_PW' => self::PASSWORD]);

        self::assertResponseRedirects('/two-factor');
    }

    public function testAnAccountWithoutApplicationIsStillRemembered(): void
    {
        $this->account();
        $this->signIn();
        $cookie = $this->rememberMe();
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($cookie);
        $this->client->request('GET', '/account');

        self::assertResponseIsSuccessful();
    }

    public function testClosingASessionFromAnotherDeviceForgetsTheDevice(): void
    {
        $account = $this->account();
        $this->signIn();
        $cookie = $this->rememberMe();
        $sessions = $this->service(Sessions::class);
        $sessions->close($account, $sessions->openFor($account)[0]->id());

        $this->client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');
        self::assertNull($this->client->getCookieJar()->get('REMEMBERME'), 'the cookie goes with the session');
        $this->client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');

        $this->client->getCookieJar()->set($cookie);
        $this->client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login', message: 'a copy of the cookie signs in no more');
    }

    public function testSigningOutLeavesTheOtherDevicesRemembered(): void
    {
        $this->account();
        $this->signIn();
        $cookie = $this->rememberMe();
        $this->client->getCookieJar()->clear();
        $this->signIn();
        $this->client->request('GET', '/logout');
        $this->client->getCookieJar()->set($cookie);
        $this->client->request('GET', '/account');

        self::assertResponseIsSuccessful();
    }

    private function accountWithTotp(): Account
    {
        $account = $this->account();
        $factors = $this->service(SecondFactors::class);
        $factors->confirm($account, Totp::fromBase32($factors->enroll($account)['secret'])->at(time()));

        return $account;
    }

    private function rememberMe(): Cookie
    {
        $cookie = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertInstanceOf(Cookie::class, $cookie);

        return $cookie;
    }
}
