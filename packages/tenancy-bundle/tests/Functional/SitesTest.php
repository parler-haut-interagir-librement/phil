<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Override;
use Phil\TenancyBundle\Application\Shop\ShopContext;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Http\ConfiguredHostTenants;
use Phil\TenancyBundle\Infrastructure\Http\ResolveHostTenant;
use Phil\TenancyBundle\Infrastructure\Mailer\TenantTransports;
use Phil\TenancyBundle\Infrastructure\Security\RememberSignInTenant;
use Phil\TenancyBundle\Infrastructure\Security\TenantRememberMeHandler;
use Phil\TenancyBundle\Infrastructure\Security\TenantRememberMePass;
use Phil\TenancyBundle\Infrastructure\Security\TenantScopedUserProvider;
use Phil\TenancyBundle\Tests\Functional\Sites\SitesKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\Authentication\RememberMe\InMemoryTokenProvider;
use Symfony\Component\Security\Core\Exception\TokenNotFoundException;

/**
 * Shops by domain in one application, through a browser that keeps the session cookie the shops share: each host
 * enters its shop before the firewall, an account signed in on one shop is signed in on the shops linked to it and on
 * no other, and each shop's mail leaves its own way, from the queue's worker too.
 */
#[CoversClass(ResolveHostTenant::class)]
#[CoversClass(ConfiguredHostTenants::class)]
#[CoversClass(TenantScopedUserProvider::class)]
#[CoversClass(RememberSignInTenant::class)]
#[CoversClass(TenantRememberMeHandler::class)]
#[CoversClass(TenantRememberMePass::class)]
#[CoversClass(TenantTransports::class)]
#[CoversClass(ShopContext::class)]
final class SitesTest extends WebTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return SitesKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
    }

    public function testEachHostServesItsShop(): void
    {
        $browser = self::createClient();
        $browser->disableReboot();

        self::assertSame(['account' => null, 'shop' => 'rose'], $this->json($browser, 'rose'));
        self::assertSame(['general', 'rose'], $this->json($browser, 'general', '/catalogues'));
        self::assertSame(['account' => null, 'shop' => null], $this->json($browser, 'elsewhere'));
        $context = self::getContainer()->get(TenantContext::class);
        self::assertInstanceOf(TenantContext::class, $context);
        self::assertNull($context->current());
    }

    public function testAnAccountSignedInOnAShopIsSignedInOnTheShopsLinkedToIt(): void
    {
        $browser = self::createClient();

        self::assertSame(['account' => 'ana', 'shop' => 'rose'], $this->json($browser, 'rose', '/whoami', ['HTTP_X_LOGIN' => 'ana']));
        self::assertSame(['account' => 'ana', 'shop' => 'rose'], $this->json($browser, 'rose'));
        self::assertSame(['account' => 'ana', 'shop' => 'general'], $this->json($browser, 'general'));
        $browser->request('GET', 'http://general.shop.test/account');
        self::assertResponseIsSuccessful();
    }

    public function testAnAccountSignedInOnAShopIsNotSignedInOnAnother(): void
    {
        $browser = self::createClient();
        $this->json($browser, 'rose', '/whoami', ['HTTP_X_LOGIN' => 'ana']);

        $browser->request('GET', 'http://tavern.shop.test/account');
        self::assertResponseStatusCodeSame(401);
        self::assertSame(['account' => null, 'shop' => 'tavern'], $this->json($browser, 'tavern'));
    }

    /**
     * Each firewall context keeps the tenant of its own login: signing in as a customer elsewhere does not carry the
     * account of the administration along.
     */
    public function testALoginOnAnotherFirewallDoesNotMoveTheSessionOfTheFirst(): void
    {
        $browser = self::createClient();
        $this->json($browser, 'rose', '/admin/whoami', ['HTTP_X_LOGIN' => 'ana']);
        $this->json($browser, 'tavern', '/api/whoami', ['HTTP_X_LOGIN' => 'ana']);
        self::assertSame(['account' => 'ana', 'shop' => 'rose'], $this->json($browser, 'rose', '/admin/whoami'));

        $this->json($browser, 'tavern', '/whoami', ['HTTP_X_LOGIN' => 'ana']);
        self::assertSame(['account' => null, 'shop' => 'tavern'], $this->json($browser, 'tavern', '/admin/whoami'));
        self::assertSame(['account' => 'ana', 'shop' => 'tavern'], $this->json($browser, 'tavern'));
    }

    /**
     * A session opened on a host of no tenant — a central domain whose cookie the shops share — is signed in there
     * only: without reachable tenants nor shared sessions, no shop takes it.
     */
    public function testAnAccountSignedInOnNoShopIsSignedInOnNoShop(): void
    {
        $browser = self::createClient();

        self::assertSame(['account' => 'ana', 'shop' => null], $this->json($browser, 'elsewhere', '/whoami', ['HTTP_X_LOGIN' => 'ana']));
        self::assertSame(['account' => 'ana', 'shop' => null], $this->json($browser, 'elsewhere'));
        self::assertSame(['account' => null, 'shop' => 'rose'], $this->json($browser, 'rose'));
    }

    /**
     * The cookie alone, without the session: signed, stored or of the application, it signs in on the shop it was given
     * on and not on another one, whose account of the same identifier may be somebody else.
     */
    #[TestWith(['/whoami', 'REMEMBERME', 'ana'])]
    #[TestWith(['/staff/whoami', 'STAFF', 'bob'])]
    #[TestWith(['/desk/whoami', 'DESK', 'ana'])]
    public function testARememberedAccountIsNotSignedInOnAnotherShop(string $path, string $cookie, string $account): void
    {
        $browser = self::createClient();
        // The stored tokens live in the container.
        $browser->disableReboot();
        $this->json($browser, 'rose', $path, ['HTTP_X_LOGIN' => $account, 'HTTP_X_REMEMBER' => '1']);
        $remembered = $this->onlyCookie($browser, $cookie);

        self::assertSame(['account' => $account, 'shop' => 'rose'], $this->json($browser, 'rose', $path));

        $browser->getCookieJar()->clear();
        $browser->getCookieJar()->set($remembered);
        self::assertSame(['account' => null, 'shop' => 'tavern'], $this->json($browser, 'tavern', $path));
        self::assertNull($browser->getCookieJar()->get($cookie, '/', 'tavern.shop.test'), 'a refused cookie is cleared');
    }

    /**
     * A shop linked to the one the cookie was given on takes it, renews it and opens a session, both still those of the
     * first shop.
     */
    public function testARememberedAccountKeepsTheShopItSignedInOn(): void
    {
        $browser = self::createClient();
        $this->json($browser, 'rose', '/whoami', ['HTTP_X_LOGIN' => 'ana', 'HTTP_X_REMEMBER' => '1']);
        $given = $this->onlyCookie($browser, 'REMEMBERME');

        self::assertSame(['account' => 'ana', 'shop' => 'general'], $this->json($browser, 'general'));
        $session = $browser->getRequest()->getSession();
        self::assertSame('rose', $session->get(RememberSignInTenant::SESSION_KEY_PREFIX.'main'));

        $renewed = $this->onlyCookie($browser, 'REMEMBERME');
        $tenant = static fn (Cookie $cookie): string => explode(':', $cookie->getValue())[4] ?? '';
        self::assertSame('cm9zZQ', $tenant($given));
        self::assertSame('cm9zZQ', $tenant($renewed));
        self::assertSame(['account' => 'ana', 'shop' => 'rose'], $this->json($browser, 'rose'));
    }

    public function testLoggingOutForgetsTheStoredTokenOfTheCookie(): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        $this->json($browser, 'rose', '/staff/whoami', ['HTTP_X_LOGIN' => 'bob', 'HTTP_X_REMEMBER' => '1']);
        $series = explode(':', $this->onlyCookie($browser, 'STAFF')->getValue())[3] ?? '';
        $tokens = self::getContainer()->get('app.remember_me_tokens');
        self::assertInstanceOf(InMemoryTokenProvider::class, $tokens);
        self::assertSame('bob', $tokens->loadTokenBySeries($series)->getUserIdentifier());

        $browser->request('GET', 'http://rose.shop.test/staff/logout');

        $this->expectException(TokenNotFoundException::class);
        $tokens->loadTokenBySeries($series);
    }

    /**
     * Takes the session away: only the cookie that remembers the account is left.
     */
    private function onlyCookie(KernelBrowser $browser, string $name): Cookie
    {
        $cookie = $browser->getCookieJar()->get($name, '/', 'rose.shop.test');
        self::assertInstanceOf(Cookie::class, $cookie);
        $browser->getCookieJar()->clear();
        $browser->getCookieJar()->set($cookie);

        return $cookie;
    }

    public function testEachShopsMailLeavesItsOwnWayFromTheQueue(): void
    {
        // One container for both requests, as a long-running server keeps it: the services are reset between them.
        $browser = self::createClient();
        $browser->disableReboot();

        $tavern = $this->mailFrom($browser, 'tavern');
        self::assertSame('"The Tavern" <mail@platform.test>', $tavern->getFrom()[0]->toString());
        self::assertSame('tavern@mail.test', $tavern->getReplyTo()[0]->toString());

        $rose = $this->mailFrom($browser, 'rose');
        self::assertSame('"Rose" <hello@rose.test>', $rose->getFrom()[0]->toString());
        self::assertSame([], $rose->getReplyTo());
    }

    /**
     * Sends the shop's mail, which waits in the queue with the shop's stamp, then hands it to a worker that acts in no
     * tenant, and returns it as the worker sent it.
     */
    private function mailFrom(KernelBrowser $browser, string $shop): Email
    {
        $browser->request('GET', 'http://'.$shop.'.shop.test/mail');
        self::assertResponseStatusCodeSame(204);
        $bus = self::getContainer()->get('messenger.bus.default');
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        [$envelope] = array_values([...self::getMessengerTransport('async')->getSent()]);
        self::assertInstanceOf(Envelope::class, $envelope);
        // The worker is another process, in no tenant.
        $context = self::getContainer()->get(TenantContext::class);
        self::assertInstanceOf(TenantContext::class, $context);
        $context->leave();

        $bus->dispatch($envelope->with(new ReceivedStamp('async')));

        $message = $envelope->getMessage();
        self::assertInstanceOf(SendEmailMessage::class, $message);
        $email = $message->getMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertFalse($email->getHeaders()->has('X-Transport'));
        self::assertNull($context->current());

        return $email;
    }

    /**
     * @param array<string, string> $server
     *
     * @return array<array-key, mixed>
     */
    private function json(KernelBrowser $browser, string $shop, string $path = '/whoami', array $server = []): array
    {
        $browser->request('GET', 'http://'.$shop.'.shop.test'.$path, server: $server);
        self::assertResponseIsSuccessful();
        $decoded = json_decode((string) $browser->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
