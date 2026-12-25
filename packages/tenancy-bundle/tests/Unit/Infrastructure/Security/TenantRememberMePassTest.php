<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Security;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Security\SignInReach;
use Phil\TenancyBundle\Infrastructure\Security\TenantRememberMeHandler;
use Phil\TenancyBundle\Infrastructure\Security\TenantRememberMePass;
use Phil\TenancyBundle\Infrastructure\Security\TenantScopedUserProvider;
use Phil\TenancyBundle\Infrastructure\Security\TenantUserProviders;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Security\Fixture\RecordingRememberMeHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\User\ChainUserProvider;
use Symfony\Component\Security\Core\User\InMemoryUserProvider;
use Symfony\Component\Security\Http\RememberMe\PersistentRememberMeHandler;
use Symfony\Component\Security\Http\RememberMe\SignatureRememberMeHandler;

#[CoversClass(TenantRememberMePass::class)]
final class TenantRememberMePassTest extends TestCase
{
    private const string HANDLER = 'security.authenticator.remember_me_handler.main';

    /**
     * @param class-string $handler
     */
    #[TestWith([SignatureRememberMeHandler::class, 'scoped'])]
    #[TestWith([PersistentRememberMeHandler::class, 'by_tenant'])]
    #[TestWith([SignatureRememberMeHandler::class, 'chain'])]
    #[TestWith([SignatureRememberMeHandler::class, 'nested_chain'])]
    public function testAHandlerWhoseAccountsAreScopedIsWrapped(string $handler, string $provider): void
    {
        $container = $this->container();
        $inner = $container->register(self::HANDLER, $handler)
            ->setArguments(['first', new Reference($provider), new Reference('request_stack'), ['secret' => ['current', 'former']]])
            ->addTag('security.remember_me_handler', ['firewall' => 'main'])
            ->addTag('monolog.logger');

        new TenantRememberMePass()->process($container);

        self::assertSame($inner, $container->getDefinition(TenantRememberMePass::INNER_PREFIX.'main'));
        self::assertSame(['monolog.logger'], array_keys($inner->getTags()));
        $wrapped = $container->getDefinition(self::HANDLER);
        self::assertSame(TenantRememberMeHandler::class, $wrapped->getClass());
        self::assertSame([['firewall' => 'main']], $wrapped->getTag('security.remember_me_handler'));
        self::assertEquals([
            new Reference(TenantRememberMePass::INNER_PREFIX.'main'),
            new Reference(TenantContext::class),
            new Reference(SignInReach::class),
            new Reference('request_stack'),
            'main',
            ['current', 'former'],
        ], $wrapped->getArguments());
    }

    #[TestWith(['members'])]
    #[TestWith(['plain_chain'])]
    #[TestWith(['loop'])]
    #[TestWith(['not_a_provider'])]
    #[TestWith(['missing'])]
    public function testAHandlerWhoseAccountsAreNotScopedIsLeftAlone(string $provider): void
    {
        $container = $this->container();
        $container->register(self::HANDLER, SignatureRememberMeHandler::class)->setArguments(['first', new Reference($provider), new Reference('request_stack'), []]);

        new TenantRememberMePass()->process($container);

        self::assertSame(SignatureRememberMeHandler::class, $container->getDefinition(self::HANDLER)->getClass());
    }

    /**
     * Nothing tells which accounts a handler of the application remembers, nor its secret.
     */
    public function testAHandlerOfTheApplicationIsWrappedAsSoonAsAProviderIsScoped(): void
    {
        $container = $this->container();
        $container->register(self::HANDLER, RecordingRememberMeHandler::class);

        new TenantRememberMePass()->process($container);

        self::assertSame(['%kernel.secret%'], $container->getDefinition(self::HANDLER)->getArgument(5));

        $container = $this->container();
        $container->removeDefinition('scoped');
        $container->removeDefinition('by_tenant');
        $container->register(self::HANDLER, RecordingRememberMeHandler::class);

        new TenantRememberMePass()->process($container);

        self::assertSame(RecordingRememberMeHandler::class, $container->getDefinition(self::HANDLER)->getClass());
    }

    /**
     * `remember_me.service` may name a service built on a handler of Symfony, whose options hold no secret.
     */
    public function testAHandlerOfSymfonyWithoutASecretSignsWithTheKernels(): void
    {
        $container = $this->container();
        $container->register(self::HANDLER, SignatureRememberMeHandler::class)->setArguments(['first', new Reference('scoped'), new Reference('request_stack'), []]);

        new TenantRememberMePass()->process($container);

        self::assertSame(['%kernel.secret%'], $container->getDefinition(self::HANDLER)->getArgument(5));
    }

    public function testWithoutScopedAuthenticationNothingIsWrapped(): void
    {
        $container = $this->container();
        $container->removeDefinition(SignInReach::class);
        $container->register(self::HANDLER, RecordingRememberMeHandler::class);

        new TenantRememberMePass()->process($container);

        self::assertSame(RecordingRememberMeHandler::class, $container->getDefinition(self::HANDLER)->getClass());
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        // The first firewall remembers nobody.
        $container->setParameter('security.firewalls', ['api', 'main']);
        $container->register(SignInReach::class, SignInReach::class);
        $container->register('members', InMemoryUserProvider::class)->setArguments([['ana' => []]]);
        $container->register('scoped', TenantScopedUserProvider::class);
        $container->register('by_tenant', TenantUserProviders::class);
        $container->register('chain', ChainUserProvider::class)->setArguments([new IteratorArgument([new Reference('scoped'), new Reference('members')])]);
        $container->register('nested_chain', ChainUserProvider::class)->setArguments([[new Reference('members'), new Reference('chain')], 'last']);
        $container->register('plain_chain', ChainUserProvider::class)->setArguments([new IteratorArgument([new Reference('members')])]);
        $container->register('loop', ChainUserProvider::class)->setArguments([new IteratorArgument([new Reference('loop')])]);
        $container->register('not_a_provider', stdClass::class)->setArguments([new Reference('scoped')]);

        return $container;
    }
}
