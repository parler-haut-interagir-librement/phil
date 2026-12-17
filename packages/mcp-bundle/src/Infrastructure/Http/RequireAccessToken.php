<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The MCP server as an OAuth 2.1 resource server: a request to an endpoint of symfony/mcp-bundle that no access token
 * granting `access_scope` authenticated is refused before the server reads it. The denial goes to the firewall, whose
 * `access_token` authenticator answers as the MCP authorization specification asks: 401 with the URL of the protected
 * resource metadata (RFC 9728) without a token, 403 `insufficient_scope` with a token lacking the scope. Without
 * Symfony's security, nothing can authenticate a request, and every one is refused.
 *
 * Runs after the firewall (priority 8), on the routes `_mcp_endpoint_<server>`; a CORS preflight passes, as it never
 * carries credentials.
 */
final readonly class RequireAccessToken
{
    public const string ROUTE_PREFIX = '_mcp_endpoint_';

    public const int PRIORITY = 7;

    public function __construct(
        private ?AuthorizationCheckerInterface $authorization,
        private string $accessScope = 'mcp',
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        if (!$event->isMainRequest() || !\is_string($route) || !str_starts_with($route, self::ROUTE_PREFIX) || Request::METHOD_OPTIONS === $request->getMethod()) {
            return;
        }

        if (!$this->authorization instanceof AuthorizationCheckerInterface) {
            $event->setResponse(new Response('', Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']));

            return;
        }

        // The attribute of Symfony's OAuth2ScopeVoter, read from the scopes the access token was granted.
        $attribute = \sprintf('OAUTH2_SCOPE(%s)', $this->accessScope);

        if (!$this->authorization->isGranted($attribute)) {
            $denied = new AccessDeniedException('The MCP server needs an access token granting its scope.');
            $denied->setAttributes([$attribute]);

            throw $denied;
        }
    }
}
