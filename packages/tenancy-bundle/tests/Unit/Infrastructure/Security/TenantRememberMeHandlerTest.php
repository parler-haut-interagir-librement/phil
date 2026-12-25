<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Security;

use LogicException;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Security\ConfiguredAccountSharing;
use Phil\TenancyBundle\Infrastructure\Security\SignInReach;
use Phil\TenancyBundle\Infrastructure\Security\TenantRememberMeHandler;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Security\Fixture\RecordingRememberMeHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;
use Symfony\Component\Security\Http\RememberMe\ResponseListener;

/**
 * `rose` and `fair` share their accounts, `fair` and `tavern` too, but not `rose` and `tavern`.
 */
#[CoversClass(TenantRememberMeHandler::class)]
#[CoversClass(SignInReach::class)]
final class TenantRememberMeHandlerTest extends TestCase
{
    private Request $request;

    private RecordingRememberMeHandler $inner;

    #[Override]
    protected function setUp(): void
    {
        $this->newRequest();
    }

    #[TestWith(['rose'])]
    #[TestWith(['a:reference with "everything" é'])]
    #[TestWith([null])]
    public function testACookieIsTakenWhereItWasGiven(?string $tenant): void
    {
        $given = $this->given($tenant);
        self::assertStringStartsWith('series:token:', $given->getValue());

        $user = $this->handler($tenant)->consumeRememberMeCookie($given);

        self::assertSame('ana', $user->getUserIdentifier());
        self::assertSame(['series:token'], $this->inner->consumed, 'the inner handler reads what it wrote');
        self::assertSame($tenant ?? false, $this->request->attributes->get(TenantRememberMeHandler::ORIGIN_ATTRIBUTE_PREFIX.'main'));
        self::assertFalse($this->request->attributes->has(ResponseListener::COOKIE_ATTR_NAME), 'not renewed, not written');
    }

    #[TestWith(['rose', 'tavern'])]
    #[TestWith(['rose', null])]
    #[TestWith([null, 'rose'])]
    public function testACookieIsRefusedElsewhereBeforeItsAccountIsLoaded(?string $given, ?string $visited): void
    {
        $this->assertRefused($this->given($given), $visited, 'The cookie was given on another tenant.');
    }

    /**
     * A renewed cookie stays the one of the first tenant: `fair` does not carry an account of `rose` to `tavern`.
     */
    public function testARenewedCookieKeepsItsTenant(): void
    {
        $given = $this->given('rose');
        $this->inner->renews = true;
        $this->handler('fair')->consumeRememberMeCookie($given);
        $renewed = $this->written();

        self::assertStringStartsWith('series:renewed:', $renewed->getValue());
        self::assertSame('rose', $this->request->attributes->get(TenantRememberMeHandler::ORIGIN_ATTRIBUTE_PREFIX.'main'));

        $this->newRequest();
        $this->assertRefused($renewed, 'tavern', 'The cookie was given on another tenant.');
        self::assertSame('ana', $this->handler('rose')->consumeRememberMeCookie($renewed)->getUserIdentifier());
    }

    /**
     * @param callable(RememberMeDetails, RememberMeDetails): RememberMeDetails $forge
     */
    #[DataProvider('provideAForgedCookieIsRefusedCases')]
    public function testAForgedCookieIsRefused(callable $forge): void
    {
        $forged = $forge($this->given('tavern'), $this->given('rose', 'bob'));

        $this->assertRefused($forged, 'rose', 'The cookie names no tenant, or its signature is invalid.');
    }

    /**
     * @return iterable<string, array{callable(RememberMeDetails, RememberMeDetails): RememberMeDetails}>
     */
    public static function provideAForgedCookieIsRefusedCases(): iterable
    {
        $end = static fn (RememberMeDetails $details): string => implode(':', \array_slice(explode(':', $details->getValue()), 2));

        yield 'a cookie of an earlier version' => [static fn (RememberMeDetails $cookie): RememberMeDetails => $cookie->withValue('series:token')];
        yield 'a value without a delimiter' => [static fn (RememberMeDetails $cookie): RememberMeDetails => $cookie->withValue('hash')];
        yield 'another tenant' => [static fn (RememberMeDetails $cookie): RememberMeDetails => $cookie->withValue(str_replace(':dGF2ZXJu:', ':cm9zZQ:', $cookie->getValue()))];
        yield 'the end of the cookie of another account' => [static fn (RememberMeDetails $cookie, RememberMeDetails $other): RememberMeDetails => $cookie->withValue('series:token:'.$end($other))];
        yield 'another value' => [static fn (RememberMeDetails $cookie, RememberMeDetails $other): RememberMeDetails => new RememberMeDetails('bob', $other->getExpires(), 'series:other:'.$end($other))];
        yield 'another expiry' => [static fn (RememberMeDetails $cookie, RememberMeDetails $other): RememberMeDetails => new RememberMeDetails('bob', $other->getExpires() + 1, $other->getValue())];
        yield 'a signature cut short' => [static fn (RememberMeDetails $cookie, RememberMeDetails $other): RememberMeDetails => $other->withValue(substr($other->getValue(), 0, -1))];
    }

    /**
     * The first secret signs, all of them verify: a cookie of the former one is taken, then renewed under the new one.
     */
    public function testTheSecretRotates(): void
    {
        $given = $this->given('rose', secrets: ['former']);
        $this->inner->renews = true;
        $this->handler('rose', ['current', 'former'])->consumeRememberMeCookie($given);
        $renewed = $this->written();

        $this->newRequest();
        $this->assertRefused($renewed, 'rose', 'The cookie names no tenant, or its signature is invalid.', ['former']);
        self::assertSame('ana', $this->handler('rose', ['current'])->consumeRememberMeCookie($renewed)->getUserIdentifier());
    }

    /**
     * Two firewalls may write a cookie in one request; the response sends every cookie of the list.
     */
    public function testNoUnsignedCookieIsLeftForTheResponse(): void
    {
        $other = new Cookie('OTHER', 'untouched');
        $this->request->attributes->set(ResponseListener::COOKIES_ATTR_NAME, [$other]);

        $this->handler('rose')->createRememberMeCookie($this->inner->user());

        $cookie = $this->request->attributes->get(ResponseListener::COOKIE_ATTR_NAME);
        self::assertInstanceOf(Cookie::class, $cookie);
        self::assertSame('REMEMBERME', $cookie->getName());
        self::assertSame([$other, $cookie], $this->request->attributes->get(ResponseListener::COOKIES_ATTR_NAME));
    }

    /**
     * The signature computed apart from the code: a change of its format would sign everyone out.
     */
    public function testTheFormatOfTheCookieIsStable(): void
    {
        self::assertSame('series:token:cm9zZQ:vd7VeGC9dCIBEf07Gok_R_6ihinWTWAFiuVfRQPykzo', $this->given('rose')->getValue());
    }

    public function testTheCookieAnotherFirewallWroteIsLeftAsItIs(): void
    {
        $given = $this->given('rose');
        $other = new Cookie('OTHER', new RememberMeDetails('bob', 2_000_000_000, 'series:token')->toString());
        $this->request->attributes->set(ResponseListener::COOKIE_ATTR_NAME, $other);

        $this->handler('rose')->consumeRememberMeCookie($given);

        self::assertSame($other, $this->request->attributes->get(ResponseListener::COOKIE_ATTR_NAME));
    }

    public function testACookieIsReadOutsideOfARequest(): void
    {
        $given = $this->given('rose');

        self::assertSame('ana', $this->handler('rose', requests: new RequestStack())->consumeRememberMeCookie($given)->getUserIdentifier());
    }

    public function testClearingTheCookieIsLeftToTheInnerHandler(): void
    {
        $this->handler('rose')->clearRememberMeCookie();

        $cookie = $this->request->attributes->get(ResponseListener::COOKIE_ATTR_NAME);
        self::assertInstanceOf(Cookie::class, $cookie);
        self::assertNull($cookie->getValue());
    }

    /**
     * @param list<string> $secrets
     */
    #[TestWith([[]])]
    #[TestWith([['current', '']])]
    public function testAnEmptySecretIsRefused(array $secrets): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The "remember me" cookie of the firewall "main" is signed for its tenant: its secret cannot be empty.');

        $this->handler('rose', $secrets);
    }

    /**
     * @param list<string> $secrets
     */
    private function assertRefused(RememberMeDetails $cookie, ?string $visited, string $message, array $secrets = ['secret']): void
    {
        try {
            $this->handler($visited, $secrets)->consumeRememberMeCookie($cookie);
        } catch (AuthenticationException $authenticationException) {
            self::assertSame($message, $authenticationException->getMessage());
            self::assertSame([], $this->inner->consumed);

            return;
        }

        self::fail('The cookie must be refused.');
    }

    /**
     * The cookie a login on a tenant gives, read back as the next request does.
     *
     * @param list<string> $secrets
     */
    private function given(?string $tenant, string $account = 'ana', array $secrets = ['secret']): RememberMeDetails
    {
        $this->newRequest($account);
        $this->handler($tenant, $secrets)->createRememberMeCookie($this->inner->user());
        $given = $this->written();
        $this->newRequest();

        return $given;
    }

    private function written(): RememberMeDetails
    {
        $cookie = $this->request->attributes->get(ResponseListener::COOKIE_ATTR_NAME);
        self::assertInstanceOf(Cookie::class, $cookie);

        return RememberMeDetails::fromRawCookie((string) $cookie->getValue());
    }

    private function newRequest(string $account = 'ana'): void
    {
        $this->request = Request::create('/');
        $this->inner = new RecordingRememberMeHandler(new RequestStack([$this->request]), $account);
    }

    /**
     * @param list<string> $secrets
     */
    private function handler(?string $tenant, array $secrets = ['secret'], ?RequestStack $requests = null): TenantRememberMeHandler
    {
        $context = new TenantContext();

        if (null !== $tenant) {
            $context->enter(TenantId::fromString($tenant));
        }

        return new TenantRememberMeHandler($this->inner, $context, new SignInReach($context, new ConfiguredAccountSharing([['rose', 'fair'], ['fair', 'tavern']])), $requests ?? new RequestStack([$this->request]), 'main', $secrets);
    }
}
