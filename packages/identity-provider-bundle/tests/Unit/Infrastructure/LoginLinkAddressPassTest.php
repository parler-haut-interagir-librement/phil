<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\LoginLinkAddressPass;
use Phil\IdentityProviderBundle\Infrastructure\Http\LoginLinkController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

#[CoversClass(LoginLinkAddressPass::class)]
final class LoginLinkAddressPassTest extends TestCase
{
    public function testTheLinksOfTheBundlesRouteAreSignedOverTheAddress(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('plain', new Definition());
        $container->setDefinition('security.authenticator.login_link.bare', new ChildDefinition('security.authenticator.login_link'));

        $elsewhere = $this->firewall($container, 'admin', 'app_check', ['id']);
        $complete = $this->firewall($container, 'complete', LoginLinkController::CHECK, ['email', 'id']);
        $ours = $this->firewall($container, 'main', LoginLinkController::CHECK, ['userIdentifier', 'passwordChangedAt']);
        $damaged = $this->firewall($container, 'damaged', LoginLinkController::CHECK, null);
        $container->setDefinition('security.authenticator.login_link.unsigned', new ChildDefinition('security.authenticator.login_link')->replaceArgument(4, ['check_route' => LoginLinkController::CHECK]));
        $last = $this->firewall($container, 'last', LoginLinkController::CHECK, ['id']);

        new LoginLinkAddressPass()->process($container);

        self::assertSame(['id'], $elsewhere->getArguments()['index_1']);
        self::assertSame(['email', 'id'], $complete->getArguments()['index_1']);
        self::assertSame(['userIdentifier', 'passwordChangedAt', 'email'], $ours->getArguments()['index_1']);
        self::assertNull($damaged->getArguments()['index_1']);
        self::assertSame(['id', 'email'], $last->getArguments()['index_1']);
    }

    /**
     * @param list<string>|null $properties
     */
    private function firewall(ContainerBuilder $container, string $name, string $route, ?array $properties): ChildDefinition
    {
        $container->setDefinition('security.authenticator.login_link.'.$name, new ChildDefinition('security.authenticator.login_link')->replaceArgument(4, ['check_route' => $route]));
        $hasher = new ChildDefinition('security.authenticator.abstract_login_link_signature_hasher')->replaceArgument(1, $properties);
        $container->setDefinition('security.authenticator.login_link_signature_hasher.'.$name, $hasher);

        return $hasher;
    }
}
