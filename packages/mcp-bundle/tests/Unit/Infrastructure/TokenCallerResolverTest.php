<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Phil\ApiKeysBundle\Infrastructure\Security\ApiTokenHandler;
use Phil\McpBundle\Infrastructure\Security\TokenCallerResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\AbstractToken;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;

#[CoversClass(TokenCallerResolver::class)]
final class TokenCallerResolverTest extends TestCase
{
    public function testTheApiTokenAndItsScopes(): void
    {
        $caller = new TokenCallerResolver($this->storage(['t1', ['mcp', 7, 'events:read']]))->current();

        self::assertNotNull($caller);
        self::assertSame('api_token:t1', $caller->id);
        self::assertSame(['mcp', 'events:read'], $caller->scopes);
        self::assertSame('ana', $caller->owner);
    }

    public function testAnOAuthAccessTokenActsForItsAccount(): void
    {
        $caller = new TokenCallerResolver($this->oauth('01HX7K', ['mcp', 3, 'events:read']))->current();

        self::assertNotNull($caller);
        self::assertSame('oauth:01HX7K', $caller->id);
        self::assertSame(['mcp', 'events:read'], $caller->scopes);
        self::assertSame('01HX7K', $caller->owner);
        self::assertSame([], new TokenCallerResolver($this->oauth('01HX7K', 'mcp'))->current()?->scopes);
    }

    public function testAnOAuthAccessTokenWithoutAnAccountIsNobody(): void
    {
        $token = new class extends AbstractToken {};
        $token->setAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE, ['mcp']);

        $storage = new TokenStorage();
        $storage->setToken($token);

        self::assertNull(new TokenCallerResolver($storage)->current());
    }

    public function testATokenWithoutScopes(): void
    {
        self::assertSame([], new TokenCallerResolver($this->storage(['t1', null]))->current()?->scopes);
        self::assertSame([], new TokenCallerResolver($this->storage(['t1', 'mcp']))->current()?->scopes);
    }

    public function testAnIdThatIsNotAString(): void
    {
        self::assertNull(new TokenCallerResolver($this->storage([42, ['mcp']]))->current());
    }

    public function testAUserAuthenticatedOtherwiseIsNobody(): void
    {
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken(new InMemoryUser('ana', null), 'main'));

        self::assertNull(new TokenCallerResolver($storage, ['mcp'], 'cli')->current());
    }

    public function testTheConsolesOperatorWithTheLocalScopes(): void
    {
        $caller = new TokenCallerResolver(new TokenStorage(), ['mcp', 'events:read'], 'cli')->current();

        self::assertSame('local', $caller?->id);
        self::assertSame(['mcp', 'events:read'], $caller->scopes);
        self::assertSame('local', new TokenCallerResolver(null, ['mcp'], 'cli')->current()?->id);
    }

    public function testNoLocalScopesNobody(): void
    {
        self::assertNull(new TokenCallerResolver(new TokenStorage(), [], 'cli')->current());
        self::assertNull(new TokenCallerResolver()->current());
    }

    public function testAnUnauthenticatedWebRequestIsNobody(): void
    {
        self::assertNull(new TokenCallerResolver(new TokenStorage(), ['mcp'], 'fpm-fcgi')->current());
        self::assertNull(new TokenCallerResolver($this->storage(null), ['mcp'], 'cli')->current());
    }

    private function oauth(string $account, mixed $scopes): TokenStorage
    {
        $token = new UsernamePasswordToken(new InMemoryUser($account, null), 'mcp');
        $token->setAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE, $scopes);

        $storage = new TokenStorage();
        $storage->setToken($token);

        return $storage;
    }

    /**
     * @param array{mixed, mixed}|null $token the id and the scopes, or an anonymous token
     */
    private function storage(?array $token): TokenStorage
    {
        $storage = new TokenStorage();

        if (null === $token) {
            $storage->setToken(new NullToken());

            return $storage;
        }

        $authenticated = new UsernamePasswordToken(new InMemoryUser('ana', null), 'api');
        $authenticated->setAttribute(ApiTokenHandler::TOKEN_ID_ATTRIBUTE, $token[0]);

        if (null !== $token[1]) {
            $authenticated->setAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE, $token[1]);
        }

        $storage->setToken($authenticated);

        return $storage;
    }
}
