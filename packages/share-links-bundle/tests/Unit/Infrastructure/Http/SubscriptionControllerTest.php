<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Http;

use Override;
use Phil\ShareLinks\IssuedLink;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;
use Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController;
use Phil\ShareLinksBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(SubscriptionController::class)]
final class SubscriptionControllerTest extends TestCase
{
    private Web $web;

    private SubscriptionController $controller;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
        $this->controller = $this->web->subscription();
    }

    public function testTheFormOfASharedPageNamesItsLinkAndCarriesItsCsrfToken(): void
    {
        $issued = $this->issue();

        $response = $this->controller->subscribe(Request::create('/s/'.$issued->token.'/subscribe'), $issued->token);
        $content = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Get an email when “Beta testers” changes.', $content);
        self::assertStringContainsString('<form method="post" action="/s/'.$issued->token.'/subscribe">', $content);
        self::assertStringContainsString('<input type="hidden" name="_token" value="valid">', $content);
        self::assertStringContainsString('name="email"', $content);
        self::assertSame(0, $this->web->links->visits('l-1')->total);
    }

    public function testASubscriptionIsAskedForWithItsCsrfToken(): void
    {
        $issued = $this->issue();
        $address = 'press-kit.'.$issued->token;

        $response = $this->controller->subscribe($this->post('/s/'.$address.'/subscribe', ['email' => ' reader@example.com ']), $address);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('a link to confirm it is on its way', (string) $response->getContent());
        self::assertCount(1, $this->web->mailer->sent);
        $subscription = $this->web->subscriptions->find($this->web->mailer->lastToken());
        self::assertInstanceOf(Subscription::class, $subscription);
        self::assertSame('reader@example.com', $subscription->email);
        self::assertSame('fr', $subscription->locale);
        self::assertSame(SubscriptionStatus::Pending, $subscription->status);
    }

    public function testASubscriptionPostedWithoutItsCsrfTokenIsRefused(): void
    {
        $issued = $this->issue();

        foreach (['', 'forged'] as $csrfToken) {
            $response = $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'reader@example.com'], $csrfToken), $issued->token);

            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
            self::assertStringContainsString('This form expired.', (string) $response->getContent());
        }

        self::assertSame([], $this->web->mailer->sent);
        // Both refusals left the two requests of the limiter untouched.
        $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'reader@example.com']), $issued->token);
        self::assertSame(Response::HTTP_OK, $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'reader@example.com']), $issued->token)->getStatusCode());
    }

    public function testAnAddressThatIsNotOneIsSaid(): void
    {
        $issued = $this->issue();

        $response = $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'not an address']), $issued->token);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('This is not an email address.', (string) $response->getContent());
        self::assertStringContainsString('aria-invalid="true"', (string) $response->getContent());
        self::assertSame([], $this->web->mailer->sent);
    }

    public function testTheRequestsAreLimitedByVisitor(): void
    {
        $issued = $this->issue();
        $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'one@example.com']), $issued->token);
        $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'two@example.com']), $issued->token);

        $response = $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'three@example.com']), $issued->token);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertStringContainsString('Too many requests.', (string) $response->getContent());
        self::assertCount(2, $this->web->mailer->sent);
        self::assertSame(Response::HTTP_OK, $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'four@example.com'], ip: '192.0.2.9'), $issued->token)->getStatusCode());
    }

    public function testTheRequestsAreLimitedByEmailAddressWhateverTheVisitor(): void
    {
        $issued = $this->issue();
        foreach (['192.0.2.1', '192.0.2.2'] as $ip) {
            $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'reader@example.com'], ip: $ip), $issued->token);
        }

        $response = $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => ' READER@example.com '], ip: '192.0.2.3'), $issued->token);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertCount(2, $this->web->mailer->sent);
    }

    public function testEachLinkCountsItsOwnRequests(): void
    {
        $first = $this->issue();
        $second = $this->issue('l-2');
        $this->controller->subscribe($this->post('/s/'.$first->token.'/subscribe', ['email' => 'one@example.com']), $first->token);
        $this->controller->subscribe($this->post('/s/'.$first->token.'/subscribe', ['email' => 'two@example.com']), $first->token);

        self::assertSame(Response::HTTP_OK, $this->controller->subscribe($this->post('/s/'.$second->token.'/subscribe', ['email' => 'one@example.com']), $second->token)->getStatusCode());
    }

    public function testEachLinkCountsItsOwnRequestsForAnEmailAddress(): void
    {
        $first = $this->issue();
        $second = $this->issue('l-2');
        foreach (['192.0.2.1', '192.0.2.2'] as $ip) {
            $this->controller->subscribe($this->post('/s/'.$first->token.'/subscribe', ['email' => 'reader@example.com'], ip: $ip), $first->token);
        }

        self::assertSame(Response::HTTP_OK, $this->controller->subscribe($this->post('/s/'.$second->token.'/subscribe', ['email' => 'reader@example.com'], ip: '192.0.2.3'), $second->token)->getStatusCode());
    }

    public function testAProtectedLinkSendsItsVisitorToItsPasswordFirst(): void
    {
        $issued = $this->issue(password: 'open sesame');
        $address = 'press-kit.'.$issued->token;

        $response = $this->controller->subscribe($this->post('/s/'.$address.'/subscribe', ['email' => 'reader@example.com']), $address);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/s/'.$address, $response->headers->get('Location'));
        self::assertSame([], $this->web->mailer->sent);
    }

    public function testAProtectedLinkOpensItsFormWithThePasswordCookie(): void
    {
        $issued = $this->issue(password: 'open sesame');
        $request = Request::create('/s/'.$issued->token.'/subscribe');
        $request->cookies->set('phil_share_link', (string) $this->web->cookie->seal($issued->link, 'open sesame', '/s/'.$issued->token, false)->getValue());

        self::assertSame(Response::HTTP_OK, $this->controller->subscribe($request, $issued->token)->getStatusCode());
    }

    public function testAProtectedLinkWithAWrongCookieSendsToItsPassword(): void
    {
        $issued = $this->issue(password: 'open sesame');
        $request = Request::create('/s/'.$issued->token.'/subscribe');
        $request->cookies->set('phil_share_link', (string) $this->web->cookie->seal($issued->link, 'guess', '/s/'.$issued->token, false)->getValue());

        self::assertSame(Response::HTTP_SEE_OTHER, $this->controller->subscribe($request, $issued->token)->getStatusCode());
    }

    public function testARevokedLinkTakesNoSubscription(): void
    {
        $issued = $this->issue();
        $this->web->links->revoke('l-1', 'owner', $this->web->clock->now());

        $response = $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'reader@example.com']), $issued->token);

        self::assertSame(Response::HTTP_GONE, $response->getStatusCode());
        self::assertSame([], $this->web->mailer->sent);
    }

    public function testAnUnknownLinkAndOneWhoseSharingIsOffAnswerTheSame404(): void
    {
        $issued = $this->issue();
        $unknown = $this->controller->subscribe(Request::create('/s/x/subscribe'), str_repeat('A', 43));
        $this->web->policy->off = ['document/handbook'];
        $off = $this->controller->subscribe($this->post('/s/'.$issued->token.'/subscribe', ['email' => 'reader@example.com']), $issued->token);

        self::assertSame(Response::HTTP_NOT_FOUND, $unknown->getStatusCode());
        self::assertSame($unknown->getContent(), $off->getContent());
        self::assertSame(Response::HTTP_NOT_FOUND, $off->getStatusCode());
        self::assertSame([], $this->web->mailer->sent);
    }

    public function testFollowingTheLinkOfTheConfirmationOnlyShowsItsButton(): void
    {
        $token = $this->asked();

        $response = $this->controller->confirm(Request::create('/s/subscription/'.$token), $token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<form method="post" action="/s/subscription/'.$token.'">', (string) $response->getContent());
        self::assertStringNotContainsString('name="email"', (string) $response->getContent());
        self::assertSame(SubscriptionStatus::Pending, $this->subscriptionStatus($token));
    }

    public function testTheButtonConfirmsWithItsCsrfToken(): void
    {
        $token = $this->asked();

        $refused = $this->controller->confirm($this->post('/s/subscription/'.$token, [], 'forged'), $token);
        self::assertSame(Response::HTTP_FORBIDDEN, $refused->getStatusCode());
        self::assertSame(SubscriptionStatus::Pending, $this->subscriptionStatus($token));

        $response = $this->controller->confirm($this->post('/s/subscription/'.$token, []), $token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Your subscription is confirmed.', (string) $response->getContent());
        self::assertSame(SubscriptionStatus::Confirmed, $this->subscriptionStatus($token));
        self::assertSame(Response::HTTP_NOT_FOUND, $this->controller->confirm(Request::create('/s/subscription/'.$token), $token)->getStatusCode());
    }

    public function testAnExpiredOrUnknownConfirmationIsNotFound(): void
    {
        $token = $this->asked();
        $this->web->clock->modify('+2 days');

        $expired = $this->controller->confirm($this->post('/s/subscription/'.$token, []), $token);
        $unknown = $this->controller->confirm(Request::create('/s/subscription/x'), str_repeat('A', 43));

        self::assertSame(Response::HTTP_NOT_FOUND, $expired->getStatusCode());
        self::assertStringContainsString('This link does not work any more.', (string) $expired->getContent());
        self::assertSame(Response::HTTP_NOT_FOUND, $unknown->getStatusCode());
        self::assertSame(SubscriptionStatus::Pending, $this->subscriptionStatus($token));
    }

    public function testTheLinkToStopShowsItsButtonFirst(): void
    {
        $token = $this->asked();

        $response = $this->controller->stop(Request::create('/s/subscription/'.$token.'/stop'), $token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<form method="post" action="/s/subscription/'.$token.'/stop">', (string) $response->getContent());
        self::assertSame(SubscriptionStatus::Pending, $this->subscriptionStatus($token));
    }

    public function testTheButtonStopsWithItsCsrfToken(): void
    {
        $token = $this->asked();

        self::assertSame(Response::HTTP_FORBIDDEN, $this->controller->stop($this->post('/s/subscription/'.$token.'/stop', [], ''), $token)->getStatusCode());
        self::assertSame(SubscriptionStatus::Pending, $this->subscriptionStatus($token));

        $response = $this->controller->stop($this->post('/s/subscription/'.$token.'/stop', []), $token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('You will not get any more emails', (string) $response->getContent());
        self::assertSame(SubscriptionStatus::Stopped, $this->subscriptionStatus($token));
        self::assertStringContainsString('You will not get any more emails', (string) $this->controller->stop(Request::create('/s/subscription/'.$token.'/stop'), $token)->getContent());
    }

    public function testAMailboxStopsInOneClickWithoutASession(): void
    {
        $token = $this->asked();

        $response = $this->controller->stop($this->post('/s/subscription/'.$token.'/stop', ['List-Unsubscribe' => 'One-Click'], null), $token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(SubscriptionStatus::Stopped, $this->subscriptionStatus($token));
    }

    public function testAnUnknownSubscriptionCannotBeStopped(): void
    {
        $response = $this->controller->stop($this->post('/s/subscription/x/stop', ['List-Unsubscribe' => 'One-Click'], null), str_repeat('A', 43));

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    private function issue(string $id = 'l-1', ?string $password = null): IssuedLink
    {
        return $this->web->links->create($id, 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now(), password: $password);
    }

    /**
     * A subscription asked for, waiting for its confirmation; the token its emails carry.
     */
    private function asked(): string
    {
        $issued = $this->issue();
        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'en');

        return $this->web->mailer->lastToken();
    }

    private function subscriptionStatus(string $token): SubscriptionStatus
    {
        $subscription = $this->web->subscriptions->find($token);
        self::assertInstanceOf(Subscription::class, $subscription);

        return $subscription->status;
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(string $path, array $fields, ?string $csrfToken = 'valid', string $ip = '192.0.2.1'): Request
    {
        $request = Request::create($path, 'POST', null === $csrfToken ? $fields : [...$fields, '_token' => $csrfToken], server: ['REMOTE_ADDR' => $ip]);
        $request->setLocale('fr');

        return $request;
    }
}
