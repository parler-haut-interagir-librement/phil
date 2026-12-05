<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Exception\UnknownSecret;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\SecretDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Inventory::class)]
#[CoversClass(UnknownSecret::class)]
final class InventoryTest extends TestCase
{
    public function testAnInventoryListsItsSecretsInOrder(): void
    {
        $app = self::definition('app');
        $digits = self::definition('42');
        $inventory = new Inventory($app, $digits);

        self::assertSame(['app', '42'], $inventory->names());
        self::assertTrue($inventory->has('app'));
        self::assertTrue($inventory->has('42'));
        self::assertFalse($inventory->has('other'));
        self::assertSame($app, $inventory->get('app'));
        self::assertSame($digits, $inventory->get('42'));
        self::assertSame([$app, $digits], iterator_to_array($inventory));
        self::assertCount(2, $inventory);
    }

    public function testDefinitionsSpreadByNameAreListedAllTheSame(): void
    {
        $app = self::definition('app');
        $inventory = new Inventory(...['first' => $app]);

        self::assertSame([$app], iterator_to_array($inventory));
        self::assertSame(['app'], $inventory->names());
    }

    public function testAnUndeclaredSecretIsUnknown(): void
    {
        $this->expectException(UnknownSecret::class);
        $this->expectExceptionMessageIs('The inventory declares no secret "other".');

        new Inventory(self::definition('app'))->get('other');
    }

    public function testASecretIsDeclaredOnce(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('The inventory declares secret "app" twice.');

        new Inventory(self::definition('app'), self::definition('app'));
    }

    public function testAnInventoryDeclares256SecretsAtMost(): void
    {
        $definitions = array_map(static fn (int $index): SecretDefinition => self::definition('s'.$index), range(1, 256));

        self::assertCount(256, new Inventory(...$definitions));

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('An inventory declares 256 secrets at most; got 257.');

        new Inventory(...[...$definitions, self::definition('s257')]);
    }

    private static function definition(string $name): SecretDefinition
    {
        return new SecretDefinition($name, RetirementPolicy::immediately());
    }
}
