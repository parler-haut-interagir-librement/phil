<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/**
 * The configuration of the page, `phil_booking.page`.
 */
final class BookingConfiguration
{
    /** The origin of a site: a scheme and a host, a port if need be, nothing after. */
    private const string ORIGIN = '~\Ahttps?://(?:\*\.)?[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?::\d{1,5})?\z~';

    /**
     * @return ArrayNodeDefinition<null>
     */
    public static function page(): ArrayNodeDefinition
    {
        $page = new TreeBuilder('page')->getRootNode();
        $page
            ->info('The page where visitors book, with the private links, the proposals and the deposits.')
            ->canBeEnabled()
            ->children()
                ->scalarNode('secret')
                    ->info('The secret the signed addresses and the limit derive their keys from; changing it closes every address given out.')
                    ->cannotBeEmpty()
                    ->defaultValue('%kernel.secret%')
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, with the blocks "title" and "content".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilBooking/layout.html.twig')
                ->end()
                ->arrayNode('embed_origins')
                    ->info('The sites that may show the page in a frame, such as "https://example.org"; none but the application itself by default.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $origin): bool => !\is_string($origin) || 1 !== preg_match(self::ORIGIN, $origin))
                            ->thenInvalid('A site that frames the page is an origin, such as "https://example.org", not %s.')
                        ->end()
                    ->end()
                ->end()
                ->integerNode('retention_days')
                    ->info('How many days after its end phil:booking:purge deletes the name, the address and the note of an appointment.')
                    ->min(1)
                    ->max(3650)
                    ->defaultValue(90)
                ->end()
                ->scalarNode('deposits')
                    ->info('The service that takes the deposits, an implementation of AppointmentDeposits.')
                    ->defaultNull()
                ->end()
                ->scalarNode('holder')
                    ->info('The service that knows who is signed in, an implementation of CurrentHolder; nobody by default.')
                    ->defaultNull()
                ->end()
                ->arrayNode('rate_limit')
                    ->info('The bookings one network asks for in a while; "rate_limit: false" turns the limit off.')
                    ->canBeDisabled()
                    ->children()
                        ->integerNode('limit')->info('A team or a school may share one address.')->min(1)->defaultValue(10)->end()
                        ->scalarNode('interval')->cannotBeEmpty()->defaultValue('10 minutes')->end()
                        ->scalarNode('cache_pool')->info('A pool on a shared store: one local to each server is refused in the prod environment.')->cannotBeEmpty()->defaultValue('cache.app')->end()
                        ->booleanNode('single_server')->info('Accepts a pool local to the server in the prod environment, for an application on one server.')->defaultFalse()->end()
                    ->end()
                ->end()
                ->append(self::types())
            ->end();

        return $page;
    }

    /**
     * @return ArrayNodeDefinition<null>
     */
    private static function types(): ArrayNodeDefinition
    {
        $types = new TreeBuilder('types')->getRootNode();
        $types
            ->info('The appointment types that have a page, by the identifier of appointment_types.')
            ->normalizeKeys(false)
            ->useAttributeAsKey('id')
            ->arrayPrototype()
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('label')->info('Its name, or the key of its translation in the domain "messages"; its identifier when left out.')->defaultNull()->end()
                    ->scalarNode('description')->info('A text under its name, or the key of its translation.')->defaultNull()->end()
                    ->stringNode('deposit')->info('What is paid before the appointment is booked, as a decimal of the currency; kept in place of the fees.')->defaultNull()->end()
                    ->scalarNode('currency')->info('The ISO 4217 code of the deposit.')->defaultValue('CAD')->end()
                    ->scalarNode('form')->info('The key of the phil/forms-bundle form whose questions are asked.')->defaultNull()->end()
                    ->booleanNode('private')->info('Whether only a private link or a proposal opens it.')->defaultFalse()->end()
                    ->booleanNode('cancellable')->info('Whether the person who booked may cancel on the page.')->defaultTrue()->end()
                    ->scalarNode('continue_url')->info('Where the confirmation page leads next: an http or https address, or a path.')->defaultNull()->end()
                ->end()
            ->end();

        return $types;
    }
}
