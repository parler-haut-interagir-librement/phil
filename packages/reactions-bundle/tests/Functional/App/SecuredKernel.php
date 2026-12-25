<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Tests\Functional\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Override;
use Phil\ReactionsBundle\Infrastructure\Security\TokenCurrentMember;
use Phil\ReactionsBundle\PhilReactionsBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\UX\LiveComponent\LiveComponentBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * The bundle beside SecurityBundle, registered before it or after it, with `access` left to its default and the member read
 * from the security token.
 */
final class SecuredKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly bool $securityFirst)
    {
        parent::__construct('test', true);
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->base().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->base().'/log';
    }

    private function base(): string
    {
        return sys_get_temp_dir().'/phil-reactions-secured-test/'.hash('xxh128', __DIR__.serialize($this->securityFirst));
    }

    /**
     * @return array<class-string, array<string, bool>>
     */
    private function getBundlesDefinition(): array
    {
        $security = [SecurityBundle::class];
        $others = [DoctrineBundle::class, TwigBundle::class, StimulusBundle::class, TwigComponentBundle::class, LiveComponentBundle::class, PhilUxKitBundle::class, PhilReactionsBundle::class];

        return array_fill_keys([FrameworkBundle::class, ...($this->securityFirst ? [...$security, ...$others] : [...$others, ...$security])], ['all' => true]);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'csrf_protection' => true,
            'router' => ['utf8' => true],
            'validation' => true,
        ]);
        $container->extension('security', [
            'providers' => ['members' => ['memory' => null]],
            'firewalls' => ['main' => ['provider' => 'members']],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'memory' => true], 'orm' => []]);
        $container->extension('phil_reactions', [
            'unicode' => [['code' => 'like', 'emoji' => '👍', 'label' => 'reaction.like']],
            'current_member' => TokenCurrentMember::class,
        ]);
    }

    private function configureRoutes(): void
    {
    }
}
