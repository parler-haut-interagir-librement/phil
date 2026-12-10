<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use Phil\IdentityProviderBundle\Application\Event\IdentityEvent;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Infrastructure\Abuse\AbuseReports;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

#[CoversClass(AbuseReports::class)]
final class AbuseReportsTest extends TestCase
{
    /** @var ArrayObject<int, array{string, ?string, array<string, scalar|null>}> */
    private ArrayObject $reported;

    private AbuseReports $reports;

    protected function setUp(): void
    {
        $this->reported = new ArrayObject();
        $reported = $this->reported;
        $events = new EventDispatcher();
        $events->addListener(AbuseDetected::class, static function (AbuseDetected $abuse) use ($reported): void {
            $reported->append([$abuse->kind, $abuse->route, $abuse->details]);
        });

        $this->reports = new AbuseReports(new AbuseReporter(events: $events), new RequestStack([$this->request('main'), $this->request('sub')]));
    }

    public function testTheEventsOfAbuseAreReportedWithoutTheAccount(): void
    {
        $this->reports->onIdentityEvent(new IdentityEvent(IdentityEventType::SignInFailed, 'account-1', ['failures' => 3]));
        $this->reports->onIdentityEvent(new IdentityEvent(IdentityEventType::SignInFailed, 'account-1'));
        $this->reports->onIdentityEvent(new IdentityEvent(IdentityEventType::AccountLocked, 'account-1', ['until' => 1_700_000_000]));
        $this->reports->onIdentityEvent(new IdentityEvent(IdentityEventType::TokenReuseDetected, 'account-1', ['family' => 'family-1']));

        self::assertSame([
            ['identity_provider.sign_in_failed', 'main', ['failures' => 3]],
            ['identity_provider.sign_in_failed', 'main', ['failures' => null]],
            ['identity_provider.account_locked', 'main', []],
            ['identity_provider.token_reuse', 'main', []],
        ], $this->reported->getArrayCopy());
    }

    public function testTheOtherEventsAreNotReported(): void
    {
        foreach ([IdentityEventType::SessionOpened, IdentityEventType::RiskySignIn, IdentityEventType::AccountRegistered] as $type) {
            $this->reports->onIdentityEvent(new IdentityEvent($type, 'account-1'));
        }

        self::assertCount(0, $this->reported);
    }

    public function testASignInRefusedByTheThrottlingIsReportedWithItsFirewall(): void
    {
        $this->reports->onLoginFailure($this->failure(new TooManyLoginAttemptsAuthenticationException(3)));
        $this->reports->onLoginFailure($this->failure(new BadCredentialsException(), 'admin'));

        self::assertSame([['identity_provider.login_throttled', 'login', ['firewall' => 'main']]], $this->reported->getArrayCopy());
    }

    public function testARefusedRegistrationIsReported(): void
    {
        $this->reports->registrationLimited($this->request('register'));

        self::assertSame([['identity_provider.registration_limited', 'register', []]], $this->reported->getArrayCopy());
    }

    public function testWithoutReporterNothingIsReported(): void
    {
        $reports = new AbuseReports(null, new RequestStack([$this->request('main')]));

        $reports->onIdentityEvent(new IdentityEvent(IdentityEventType::AccountLocked, 'account-1'));
        $reports->onLoginFailure($this->failure(new TooManyLoginAttemptsAuthenticationException(3)));
        $reports->registrationLimited($this->request('register'));

        self::assertCount(0, $this->reported);
    }

    private function failure(AuthenticationException $exception, string $firewall = 'main'): LoginFailureEvent
    {
        return new LoginFailureEvent($exception, self::createStub(AuthenticatorInterface::class), $this->request('login'), null, $firewall);
    }

    private function request(string $route): Request
    {
        $request = Request::create('/');
        $request->attributes->set('_route', $route);

        return $request;
    }
}
