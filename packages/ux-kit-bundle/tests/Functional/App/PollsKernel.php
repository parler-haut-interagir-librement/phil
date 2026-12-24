<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application with a bundle that calls two recipes, `button` and `skip-link`, of which only the button of the
 * subdirectory `ui` is installed; its cache is where the test says, for the container to be built again.
 */
final class PollsKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $kit                 the configuration `phil_ux_kit`
     * @param ?string              $toolkitSubdirectory what the configuration of the UX Toolkit says, null without it
     */
    public function __construct(
        private readonly string $directory,
        private readonly array $kit = [],
        private readonly ?string $toolkitSubdirectory = null,
    ) {
        parent::__construct('test', true);
    }

    private function getBundlesPath(): string
    {
        return __DIR__.'/polls-bundles.php';
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->directory.'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->directory.'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        if (null !== $this->toolkitSubdirectory) {
            $container->parameters()->set('.ux_toolkit.components.subdirectory', $this->toolkitSubdirectory);
        }

        $container->extension('framework', ['secret' => 'test', 'test' => true, 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true]]);
        $container->extension('phil_ux_kit', $this->kit);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->services()->set('logger', RecordingLogger::class)->public();
    }
}
