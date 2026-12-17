<?php

declare(strict_types=1);

namespace Phil\EnumsBundle\Infrastructure\ExpressionLanguage;

use BackedEnum;
use Override;
use Phil\Enums\Collection\CaseCollection;
use Phil\Enums\Meta\AbstractMetaProperty;
use Phil\Enums\Meta\Reflection;
use Symfony\Component\ExpressionLanguage\Exception\InvalidArgumentException;
use Symfony\Component\ExpressionLanguage\Exception\RuntimeException;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;
use UnitEnum;

/**
 * Functions for the expressions of security, routing and validation, beside the `enum()` of Symfony's
 * `ConstantFunctionProvider`, which reads one case by its constant:
 *
 * - `enum_meta(case, 'App\\Enum\\Color')`: the value of a meta property on a case;
 * - `enum_in_group(case, 'staff')`: whether the case is in one of the groups named;
 * - `enum_from(value, 'App\\Enum\\OrderStatus')`: the case of a value, a name for a pure enum, or `null`.
 *
 * ```yaml
 * condition: "enum_in_group(enum_from(params['status'], 'App\\\\Enum\\\\OrderStatus'), 'public')"
 * ```
 *
 * **The classes are allowed by a list**, as `ConstantFunctionProvider` allows constants: an expression names a class
 * by a string, which may come from a variable, and a class outside the list is refused before it is loaded. In an
 * entry, `*` matches any characters but `::`, so `App\Enum\*` allows every class of that namespace and of the ones
 * below it; an entry of `ConstantFunctionProvider`'s list, `App\Enum\*::*`, is read as its class part, so that both
 * providers can share one list. The meta properties of `phil/enums` and of this bundle are always allowed.
 */
final readonly class EnumsExpressionProvider implements ExpressionFunctionProviderInterface
{
    /** The enums of an application, by the convention of Symfony's documentation. */
    public const array DEFAULT_ALLOWED_CLASSES = ['App\Enum\*'];

    /** The meta properties `enum_meta()` reads whatever the list: `Label`, `Group`, `Color`… */
    private const array OWN_META_PROPERTIES = ['Phil\Enums\Attribute\*', 'Phil\EnumsBundle\Application\Presentation\*'];

    private string $enums;

    private string $metaProperties;

    /**
     * @param list<string> $allowedClasses class names, in which `*` matches any characters but `::`
     *
     * @throws InvalidArgumentException when an entry names a constant rather than a class
     */
    public function __construct(array $allowedClasses = self::DEFAULT_ALLOWED_CLASSES)
    {
        $this->enums = $this->regexp($allowedClasses);
        $this->metaProperties = $this->regexp([...$allowedClasses, ...self::OWN_META_PROPERTIES]);
    }

    #[Override]
    public function getFunctions(): array
    {
        return [
            new ExpressionFunction(
                'enum_meta',
                fn (string $case, string $metaProperty): string => \sprintf('\\%s::meta(%s, %s, %s)', self::class, $case, $metaProperty, $this->literal($this->metaProperties)),
                fn (array $values, UnitEnum $case, string $metaProperty): mixed => self::meta($case, $metaProperty, $this->metaProperties),
            ),
            new ExpressionFunction(
                'enum_in_group',
                static fn (string $case, string ...$groups): string => \sprintf('\\%s::inGroup(%s)', self::class, implode(', ', [$case, ...$groups])),
                static fn (array $values, ?UnitEnum $case, string ...$groups): bool => self::inGroup($case, ...$groups),
            ),
            new ExpressionFunction(
                'enum_from',
                fn (string $value, string $enum): string => \sprintf('\\%s::from(%s, %s, %s)', self::class, $value, $enum, $this->literal($this->enums)),
                fn (array $values, mixed $value, string $enum): ?UnitEnum => self::from($value, $enum, $this->enums),
            ),
        ];
    }

    /**
     * The value of a meta property on the case. Compiled expressions call it with the list of their provider.
     *
     * @internal
     *
     * @throws RuntimeException when the class is not allowed or is not a meta property
     */
    public static function meta(UnitEnum $case, string $metaProperty, string $allowed): mixed
    {
        self::allow($metaProperty, $allowed, 'Meta property');

        if (!is_subclass_of($metaProperty, AbstractMetaProperty::class)) {
            throw new RuntimeException(\sprintf('"%s" is not a meta property.', $metaProperty));
        }

        return Reflection::metaValue($metaProperty, $case);
    }

    public static function inGroup(?UnitEnum $case, string ...$groups): bool
    {
        return $case instanceof UnitEnum && !CaseCollection::of([$case])->inGroup(...$groups)->isEmpty();
    }

    /**
     * The case of a value, or `null`. Compiled expressions call it with the list of their provider.
     *
     * @internal
     *
     * @throws RuntimeException when the class is not allowed or is not an enum
     */
    public static function from(mixed $value, string $enum, string $allowed): ?UnitEnum
    {
        self::allow($enum, $allowed, 'Enum');

        if (!enum_exists($enum)) {
            throw new RuntimeException(\sprintf('"%s" is not an enum.', $enum));
        }

        return array_find($enum::cases(), static fn (UnitEnum $case): bool => ($case instanceof BackedEnum ? $case->value : $case->name) === $value);
    }

    /**
     * Refuses a class outside the list before anything loads it.
     */
    private static function allow(string $class, string $allowed, string $kind): void
    {
        if (1 !== preg_match($allowed, $class)) {
            throw new RuntimeException(\sprintf('%s "%s" is not allowed.', $kind, $class));
        }
    }

    /**
     * The PHP literal of a string, single-quoted, for the compiled code.
     */
    private function literal(string $string): string
    {
        return "'".addcslashes($string, "'\\")."'";
    }

    /**
     * The expression of the list: `*` matches any characters but `::`, as in `ConstantFunctionProvider`, and a class
     * may be written with its leading backslash.
     *
     * @param list<string> $classes
     */
    private function regexp(array $classes): string
    {
        $patterns = [];

        foreach ($classes as $class) {
            $class = ltrim(str_ends_with($class, '::*') ? substr($class, 0, -3) : $class, '\\');

            if (str_contains($class, '::')) {
                throw new InvalidArgumentException(\sprintf('"%s" names a constant, not a class: allow its class.', $class));
            }

            // A trailing `*` stands for at least one character: `App\Enum\*` is not the namespace itself.
            $pattern = str_replace('\*', '[^:]*', preg_quote($class));
            $patterns[] = str_ends_with($pattern, '[^:]*') ? substr($pattern, 0, -1).'+' : $pattern;
        }

        return [] === $patterns ? '{(?!)}' : '{^\\\\?(?:'.implode('|', $patterns).')$}D';
    }
}
