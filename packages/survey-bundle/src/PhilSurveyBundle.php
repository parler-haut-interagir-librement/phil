<?php

declare(strict_types=1);

namespace Phil\SurveyBundle;

use Override;
use Phil\RateLimit\RateLimitGuard;
use Phil\SurveyBundle\Infrastructure\DependencyInjection\CsrfProtectionPass;
use Phil\SurveyBundle\Infrastructure\DependencyInjection\RespondentPass;
use Phil\SurveyBundle\Infrastructure\DependencyInjection\SurveyServices;
use Phil\SurveyBundle\Infrastructure\Http\SurveyGuard;
use Phil\SurveyBundle\Infrastructure\Scheduler\SurveySchedule;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Questionnaires with sections and conditional logic, on phil/forms-bundle, phil/form-logic and phil/poll: ranking and
 * matrix questions, endings and profiles chosen by the logic, redirects to allowed origins only, cross quotas kept by
 * atomic counters, anonymous responses by default, results withheld below a minimum, a retention per questionnaire,
 * templates and a JSON exchange format.
 *
 * ```yaml
 * phil_survey:
 *     redirect_origins: ['https://example.org']
 * ```
 */
final class PhilSurveyBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_survey';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new CsrfProtectionPass());
        $container->addCompilerPass(new RespondentPass());
        $container->addCompilerPass(new RateLimitGuard());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('connection')->info('The Doctrine connection of the tables.')->cannotBeEmpty()->defaultValue('default')->end()
                ->scalarNode('secret')->info('The key of the digests that mark participations, 16 bytes or more.')->cannotBeEmpty()->defaultValue('%kernel.secret%')->end()
                ->arrayNode('redirect_origins')->info('The origins an ending may redirect to, such as "https://example.org"; none by default.')->scalarPrototype()->end()->end()
                ->booleanNode('allow_localhost')->info('Whether "localhost" is a host of a redirect, for development and tests.')->defaultFalse()->end()
                ->scalarNode('respondent')->info('The service giving the signed-in member, a CurrentSubject of phil/forms-bundle; the member of Symfony Security when null.')->defaultNull()->end()
                ->scalarNode('sessions')->info('The FeedbackSessions service that gives the start and end of each session; no session open when null.')->defaultNull()->end()
                ->booleanNode('pages')->info('Whether the bundle registers its pages, with Twig.')->defaultTrue()->end()
                ->arrayNode('rate_limit')
                    ->info('The responses one network may send to one questionnaire in a while; "rate_limit: false" turns the limit off.')
                    ->canBeDisabled()
                    ->children()
                        ->integerNode('limit')->info('A class or a conference may share one address.')->min(1)->defaultValue(60)->end()
                        ->scalarNode('interval')->cannotBeEmpty()->defaultValue('10 minutes')->end()
                        ->scalarNode('cache_pool')->info('A pool on a shared store: one local to each server is refused in the prod environment.')->cannotBeEmpty()->defaultValue('cache.app')->end()
                        ->booleanNode('single_server')->info('Accepts a pool local to the server in the prod environment, for an application on one server.')->defaultFalse()->end()
                    ->end()
                ->end()
                ->arrayNode('schedule')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->info('Whether the schedule "phil_survey" purges the responses past their retention every day, with Symfony Scheduler.')->defaultTrue()->end()
                        ->scalarNode('at')->info('The time of the purge, HH:MM.')->defaultValue('03:45')->end()
                        ->scalarNode('timezone')->defaultValue('UTC')->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // A stateful schedule that sends only the last missed run after a stop; the application's own
        // `scheduler.schedules` passes over these defaults.
        if ($builder->hasExtension('scheduler')) {
            $builder->prependExtensionConfig('scheduler', ['schedules' => [SurveySchedule::NAME => ['stateful' => true, 'process_only_last_missed_run' => true]]]);
        }

        if ($builder->hasExtension('framework')) {
            $container->extension('framework', ['csrf_protection' => ['stateless_token_ids' => [SurveyGuard::TOKEN_ID]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{connection: string, secret: string, redirect_origins: list<string>, allow_localhost: bool, respondent: ?string, sessions: ?string, pages: bool, rate_limit: array{enabled: bool, limit: int, interval: string, cache_pool: string, single_server: bool}, schedule: array{enabled: bool, at: string, timezone: string}} $config */
        SurveyServices::register($builder, $config);
    }
}
