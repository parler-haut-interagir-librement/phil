<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\ChatCommunity\Domain\LinkedRoles\MetadataType;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnection;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MetadataType::class)]
#[CoversClass(RoleMetadata::class)]
#[CoversClass(RoleConnectionSchema::class)]
#[CoversClass(RoleConnection::class)]
final class LinkedRolesTest extends TestCase
{
    public function testTheDefaultSchemaOffersFiveCriteria(): void
    {
        $schema = RoleConnectionSchema::defaults();

        self::assertSame(['member_since', 'trust_level', 'active_membership', 'badges', 'organizer'], array_keys($schema->metadata));
        self::assertSame(MetadataType::DatetimeLessThanOrEqual, $schema->metadata['member_since']->type);
        self::assertSame('Membre depuis', $schema->metadata['member_since']->nameLocalizations['fr']);
    }

    public function testTheDefaultCriteriaAreNamedInEnglishAndFrench(): void
    {
        $labels = array_map(
            static fn (RoleMetadata $metadata): array => [$metadata->name, $metadata->description, $metadata->nameLocalizations, $metadata->descriptionLocalizations],
            RoleConnectionSchema::defaults()->metadata,
        );

        self::assertSame([
            'member_since' => ['Member for', 'Days since joining the community', ['fr' => 'Membre depuis'], ['fr' => 'Jours depuis l’arrivée dans la communauté']],
            'trust_level' => ['Trust level', 'Trust level reached on the site', ['fr' => 'Niveau de confiance'], ['fr' => 'Niveau de confiance atteint sur le site']],
            'active_membership' => ['Active membership', 'Holds an active membership', ['fr' => 'Adhésion active'], ['fr' => 'Détient une adhésion active']],
            'badges' => ['Badges', 'Number of badges earned', ['fr' => 'Badges'], ['fr' => 'Nombre de badges obtenus']],
            'organizer' => ['Organizer', 'Organizes for the community', ['fr' => 'Organisation'], ['fr' => 'Organise pour la communauté']],
        ], $labels);
    }

    public function testASchemaHoldsFiveCriteriaAtMost(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('5 metadata at most');

        new RoleConnectionSchema(...array_map(static fn (int $i): RoleMetadata => self::metadata('key_'.$i), range(1, 6)));
    }

    public function testFiveCriteriaAreAccepted(): void
    {
        self::assertCount(5, new RoleConnectionSchema(...array_map(static fn (int $i): RoleMetadata => self::metadata('key_'.$i), range(1, 5)))->metadata);
    }

    public function testAKeyIsDeclaredOnce(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('declared twice');

        new RoleConnectionSchema(self::metadata('level'), self::metadata('level'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Level'];
        yield 'dash' => ['trust-level'];
        yield 'too long' => [str_repeat('a', 51)];
        yield 'trailing line' => ["level\n"];
    }

    #[DataProvider('badKeys')]
    public function testAKeyIsLowerCaseLettersDigitsAndUnderscores(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::metadata($key);
    }

    public function testAKeyOfFiftyCharactersIsAccepted(): void
    {
        self::assertSame(str_repeat('a', 50), self::metadata(str_repeat('a', 50))->key);
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>, array<string, string>}>
     */
    public static function badLabels(): iterable
    {
        yield 'empty name' => ['', 'Description', [], []];
        yield 'long name' => [str_repeat('é', 101), 'Description', [], []];
        yield 'long localized name' => ['Name', 'Description', ['fr' => str_repeat('é', 101)], []];
        yield 'empty description' => ['Name', '', [], []];
        yield 'long description' => ['Name', str_repeat('é', 201), [], []];
        yield 'empty localized description' => ['Name', 'Description', [], ['fr' => '']];
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     */
    #[DataProvider('badLabels')]
    public function testLabelsHaveBoundedLengths(string $name, string $description, array $names, array $descriptions): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RoleMetadata('level', $name, $description, MetadataType::IntegerEqual, $names, $descriptions);
    }

    public function testLabelsAtTheirMaximumAreAccepted(): void
    {
        $metadata = new RoleMetadata('level', str_repeat('é', 100), str_repeat('é', 200), MetadataType::IntegerEqual, ['fr' => str_repeat('é', 100)], ['fr' => str_repeat('é', 200)]);

        self::assertSame(100, mb_strlen($metadata->name));
    }

    public function testAConnectionKeepsTheValuesThatFitTheirType(): void
    {
        $since = new DateTimeImmutable('2025-01-01T00:00:00+00:00');
        $connection = RoleConnectionSchema::defaults()->connection(
            ['badges' => null, 'member_since' => $since, 'trust_level' => 2, 'active_membership' => false],
            'Community',
            'ada',
        );

        self::assertSame(['member_since' => $since, 'trust_level' => 2, 'active_membership' => false], $connection->values);
        self::assertSame('Community', $connection->platformName);
        self::assertSame('ada', $connection->platformUsername);
    }

    public function testAnUnknownKeyIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('"karma" is not in the schema');

        RoleConnectionSchema::defaults()->connection(['karma' => null]);
    }

    public function testAValueOfTheWrongTypeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('"organizer" does not fit its type, BooleanEqual');

        RoleConnectionSchema::defaults()->connection(['organizer' => 1]);
    }

    /**
     * @return iterable<string, array{MetadataType, bool|int|DateTimeImmutable, bool}>
     */
    public static function typedValues(): iterable
    {
        $date = new DateTimeImmutable();

        foreach ([MetadataType::IntegerLessThanOrEqual, MetadataType::IntegerGreaterThanOrEqual, MetadataType::IntegerEqual, MetadataType::IntegerNotEqual] as $type) {
            yield $type->name.' integer' => [$type, 3, true];
            yield $type->name.' boolean' => [$type, true, false];
        }

        foreach ([MetadataType::DatetimeLessThanOrEqual, MetadataType::DatetimeGreaterThanOrEqual] as $type) {
            yield $type->name.' date' => [$type, $date, true];
            yield $type->name.' integer' => [$type, 3, false];
        }

        foreach ([MetadataType::BooleanEqual, MetadataType::BooleanNotEqual] as $type) {
            yield $type->name.' boolean' => [$type, false, true];
            yield $type->name.' integer' => [$type, 0, false];
        }
    }

    #[DataProvider('typedValues')]
    public function testEachTypeAcceptsItsKindOfValue(MetadataType $type, bool|int|DateTimeImmutable $value, bool $accepted): void
    {
        self::assertSame($accepted, $type->accepts($value));
    }

    public function testPlatformNamesHaveBoundedLengths(): void
    {
        $connection = new RoleConnection([], str_repeat('é', 50), str_repeat('é', 100));
        self::assertSame(50, mb_strlen((string) $connection->platformName));

        try {
            new RoleConnection([], str_repeat('é', 51));
            self::fail('A long platform name is refused.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        new RoleConnection([], null, str_repeat('é', 101));
    }

    private static function metadata(string $key): RoleMetadata
    {
        return new RoleMetadata($key, 'Name', 'Description', MetadataType::IntegerGreaterThanOrEqual);
    }
}
