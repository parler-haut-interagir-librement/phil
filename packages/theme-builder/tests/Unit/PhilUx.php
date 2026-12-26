<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Color\Oklch;
use ReflectionClass;

/**
 * The token sheets phil/ux-css ships, wherever Composer installed it, and builders on them.
 */
final class PhilUx
{
    private function __construct()
    {
    }

    /**
     * @param string $extra the CSS of a site, after the sheets of phil-ux
     */
    public static function builder(string $extra = ''): ThemeBuilder
    {
        return new ThemeBuilder([...self::sheets(), $extra]);
    }

    /**
     * @return list<string>
     */
    public static function sheets(): array
    {
        return array_map(static fn (string $path): string => (string) file_get_contents($path), self::paths());
    }

    /**
     * @return list<string>
     */
    public static function paths(): array
    {
        $tokens = \dirname((string) new ReflectionClass(Oklch::class)->getFileName(), 3).'/css/tokens/';

        return [$tokens.'palette.css', $tokens.'colors.css', $tokens.'dimensions.css'];
    }
}
