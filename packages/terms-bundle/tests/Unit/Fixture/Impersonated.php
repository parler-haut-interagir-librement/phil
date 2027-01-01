<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Unit\Fixture;

use Phil\TermsBundle\Infrastructure\Security\Impersonation;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The member 42, signed in by themselves or played by an administrator.
 */
final class Impersonated
{
    public static function active(): Impersonation
    {
        $administrator = new UsernamePasswordToken(new InMemoryUser('1', null), 'main');
        $tokens = new TokenStorage();
        $tokens->setToken(new SwitchUserToken(new InMemoryUser('42', null), 'main', [], $administrator));

        return new Impersonation($tokens);
    }

    public static function inactive(): Impersonation
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('42', null), 'main'));

        return new Impersonation($tokens);
    }
}
