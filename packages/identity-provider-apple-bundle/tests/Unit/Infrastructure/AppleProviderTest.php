<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Infrastructure\Federation\AppleProvider;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\SignInHarness;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(AppleProvider::class)]
final class AppleProviderTest extends TestCase
{
    public function testTheProviderIsApple(): void
    {
        $provider = $this->provider(new SignInHarness());

        self::assertSame('apple', $provider->name());
        self::assertSame('Apple', $provider->label());
    }

    public function testTheStartSendsThePersonToAppleWithABrowserCookie(): void
    {
        $harness = new SignInHarness();
        $start = $this->provider($harness)->start(Request::create('/login/with/apple'), SignInHarness::CALLBACK);
        $response = $start->response;

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringStartsWith('https://appleid.apple.com/auth/authorize?response_type=code&response_mode=form_post&', $response->getTargetUrl());
        self::assertStringContainsString('&state='.$start->state.'&', $response->getTargetUrl());
        $cookies = $response->headers->getCookies();
        self::assertCount(1, $cookies);
        $cookie = $cookies[0];
        self::assertSame('__Host-phil_idp_apple', $cookie->getName());
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', (string) $cookie->getValue());
        self::assertSame(FakeApple::NOW + 600, $cookie->getExpiresTime());
        self::assertSame('/', $cookie->getPath());
        self::assertNull($cookie->getDomain());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertFalse($cookie->isRaw());
        self::assertSame(Cookie::SAMESITE_NONE, $cookie->getSameSite());
    }

    public function testTheCookieTheBrowserHoldsIsKept(): void
    {
        $harness = new SignInHarness();
        $request = Request::create('/login/with/apple', cookies: [AppleProvider::COOKIE => str_repeat('c', 43)]);

        self::assertSame(str_repeat('c', 43), $this->provider($harness)->start($request, SignInHarness::CALLBACK)->response->headers->getCookies()[0]->getValue());
    }

    public function testAppleUnreachableRefusesTheStart(): void
    {
        $harness = new SignInHarness();
        $harness->apple->answers[FakeApple::DISCOVERY] = FakeApple::json('{}', 500);

        $this->expectExceptionObject(Refused::because('external.failed'));
        $this->provider($harness)->start(Request::create('/login/with/apple'), SignInHarness::CALLBACK);
    }

    public function testTheFinishReadsTheFieldsApplePostsWithTheCookie(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $request = Request::create(SignInHarness::CALLBACK, 'POST', ['state' => $answer['state'], 'code' => 'c', 'user' => '{"name":{"firstName":"Ada"}}'], [AppleProvider::COOKIE => $answer['browser']]);

        self::assertSame($answer['state'], $this->provider($harness)->state($request));
        $identity = $this->provider($harness)->finish($request, SignInHarness::CALLBACK);

        self::assertSame(FakeApple::SUBJECT, $identity->subject);
        self::assertSame('Ada', $identity->displayName);
    }

    public function testTheQueryIsNotRead(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $request = Request::create(SignInHarness::CALLBACK.'?state='.$answer['state'].'&code=c', 'GET', cookies: [AppleProvider::COOKIE => $answer['browser']]);
        self::assertNull($this->provider($harness)->state($request));
        self::assertNull($this->provider($harness)->state(Request::create(SignInHarness::CALLBACK, 'POST', ['state' => ['a']])));

        $this->expectExceptionObject(Refused::because('external.failed'));
        $this->provider($harness)->finish($request, SignInHarness::CALLBACK);
    }

    public function testAnAnswerWithoutTheCookieIsRefused(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $request = Request::create(SignInHarness::CALLBACK, 'POST', ['state' => $answer['state'], 'code' => 'c'], [AppleProvider::COOKIE => '']);

        try {
            $this->provider($harness)->finish($request, SignInHarness::CALLBACK);
            self::fail('The answer was accepted.');
        } catch (Refused) {
            self::assertSame('A sign-in with Apple was refused: the answer came back to another browser.', $harness->logger->records[0]['message']);
        }
    }

    private function provider(SignInHarness $harness): AppleProvider
    {
        return new AppleProvider($harness->signIn, new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID), $harness->clock);
    }
}
