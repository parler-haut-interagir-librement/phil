<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderBundle\Application\Modules;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Client;
use Phil\IdentityProviderBundle\Infrastructure\Http\SessionController;
use Phil\IdentityProviderBundle\Infrastructure\Routing\RouteLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

#[CoversClass(RouteLoader::class)]
final class RouteLoaderTest extends TestCase
{
    #[TestWith(['app'])]
    #[TestWith(['app.example'])]
    #[TestWith(['a_b-c.D9'])]
    #[TestWith(['ab'])]
    #[TestWith(['a~b'])]
    #[TestWith(['64'])]
    #[TestWith(['65'])]
    public function testAConsentIsWithdrawnFromEachIdentifierAClientMayHave(string $id): void
    {
        $id = is_numeric($id) ? str_repeat('a', (int) $id) : $id;
        $routes = new RouteLoader(new Modules([Modules::ACCOUNTS, Modules::SESSIONS, Modules::OIDC]))->load('.', RouteLoader::TYPE);
        $matcher = new UrlMatcher($routes, new RequestContext(method: 'POST'));

        if (1 !== preg_match(Client::ID_PATTERN, $id)) {
            $this->expectException(ResourceNotFoundException::class);
            $matcher->match('/account/applications/'.$id.'/withdraw');

            return;
        }

        $route = $matcher->match('/account/applications/'.$id.'/withdraw');
        self::assertSame([$id, [SessionController::class, 'withdrawConsent']], [$route['client'], $route['_controller']]);

        $this->expectException(MethodNotAllowedException::class);
        new UrlMatcher($routes, new RequestContext(method: 'GET'))->match('/account/applications/'.$id.'/withdraw');
    }
}
