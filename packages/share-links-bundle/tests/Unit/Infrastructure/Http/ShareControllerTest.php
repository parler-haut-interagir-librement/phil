<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Http;

use Override;
use Phil\ShareLinks\IssuedLink;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress;
use Phil\ShareLinksBundle\Infrastructure\Http\Pages;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;
use Phil\ShareLinksBundle\Infrastructure\Http\ShareController;
use Phil\ShareLinksBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(ShareController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(LinkAddress::class)]
#[CoversClass(PasswordCookie::class)]
final class ShareControllerTest extends TestCase
{
    private Web $web;

    private ShareController $controller;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
        $this->controller = $this->web->share();
    }

    public function testALinkOpensItsResourceAndCountsTheVisit(): void
    {
        $issued = $this->issue();

        $response = $this->controller->open($this->visit('/s/'.$issued->token), $issued->token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('document/handbook at '.$issued->token, $response->getContent());
        self::assertSame(1, $this->web->links->visits('l-1')->total);
    }

    public function testVisitorsAreToldApartByAddressAndBrowser(): void
    {
        $issued = $this->issue();
        $other = $this->visit('/s/'.$issued->token);
        $other->server->set('REMOTE_ADDR', '198.51.100.7');

        $chrome = $this->visit('/s/'.$issued->token);
        $chrome->headers->set('User-Agent', 'Chrome');

        foreach ([$this->visit('/s/'.$issued->token), $this->visit('/s/'.$issued->token), $other, $chrome] as $request) {
            $this->controller->open($request, $issued->token);
        }

        self::assertSame(4, $this->web->links->visits('l-1')->total);
        self::assertSame(3, $this->web->links->visits('l-1')->unique);
    }

    public function testThePageIsGivenTheLinkAsTheOpeningLeftIt(): void
    {
        $issued = $this->web->links->create('l-1', 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now(), alertThreshold: 1);

        $this->controller->open($this->visit('/s/'.$issued->token), $issued->token);

        self::assertEquals($this->web->clock->now(), $this->web->shared->shown[0]->alertedAt);
    }

    public function testEachLinkCountsItsOwnPasswordTries(): void
    {
        $first = $this->issue(password: 'open sesame');
        $second = $this->issue('l-2', password: 'open sesame');
        $this->controller->open($this->post('/s/'.$first->token, 'guess'), $first->token);
        $this->controller->open($this->post('/s/'.$first->token, 'guess'), $first->token);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->controller->open($this->post('/s/'.$second->token, 'guess'), $second->token)->getStatusCode());
    }

    public function testTheReadablePrefixDecoratesTheAddressOnly(): void
    {
        $issued = $this->issue();
        $address = 'press-kit.'.$issued->token;

        $response = $this->controller->open($this->visit('/s/'.$address), $address);

        self::assertSame('document/handbook at press-kit.'.$issued->token, $response->getContent());
    }

    public function testAnyPrefixOrNoneOpensTheSameLink(): void
    {
        $issued = $this->issue();

        foreach ([$issued->token, 'press-kit.'.$issued->token, 'something-else.'.$issued->token] as $address) {
            self::assertSame(Response::HTTP_OK, $this->controller->open($this->visit('/s/'.$address), $address)->getStatusCode());
        }

        self::assertSame(3, $this->web->links->visits('l-1')->total);
    }

    public function testAPrefixNeverOpensALinkWithoutItsToken(): void
    {
        $issued = $this->issue();
        $other = str_repeat('A', 43);
        $address = 'beta-testers.'.$other;

        $response = $this->controller->open($this->visit('/s/'.$address), $address);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertNotSame($issued->token, $other);
    }

    public function testAPrefixedAddressAsksForThePasswordOfItsLink(): void
    {
        $issued = $this->issue(password: 'open sesame');
        $address = 'press-kit.'.$issued->token;

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->controller->open($this->post('/s/'.$address, 'guess'), $address)->getStatusCode());
        self::assertSame(Response::HTTP_SEE_OTHER, $this->controller->open($this->post('/s/'.$address, 'open sesame'), $address)->getStatusCode());
    }

    public function testAPasswordPostedWithoutItsCsrfTokenIsRefusedBeforeItCounts(): void
    {
        $issued = $this->issue(password: 'open sesame');

        foreach (['', 'forged'] as $csrfToken) {
            $response = $this->controller->open($this->post('/s/'.$issued->token, 'open sesame', csrfToken: $csrfToken), $issued->token);

            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
            self::assertStringContainsString('This form expired.', (string) $response->getContent());
            self::assertStringContainsString('name="_token" value="valid"', (string) $response->getContent());
            self::assertSame([], $response->headers->getCookies());
        }

        // The limiter of the fixture allows two tries: both refusals above left them untouched.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->controller->open($this->post('/s/'.$issued->token, 'guess'), $issued->token)->getStatusCode());
        self::assertSame(Response::HTTP_SEE_OTHER, $this->controller->open($this->post('/s/'.$issued->token, 'open sesame'), $issued->token)->getStatusCode());
    }

    public function testThePasswordFormCarriesItsCsrfToken(): void
    {
        $issued = $this->issue(password: 'open sesame');

        $response = $this->controller->open($this->visit('/s/'.$issued->token), $issued->token);

        self::assertStringContainsString('<input type="hidden" name="_token" value="valid">', (string) $response->getContent());
    }

    public function testAHeadRequestIsNotAVisit(): void
    {
        $issued = $this->issue();

        $response = $this->controller->open(Request::create('/s/'.$issued->token, 'HEAD'), $issued->token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(0, $this->web->links->visits('l-1')->total);
    }

    public function testAResourceBelowOpensWhenTheLinkCoversIt(): void
    {
        $issued = $this->issue(includeDescendants: true);

        $response = $this->controller->open($this->visit('/s/'.$issued->token.'/document/chapter-1'), $issued->token, 'document', 'chapter-1');

        self::assertSame('document/chapter-1 at '.$issued->token, $response->getContent());
    }

    public function testAResourceOutsideTheLinkAnswersAsAnUnknownOne(): void
    {
        $issued = $this->issue();

        $below = $this->controller->open($this->visit('/s/'.$issued->token.'/document/chapter-1'), $issued->token, 'document', 'chapter-1');
        $malformed = $this->controller->open($this->visit('/s/'.$issued->token.'/Document/x'), $issued->token, 'Document', 'x');
        $unknown = $this->controller->open($this->visit('/s/'.str_repeat('a', 43)), str_repeat('a', 43));

        foreach ([$below, $malformed, $unknown] as $response) {
            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
            self::assertStringContainsString('No page is shared at this address.', (string) $response->getContent());
        }

        self::assertSame([], $this->web->shared->shown);
    }

    public function testALinkWhoseSharingIsTurnedOffAnswersAsAnUnknownOne(): void
    {
        $issued = $this->issue();
        $this->web->policy->off = ['document/handbook'];

        $response = $this->controller->open($this->visit('/s/'.$issued->token), $issued->token);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testARevokedOrExpiredLinkIsGone(): void
    {
        $revoked = $this->issue();
        $this->web->links->revoke('l-1', 'owner', $this->web->clock->now());
        $expired = $this->issue('l-2');
        $this->web->clock->modify('+31 days');

        foreach ([$revoked, $expired] as $issued) {
            $response = $this->controller->open($this->visit('/s/'.$issued->token), $issued->token);

            self::assertSame(Response::HTTP_GONE, $response->getStatusCode());
            self::assertStringContainsString('This link no longer works', (string) $response->getContent());
        }
    }

    public function testAProtectedLinkAsksForItsPasswordAtTheSameAddress(): void
    {
        $issued = $this->issue(password: 'open sesame', includeDescendants: true);

        $response = $this->controller->open($this->visit('/s/'.$issued->token.'/document/chapter-1'), $issued->token, 'document', 'chapter-1');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('This page is protected', $html);
        self::assertStringContainsString('action="/s/'.$issued->token.'/document/chapter-1"', $html);
        self::assertStringNotContainsString('role="alert"', $html);
        self::assertStringContainsString('<!DOCTYPE html>', $html);
        self::assertStringNotContainsString('Beta testers', $html);
        self::assertSame(0, $this->web->links->visits('l-1')->total);
    }

    public function testTheRightPasswordIsKeptInACookieAndTheVisitCountedOnTheRedirect(): void
    {
        $issued = $this->issue(password: 'open sesame', includeDescendants: true);
        $address = 'press.'.$issued->token;

        $response = $this->controller->open($this->post('/s/'.$address.'/document/chapter-1', 'open sesame', secure: true), $address, 'document', 'chapter-1');

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/s/'.$address.'/document/chapter-1', $response->headers->get('Location'));
        self::assertSame(0, $this->web->links->visits('l-1')->total);
        $cookie = $this->cookie($response);
        self::assertSame('/s/'.$address, $cookie->getPath());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertSame(0, $cookie->getExpiresTime());

        $next = $this->visit('/s/'.$address);
        $next->cookies->set(PasswordCookie::NAME, (string) $cookie->getValue());

        $opened = $this->controller->open($next, $address);

        self::assertSame('document/handbook at '.$address, $opened->getContent());
        self::assertSame(1, $this->web->links->visits('l-1')->total);
    }

    public function testAWrongPasswordIsSaidAndCounted(): void
    {
        $issued = $this->issue(password: 'open sesame');

        $response = $this->controller->open($this->post('/s/'.$issued->token, 'guess'), $issued->token);
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('<p class="isError" role="alert" id="phil-share-links-error">This is not the password.', $html);
        self::assertStringContainsString('aria-invalid="true" aria-describedby="phil-share-links-error"', $html);
        self::assertSame([], $response->headers->getCookies());
    }

    public function testPastTheLimitThePasswordIsNotEvenChecked(): void
    {
        $issued = $this->issue(password: 'open sesame');
        $this->controller->open($this->post('/s/'.$issued->token, 'guess'), $issued->token);
        $this->controller->open($this->post('/s/'.$issued->token, 'guess'), $issued->token);

        $elsewhere = $this->post('/s/'.$issued->token, 'guess');
        $elsewhere->server->set('REMOTE_ADDR', '198.51.100.7');

        $response = $this->controller->open($this->post('/s/'.$issued->token, 'open sesame'), $issued->token);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertStringContainsString('Too many tries.', (string) $response->getContent());
        self::assertMatchesRegularExpression('/\A[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} GMT\z/', (string) $response->headers->get('Retry-After'));
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->controller->open($elsewhere, $issued->token)->getStatusCode());
    }

    public function testALinkWithoutPasswordSetsNoCookie(): void
    {
        $issued = $this->issue();

        $response = $this->controller->open($this->post('/s/'.$issued->token, 'anything'), $issued->token);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame([], $response->headers->getCookies());
    }

    public function testAPostToARevokedLinkIsGone(): void
    {
        $issued = $this->issue(password: 'open sesame');
        $this->web->links->revoke('l-1', 'owner', $this->web->clock->now());

        self::assertSame(Response::HTTP_GONE, $this->controller->open($this->post('/s/'.$issued->token, 'open sesame'), $issued->token)->getStatusCode());
    }

    private function issue(string $id = 'l-1', ?string $password = null, bool $includeDescendants = false): IssuedLink
    {
        return $this->web->links->create($id, 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now(), password: $password, includeDescendants: $includeDescendants);
    }

    private function visit(string $path): Request
    {
        return Request::create($path, server: ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_USER_AGENT' => 'Firefox']);
    }

    private function post(string $path, string $password, bool $secure = false, string $csrfToken = 'valid'): Request
    {
        return Request::create(($secure ? 'https://docs.example' : '').$path, 'POST', ['password' => $password, '_token' => $csrfToken], server: ['REMOTE_ADDR' => '192.0.2.1']);
    }

    private function cookie(Response $response): Cookie
    {
        $cookies = $response->headers->getCookies();
        self::assertCount(1, $cookies);

        return $cookies[0];
    }

    public function testTheResourceAskedForIsTheLinksOwnByDefault(): void
    {
        $issued = $this->issue();
        $this->controller->open($this->visit('/s/'.$issued->token), $issued->token);

        self::assertEquals(new SharedResource('document', 'handbook'), $this->web->shared->shown[0]->resource);
    }
}
