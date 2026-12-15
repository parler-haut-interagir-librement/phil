<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderBundle\Infrastructure\Http\LoginLinkController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Pages;
use Phil\IdentityProviderBundle\Infrastructure\Security\LoginLinkIntentListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(LoginLinkIntentListener::class)]
final class LoginLinkIntentListenerTest extends TestCase
{
    public function testThePostOfALinkNeedsTheTokenOfItsPage(): void
    {
        $listener = $this->listener();

        foreach ([['_token' => 'of the page'], []] as $body) {
            $listener->onRequest($this->event('GET', 'phil_identity_provider_login_link_check', $body));
            $listener->onRequest($this->event('POST', 'another_route', $body));
        }

        $listener->onRequest($this->event('POST', LoginLinkController::CHECK, ['_token' => 'of the page']));

        foreach ([[], ['_token' => 'of another page']] as $body) {
            try {
                $listener->onRequest($this->event('POST', LoginLinkController::CHECK, $body));
                self::fail('A link posted without the token of its page.');
            } catch (AccessDeniedHttpException) {
            }
        }

        self::assertGreaterThan(8, LoginLinkIntentListener::PRIORITY, 'Before the firewall.');
        self::assertLessThan(32, LoginLinkIntentListener::PRIORITY, 'After the router.');
    }

    private function listener(): LoginLinkIntentListener
    {
        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => LoginLinkController::CSRF_ID === $token->getId() && 'of the page' === $token->getValue());

        return new LoginLinkIntentListener(new Pages(new Environment(new ArrayLoader()), new TokenStorage(), self::createStub(AuthorizationCheckerInterface::class), $csrf, self::createStub(UrlGeneratorInterface::class), 'layout', 'step_up'));
    }

    /**
     * @param array<string, string> $body
     */
    private function event(string $method, string $route, array $body): RequestEvent
    {
        $request = Request::create('/login/link/check', $method, $body);
        $request->attributes->set('_route', $route);

        return new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
