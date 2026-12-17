<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\DependencyInjection;

use DateInterval;
use Phil\SecretsRotation\Contract\KeyTesterInterface;
use Phil\SecretsRotation\Contract\RewrapProgressInterface;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Generator\GeneratorInterface;
use Phil\SecretsRotation\Generator\RandomBytes;
use Phil\SecretsRotation\Generator\RandomText;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\SecretDefinition;
use Psr\Container\ContainerInterface;

/**
 * The inventory of the `secrets` configuration, built when first used: the definitions check their own bounds, and the
 * testers and rewrap progress are services of the application, found in a locator of the ids the configuration names.
 *
 * @phpstan-type SecretConfig array{
 *     retirement: 'immediately'|'after'|'after_rewrap'|'forever',
 *     retirement_window: ?string,
 *     max_age: ?string,
 *     propagation: ?string,
 *     generator: 'bytes'|'text',
 *     length: ?int,
 *     impact: string,
 *     placement: bool,
 *     testers: list<string>,
 *     rewrap: ?string,
 * }
 */
final readonly class InventoryFactory
{
    /**
     * @param array<string, SecretConfig> $secrets by name
     *
     * @throws InvalidConfiguration when a definition is out of its bounds, or a service is not what it must be
     */
    public static function create(array $secrets, ContainerInterface $services): Inventory
    {
        $definitions = [];

        foreach ($secrets as $name => $secret) {
            $definitions[] = new SecretDefinition(
                $name,
                self::retirement($secret['retirement'], $secret['retirement_window']),
                self::interval($secret['max_age']),
                self::interval($secret['propagation']),
                self::generator($secret['generator'], $secret['length']),
                $secret['impact'],
                $secret['placement'],
                array_map(static fn (string $id): KeyTesterInterface => self::service($services, $id, KeyTesterInterface::class), $secret['testers']),
                null === $secret['rewrap'] ? null : self::service($services, $secret['rewrap'], RewrapProgressInterface::class),
            );
        }

        return new Inventory(...$definitions);
    }

    /**
     * @param 'immediately'|'after'|'after_rewrap'|'forever' $kind
     */
    private static function retirement(string $kind, ?string $window): RetirementPolicy
    {
        return match ($kind) {
            'immediately' => RetirementPolicy::immediately(),
            'after' => RetirementPolicy::after(self::interval($window) ?? new DateInterval('PT0S')),
            'after_rewrap' => RetirementPolicy::afterRewrap(self::interval($window)),
            'forever' => RetirementPolicy::forever(),
        };
    }

    /**
     * @param 'bytes'|'text' $kind
     */
    private static function generator(string $kind, ?int $length): GeneratorInterface
    {
        return match ($kind) {
            'bytes' => null === $length ? new RandomBytes() : new RandomBytes($length),
            'text' => null === $length ? new RandomText() : new RandomText($length),
        };
    }

    private static function interval(?string $duration): ?DateInterval
    {
        return null === $duration ? null : new DateInterval($duration);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private static function service(ContainerInterface $services, string $id, string $type): object
    {
        $service = $services->get($id);

        if (!$service instanceof $type) {
            throw InvalidConfiguration::because(\sprintf('the service "%s" is a %s', $id, $type));
        }

        return $service;
    }
}
