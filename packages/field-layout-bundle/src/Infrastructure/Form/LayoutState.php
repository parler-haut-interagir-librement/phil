<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Infrastructure\Form;

use Phil\FieldLayout\Decision;
use Phil\FieldLayout\FieldLayout;

/**
 * What one form built by FieldLayoutType knows of its layout: the layout, the context values, the type and options of
 * each child, and the decision taken on its submission. It lives in the form's configuration, one per form, never in
 * the shared form type.
 *
 * @internal
 */
final class LayoutState
{
    public ?Decision $decision = null;

    /**
     * @param array<string, mixed>                                     $context  the values of the context variables, by name
     * @param array<string, array{class-string, array<string, mixed>}> $children the type and options of each child, by handle
     */
    public function __construct(
        public readonly FieldLayout $layout,
        public readonly array $context,
        public readonly array $children,
    ) {
    }
}
