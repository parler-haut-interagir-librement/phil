<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;
use InvalidArgumentException as InvalidIdentifierClass;
use Override;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\DddBundle\Domain\Identifier\Identifier;
use ReflectionClass;
use Symfony\Component\Uid\Exception\InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use WeakMap;

/**
 * The DBAL type of an identifier: one concrete identifier class per column, stored in 16 bytes on every
 * platform.
 *
 * One instance per identifier class, which receives that class in its constructor:
 *
 * ```php
 * new IdentifierType(OrderId::class);
 * ```
 *
 * With DoctrineBundle, the bundle builds these instances itself: it finds the identifier classes when the container
 * compiles, registers one type per class under the name of the class, and maps a property typed with that class to
 * its type, so that `#[ORM\Column]` needs no `type`.
 *
 * **One type per identifier class, not one type for all of them.** A shared type would read every column back
 * as the same class, and an `OrderId` would come out of a `customer_id` column without anything noticing. Here
 * the column decides the class, and a value of another identifier class is refused on the way in.
 *
 * **The column depends on the platform.** Where the platform has a native UUID type (`UUID` on PostgreSQL,
 * `UNIQUEIDENTIFIER` on SQL Server), the column is that type and the value travels as the canonical string.
 * Everywhere else (MySQL, MariaDB, SQLite), the platform's GUID declaration is a `CHAR(36)`: 36 characters that
 * compare as text. The column is then a fixed 16-byte binary instead (`BINARY(16)`, `BLOB` on SQLite), and the
 * value travels as the UUID's 16 raw bytes, which keep the time order of a UUIDv7 in a byte-wise index. A
 * platform is native when its GUID declaration is anything but that `CHAR(36)`, which is worked out once per
 * platform object, not for each value.
 *
 * **A value read back must be a UUIDv7**: `Identifier::fromString()` refuses anything else, and the refusal
 * surfaces as a DBAL conversion error rather than a domain error, since it says the column holds a value no
 * code of the application wrote. On a binary column, a value that is not exactly 16 bytes is refused the same
 * way.
 *
 * `doctrine/dbal` is an optional dependency of this bundle: nothing loads this class unless an identifier column
 * is mapped, and an application that maps one already requires DBAL.
 *
 * @template T of Identifier
 */
final class IdentifierType extends Type
{
    /**
     * Whether each platform object has a native UUID type, worked out once per object: the conversions run for
     * every identifier column of every row, and the answer never changes for a platform. Weak, so that a platform
     * no longer used is not kept alive.
     *
     * @var WeakMap<AbstractPlatform, bool>|null
     */
    private static ?WeakMap $nativeUuid = null;

    /**
     * @param class-string<T> $identifierClass a concrete subclass of `Identifier`
     *
     * @throws InvalidIdentifierClass when the class is not a concrete subclass of `Identifier`
     */
    public function __construct(private readonly string $identifierClass)
    {
        if (!is_subclass_of($identifierClass, Identifier::class) || new ReflectionClass($identifierClass)->isAbstract()) {
            throw new InvalidIdentifierClass(\sprintf('The identifier type needs a concrete subclass of "%s"; "%s" is not one.', Identifier::class, $identifierClass));
        }
    }

    /**
     * Whether the class can be the identifier class of a column: a concrete subclass of `Identifier`.
     *
     * @phpstan-assert-if-true class-string<Identifier> $class
     */
    public static function accepts(string $class): bool
    {
        return is_subclass_of($class, Identifier::class) && !new ReflectionClass($class)->isAbstract();
    }

    /**
     * The identifier class of the column, which is also the name the type is registered under.
     *
     * @return class-string<T>
     */
    public function identifierClass(): string
    {
        return $this->identifierClass;
    }

    /**
     * @param array<string, mixed> $column
     */
    #[Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        if ($this->hasNativeUuid($platform)) {
            return $platform->getGuidTypeDeclarationSQL($column);
        }

        return $platform->getBinaryTypeDeclarationSQL(['length' => 16, 'fixed' => true]);
    }

    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $class = $this->identifierClass;

        // The exact class, as `Identifier::equals()` reads it: a value of another identifier class is the
        // mistake this type exists to catch, even when it carries a valid UUIDv7.
        if (!$value instanceof Identifier || $value::class !== $class) {
            throw InvalidType::new($value, $this->name(), ['null', $class]);
        }

        return $this->hasNativeUuid($platform) ? $value->toString() : $value->value->toBinary();
    }

    /**
     * @return T|null
     */
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Identifier
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw ValueNotConvertible::new(get_debug_type($value), $this->name());
        }

        if ($this->hasNativeUuid($platform)) {
            return $this->fromCanonical($value);
        }

        try {
            $uuid = Uuid::fromBinary($value);
        } catch (InvalidArgumentException $invalidArgumentException) {
            // Raw bytes are not printable: the message carries their length rather than the value.
            throw ValueNotConvertible::new(\sprintf('%d bytes', \strlen($value)), $this->name(), null, $invalidArgumentException);
        }

        // Built from the UUID just read, not from its string printed and parsed again.
        try {
            return $this->identifierClass::fromUuid($uuid);
        } catch (InvalidValue $invalidValue) {
            throw ValueNotConvertible::new($uuid->toRfc4122(), $this->name(), null, $invalidValue);
        }
    }

    /**
     * @return T
     */
    private function fromCanonical(string $canonical): Identifier
    {
        try {
            return $this->identifierClass::fromString($canonical);
        } catch (InvalidValue $invalidValue) {
            throw ValueNotConvertible::new($canonical, $this->name(), null, $invalidValue);
        }
    }

    /**
     * The type as error messages name it: this class, and the identifier class it stands for.
     */
    private function name(): string
    {
        return self::class.'<'.$this->identifierClass.'>';
    }

    /**
     * A platform without a UUID type of its own falls back to a fixed `CHAR(36)` for its GUID declaration;
     * anything else is a native type.
     */
    private function hasNativeUuid(AbstractPlatform $platform): bool
    {
        self::$nativeUuid ??= new WeakMap();

        return self::$nativeUuid[$platform] ??= $platform->getGuidTypeDeclarationSQL([])
            !== $platform->getStringTypeDeclarationSQL(['length' => 36, 'fixed' => true]);
    }
}
