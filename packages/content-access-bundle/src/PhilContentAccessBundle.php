<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle;

use Override;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Infrastructure\DependencyInjection\ContentAccessServices;
use Phil\ContentAccessBundle\Infrastructure\Twig\ContentAccessExtension;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlements;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlementsPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Attribute\AsTwigFunction;

/**
 * Content access on phil/content-access in a Symfony application: the viewer from Symfony Security, the sources of
 * grants the application tags, joined and read once per person and request, the application's facts and condition
 * types, a voter, Twig functions, the 404 of a hidden content and the cache headers of a decision, a command that checks
 * stored policies, and the features of phil/commerce-subscription-bundle as grants when it is there.
 *
 * ```yaml
 * phil_content_access:
 *     cut_type: access-cut
 *     reserved_selector: .reserved
 * ```
 */
final class PhilContentAccessBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_content_access';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        if (class_exists(FeatureAccess::class)) {
            $container->addCompilerPass(new SubscriptionEntitlementsPass());
        }
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('cut_type')
                    ->info('The type of the block of a UJO document after which the content is reserved.')
                    ->cannotBeEmpty()
                    ->defaultValue(PreviewCut::DEFAULT_TYPE)
                    ->validate()
                        ->ifTrue(static fn (mixed $type): bool => !\is_string($type) || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $type))
                        ->thenInvalid('The type of the cut block is a letter, then letters, digits, "_" or "-", 64 bytes at most; %s is not.')
                    ->end()
                ->end()
                ->scalarNode('reserved_selector')
                    ->info('The CSS selector of the element holding the reserved part, named in the schema.org properties.')
                    ->cannotBeEmpty()
                    ->defaultValue('.reserved')
                    ->validate()
                        ->ifTrue(static fn (mixed $selector): bool => !\is_string($selector) || \strlen($selector) > 255 || 1 === preg_match('/[\x00-\x1F\x7F<]/', $selector))
                        ->thenInvalid('The selector of the reserved part holds 255 bytes at most, no control character and no "<"; %s does not.')
                    ->end()
                ->end()
                ->integerNode('max_policy_bytes')
                    ->info('The largest policy in its JSON form the reader and the command accept.')
                    ->min(1024)->max(1048576)
                    ->defaultValue(65536)
                ->end()
                ->integerNode('grants_per_request')
                    ->info('How many people the grants of are kept for the length of a request, the oldest read forgotten first.')
                    ->min(1)->max(100000)
                    ->defaultValue(256)
                ->end()
                ->booleanNode('subscriptions')
                    ->info('Whether the features of phil/commerce-subscription-bundle are grants, when that bundle is enabled.')
                    ->defaultTrue()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{cut_type: string, reserved_selector: string, max_policy_bytes: int, grants_per_request: int, subscriptions: bool} $config */
        ContentAccessServices::register($builder, $config);

        if (class_exists(AsTwigFunction::class)) {
            // TwigBundle turns a class of #[AsTwigFunction] methods into an extension, and the service into its runtime.
            $builder->register(ContentAccessExtension::class, ContentAccessExtension::class)
                ->setArguments([new Reference(ContentAccess::class)])
                ->addTag('twig.attribute_extension')
                ->addTag('twig.runtime');
        }

        if ($config['subscriptions'] && class_exists(FeatureAccess::class)) {
            $builder->register(SubscriptionEntitlements::class, SubscriptionEntitlements::class)
                ->setArguments([new Reference(FeatureAccess::class), new Reference('clock')])
                ->addTag(ContentAccessServices::ENTITLEMENTS_TAG);
        }
    }
}
