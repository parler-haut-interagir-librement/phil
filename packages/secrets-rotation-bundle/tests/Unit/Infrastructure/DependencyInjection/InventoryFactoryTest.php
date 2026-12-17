<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\DependencyInjection;

use Phil\SecretsRotation\Contract\RewrapProgressInterface;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Generator\RandomBytes;
use Phil\SecretsRotation\Generator\RandomText;
use Phil\SecretsRotation\RetirementKind;
use Phil\SecretsRotationBundle\Infrastructure\DependencyInjection\InventoryFactory;
use Phil\SecretsRotationBundle\Tests\Fixtures\ScriptedTester;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * @phpstan-import-type SecretConfig from InventoryFactory
 */
#[CoversClass(InventoryFactory::class)]
final class InventoryFactoryTest extends TestCase
{
    public function testEachSecretIsDefinedFromItsConfiguration(): void
    {
        $tester = new ScriptedTester();
        $rewrap = new class implements RewrapProgressInterface {
            public function remaining(string $secret, int $version): int
            {
                return 0;
            }
        };
        $services = new ServiceLocator(['app.tester' => static fn (): ScriptedTester => $tester, 'app.rewrap' => static fn (): RewrapProgressInterface => $rewrap]);

        $inventory = InventoryFactory::create([
            'cookies' => $this->secret(retirement: 'after', retirement_window: 'P7D', max_age: 'P30D', propagation: 'PT10M', impact: 'Signed out', placement: true, testers: ['app.tester']),
            'seeds' => $this->secret(retirement: 'after_rewrap', retirement_window: 'P1D', generator: 'text', length: 30, rewrap: 'app.rewrap'),
            'lookups' => $this->secret(retirement: 'forever', length: 48),
            'links' => $this->secret(generator: 'text'),
            'rewrapped' => $this->secret(retirement: 'after_rewrap', rewrap: 'app.rewrap'),
            'unwindowed' => $this->secret(retirement: 'after'),
        ], $services);

        self::assertSame(['cookies', 'seeds', 'lookups', 'links', 'rewrapped', 'unwindowed'], $inventory->names());

        $cookies = $inventory->get('cookies');
        self::assertSame(RetirementKind::After, $cookies->retirement->kind);
        self::assertSame(7, $cookies->retirement->window?->d);
        self::assertSame(30, $cookies->maxAge?->d);
        self::assertSame(10, $cookies->propagation->i);
        self::assertInstanceOf(RandomBytes::class, $cookies->generator);
        self::assertSame(32, \strlen($cookies->generator->generate()));
        self::assertSame('Signed out', $cookies->impact);
        self::assertTrue($cookies->placement);
        self::assertSame([$tester], $cookies->testers);
        self::assertNull($cookies->rewrap);

        $seeds = $inventory->get('seeds');
        self::assertSame(RetirementKind::AfterRewrap, $seeds->retirement->kind);
        self::assertSame(1, $seeds->retirement->window?->d);
        self::assertSame($rewrap, $seeds->rewrap);
        self::assertNull($seeds->maxAge);
        self::assertSame(0, $seeds->propagation->s);
        self::assertInstanceOf(RandomText::class, $seeds->generator);
        self::assertSame(30, \strlen($seeds->generator->generate()));
        self::assertFalse($seeds->placement);

        self::assertSame(RetirementKind::Forever, $inventory->get('lookups')->retirement->kind);
        self::assertSame(48, \strlen($inventory->get('lookups')->generator->generate()));
        self::assertSame(43, \strlen($inventory->get('links')->generator->generate()));
        self::assertSame(0, $inventory->get('rewrapped')->retirement->window?->d);
        self::assertSame(0, $inventory->get('unwindowed')->retirement->window?->d);
        self::assertSame(RetirementKind::Immediately, InventoryFactory::create(['once' => $this->secret()], $services)->get('once')->retirement->kind);
    }

    public function testATesterThatIsNotOneIsRefused(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The service "app.tester" is a '.RewrapProgressInterface::class.'.');

        InventoryFactory::create(
            ['seeds' => $this->secret(retirement: 'after_rewrap', rewrap: 'app.tester')],
            new ServiceLocator(['app.tester' => static fn (): ScriptedTester => new ScriptedTester()]),
        );
    }

    /**
     * @param 'immediately'|'after'|'after_rewrap'|'forever' $retirement
     * @param 'bytes'|'text'                                 $generator
     * @param list<string>                                   $testers
     *
     * @return SecretConfig
     */
    private function secret(
        string $retirement = 'immediately',
        ?string $retirement_window = null,
        ?string $max_age = null,
        ?string $propagation = null,
        string $generator = 'bytes',
        ?int $length = null,
        string $impact = '',
        bool $placement = false,
        array $testers = [],
        ?string $rewrap = null,
    ): array {
        return ['retirement' => $retirement, 'retirement_window' => $retirement_window, 'max_age' => $max_age, 'propagation' => $propagation, 'generator' => $generator, 'length' => $length, 'impact' => $impact, 'placement' => $placement, 'testers' => $testers, 'rewrap' => $rewrap];
    }
}
