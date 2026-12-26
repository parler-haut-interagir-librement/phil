<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Token\Scheme;

/**
 * A theme generated from one colour or two: the tones of each, and the role they paint.
 */
final readonly class PaletteTheme
{
    /**
     * @param array<string, list<Scheme>> $moved by role, `brand` and perhaps `accent`: the schemes whose loud fill is
     *                                           another tone than the colour typed, which would not read there
     */
    public function __construct(
        public Theme $theme,
        public ContrastTarget $target,
        public array $moved,
    ) {
    }

    /**
     * Whether the colour typed for a role is the one shown in a scheme.
     */
    public function showsExactly(string $role, Scheme $scheme): bool
    {
        return isset($this->moved[$role]) && !\in_array($scheme, $this->moved[$role], true);
    }
}
