<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Phil\McpBundle\Infrastructure\Http\RequireAccessToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;
use Symfony\Component\Security\Http\Authorization\InsufficientScopeAccessDeniedHandler;
use Symfony\Component\Security\Http\Authorization\OAuth2ScopeVoter;

#[CoversClass(RequireAccessToken::class)]
final class RequireAccessTokenTest extends TestCase
{
    private const string METADATA = 'https://example.com/.well-known/oauth-protected-resource/mcp/site';

    public function testATokenGrantingTheScopeOfTheServerPasses(): void
    {
        $event = $this->event();
        new RequireAccessToken($this->checker(['mcp', 'events:read']))($event);

        self::assertFalse($event->hasResponse());
    }

    public function testATokenWithoutTheScopeIsRefusedWithInsufficientScope(): void
    {
        $denied = $this->denied(new RequireAccessToken($this->checker(['events:read'])));

        self::assertSame(['OAUTH2_SCOPE(mcp)'], $denied->getAttributes());
        self::assertSame('The MCP server needs an access token granting its scope.', $denied->getMessage());

        // What the firewall of an access token answers with this denial: RFC 6750, section 3.1, with RFC 9728.
        $response = new InsufficientScopeAccessDeniedHandler(null, null, self::METADATA)->handle(Request::create('https://example.com/mcp/site', 'POST'), $denied);
        self::assertSame(Response::HTTP_FORBIDDEN, $response?->getStatusCode());
        self::assertSame('Bearer error="insufficient_scope",error_description="The request requires higher privileges than provided by the access token.",scope="mcp",resource_metadata="'.self::METADATA.'"', $response->headers->get('WWW-Authenticate'));
    }

    public function testTheScopeOfTheServerIsConfigured(): void
    {
        $denied = $this->denied(new RequireAccessToken($this->checker(['mcp']), 'agents'));

        self::assertSame(['OAUTH2_SCOPE(agents)'], $denied->getAttributes());

        $event = $this->event();
        new RequireAccessToken($this->checker(['agents']), 'agents')($event);
        self::assertFalse($event->hasResponse());
    }

    public function testASessionSignedInWithoutAnAccessTokenIsRefused(): void
    {
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken(new InMemoryUser('ana', null), 'main'));

        self::assertSame(['OAUTH2_SCOPE(mcp)'], $this->denied(new RequireAccessToken(new AuthorizationChecker($storage, new AccessDecisionManager([new OAuth2ScopeVoter()]))))->getAttributes());
    }

    public function testNoTokenAtAllIsRefused(): void
    {
        self::assertSame(['OAUTH2_SCOPE(mcp)'], $this->denied(new RequireAccessToken(new AuthorizationChecker(new TokenStorage(), new AccessDecisionManager([new OAuth2ScopeVoter()]))))->getAttributes());
    }

    public function testWithoutSecurityEveryRequestIsRefused(): void
    {
        $event = $this->event();
        new RequireAccessToken(null)($event);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $event->getResponse()?->getStatusCode());
        self::assertSame('Bearer', $event->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testOtherRoutesPreflightsAndSubRequestsPass(): void
    {
        $guard = new RequireAccessToken(null);

        foreach ([$this->event(route: 'app_home'), $this->event(route: null), $this->event('OPTIONS'), $this->event(type: HttpKernelInterface::SUB_REQUEST)] as $event) {
            $guard($event);
            self::assertFalse($event->hasResponse());
        }
    }

    private function denied(RequireAccessToken $guard): AccessDeniedException
    {
        try {
            $guard($this->event());
        } catch (AccessDeniedException $accessDeniedException) {
            return $accessDeniedException;
        }

        self::fail('The request reached the MCP server.');
    }

    /**
     * @param list<string> $scopes
     */
    private function checker(array $scopes): AuthorizationChecker
    {
        $token = new UsernamePasswordToken(new InMemoryUser('01HX7K', null), 'mcp');
        $token->setAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE, $scopes);

        $storage = new TokenStorage();
        $storage->setToken($token);

        return new AuthorizationChecker($storage, new AccessDecisionManager([new OAuth2ScopeVoter()]));
    }

    private function event(string $method = 'POST', ?string $route = '_mcp_endpoint_site', int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $request = Request::create('https://example.com/mcp/site', $method);

        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }

        return new RequestEvent(self::createStub(HttpKernelInterface::class), $request, $type);
    }
}
