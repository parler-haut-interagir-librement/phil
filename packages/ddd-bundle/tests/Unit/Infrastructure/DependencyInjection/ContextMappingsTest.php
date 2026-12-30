<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\DependencyInjection;

use Phil\DddBundle\Infrastructure\DependencyInjection\ContextMappings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContextMappings::class)]
final class ContextMappingsTest extends TestCase
{
    private const array ORDERING = ['type' => 'attribute', 'is_bundle' => false, 'dir' => '/src/Ordering/Domain', 'prefix' => 'App\Ordering\Domain'];

    private const array BILLING = ['type' => 'attribute', 'is_bundle' => false, 'dir' => '/src/Billing/Domain', 'prefix' => 'App\Billing\Domain'];

    /**
     * @return iterable<string, array{list<array<string, mixed>>, string, array<string, array<string, mixed>>}>
     */
    public static function managers(): iterable
    {
        $both = ['Billing' => self::BILLING, 'Ordering' => self::ORDERING];
        $legacy = ['mappings' => ['Legacy' => ['prefix' => 'App\Legacy']]];

        yield 'one manager, without a name' => [[['orm' => $legacy]], 'default', $both];
        yield 'one manager, named beside its options' => [[['orm' => $legacy + ['default_entity_manager' => 'main']]], 'main', $both];
        yield 'several managers, the first by default' => [[['orm' => ['entity_managers' => ['shop' => $legacy, 'hub' => null]]]], 'shop', $both];
        yield 'several managers, one named' => [[['orm' => ['entity_managers' => ['shop' => $legacy, 'hub' => $legacy]]], ['orm' => ['default_entity_manager' => 'hub']]], 'hub', $both];
        yield 'the last name wins' => [[['orm' => ['default_entity_manager' => 'shop', 'entity_managers' => ['shop' => $legacy, 'hub' => $legacy]]], ['orm' => ['default_entity_manager' => 'hub']], ['dbal' => []]], 'hub', $both];
        yield 'a finer mapping by attributes' => [[['orm' => ['mappings' => ['Orders' => ['type' => 'attribute', 'prefix' => 'App\Ordering\Domain\Model']]]]], 'default', $both];
        yield 'a mapping switched off' => [[['orm' => ['mappings' => ['Ordering' => false]]]], 'default', $both];
        yield 'a namespace that only starts the same' => [[['orm' => ['mappings' => ['Other' => ['type' => 'xml', 'prefix' => 'App\Ordering\DomainEvents'], 'Orders' => ['type' => 'xml', 'prefix' => 'App\Order']]]]], 'default', $both];
        yield 'a finer mapping in another format' => [[['orm' => ['mappings' => ['Orders' => ['type' => 'xml', 'prefix' => 'App\Ordering\Domain\Model\\']]]]], 'default', ['Billing' => self::BILLING]];
        yield 'a mapping in another format, after others' => [[['dbal' => []], ['orm' => ['mappings' => ['Legacy' => ['prefix' => 'App\Legacy'], 'Orders' => ['type' => 'xml', 'prefix' => 'App\Ordering\Domain']]]]], 'default', ['Billing' => self::BILLING]];
        yield 'a context mapped in another manager' => [[['orm' => ['entity_managers' => ['shop' => $legacy, 'books' => ['mappings' => ['Books' => ['prefix' => '\App\Billing']]]]]]], 'shop', ['Ordering' => self::ORDERING]];
    }

    /**
     * @param list<array<string, mixed>>          $configs
     * @param array<string, array<string, mixed>> $mappings
     */
    #[DataProvider('managers')]
    public function testTheContextsAreMappedInTheDefaultManager(array $configs, string $manager, array $mappings): void
    {
        self::assertSame(
            ['orm' => ['entity_managers' => [$manager => ['mappings' => $mappings]]]],
            $this->configuration($configs),
        );
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, bool}>
     */
    public static function discovery(): iterable
    {
        yield 'an ORM without options' => [[['orm' => null]], true];
        yield 'no mapping' => [[['orm' => ['mappings' => [], 'auto_mapping' => false, 'auto_discover_entities' => null]]], true];
        yield 'a mapping in one of the files' => [[['orm' => ['naming_strategy' => 'x']], ['orm' => ['mappings' => ['Legacy' => null]]]], false];
        yield 'the bundles mapped' => [[['orm' => ['auto_mapping' => true]]], false];
        yield 'the discovery switched off' => [[['orm' => ['auto_discover_entities' => false]]], false];
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    #[DataProvider('discovery')]
    public function testTheDiscoveryOfEntitiesStaysOnWhereItWas(array $configs, bool $kept): void
    {
        $configuration = ['mappings' => ['Billing' => self::BILLING, 'Ordering' => self::ORDERING]];

        self::assertSame(
            ['orm' => ['entity_managers' => ['default' => $configuration + ($kept ? ['auto_discover_entities' => true] : [])]]],
            $this->configuration($configs),
        );
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function nothingToMap(): iterable
    {
        yield 'no configuration' => [[]];
        yield 'no ORM' => [[['dbal' => ['url' => 'sqlite:///:memory:']]]];
        yield 'everything mapped in XML' => [[['orm' => ['mappings' => ['App' => ['type' => 'xml', 'prefix' => 'App']]]]]];
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    #[DataProvider('nothingToMap')]
    public function testNothingIsConfigured(array $configs): void
    {
        self::assertSame([], $this->configuration($configs));
    }

    /**
     * @param list<array<string, mixed>> $configs
     *
     * @return array<string, mixed>
     */
    private function configuration(array $configs): array
    {
        return new ContextMappings($configs)->configuration(['/src/Billing/Domain' => 'Billing', '/src/Ordering/Domain' => 'Ordering'], 'App');
    }
}
