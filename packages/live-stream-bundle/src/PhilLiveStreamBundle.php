<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle;

use Override;
use Phil\LiveStreamBundle\Application\Contract\LiveStatus;
use Phil\LiveStreamBundle\Application\StatusRefresher;
use Phil\LiveStreamBundle\Domain\Service\CaptionSegmenter;
use Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader;
use Phil\LiveStreamBundle\Domain\Service\SimilarQuestions;
use Phil\LiveStreamBundle\Infrastructure\Html\FacadeHtml;
use Phil\LiveStreamBundle\Infrastructure\JsonLd\LiveStreamJsonLd;
use Phil\LiveStreamBundle\Infrastructure\Owncast\OwncastStatus;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Live streams announced, embedded behind a facade and archived, with the questions of their stage.
 *
 * ```yaml
 * phil_live_stream:
 *     similarity_threshold: 90
 *     owncast_timeout: 5
 * ```
 */
final class PhilLiveStreamBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_live_stream';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->integerNode('similarity_threshold')
                    ->info('The score, 50 to 100, from which two questions of the stage are proposed to the moderator together.')
                    ->min(50)
                    ->max(100)
                    ->defaultValue(SimilarQuestions::DEFAULT_THRESHOLD)
                ->end()
                ->floatNode('owncast_timeout')
                    ->info('Seconds to wait for the status of an Owncast server before leaving the stream as it was.')
                    ->min(0.5)
                    ->max(30.0)
                    ->defaultValue(5.0)
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('phil_live_stream.enabled', true === $config['enabled']);

        if (true !== $config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set(SimilarQuestions::class)->args([$config['similarity_threshold']]);
        $services->set(MediaPlaylistReader::class);
        $services->set(CaptionSegmenter::class);
        $services->set(FacadeHtml::class);
        $services->set(LiveStreamJsonLd::class);
        // Resolved only when the application uses the status, which then needs framework.http_client.
        $services->set(OwncastStatus::class)->args([service('http_client'), $config['owncast_timeout']]);
        $services->alias(LiveStatus::class, OwncastStatus::class);
        $services->set(StatusRefresher::class)->args([
            service(LiveStatus::class),
            service('clock'),
            service('event_dispatcher')->nullOnInvalid(),
        ]);
    }
}
