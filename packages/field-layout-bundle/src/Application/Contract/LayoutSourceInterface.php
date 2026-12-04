<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application\Contract;

use Phil\FieldLayout\Exception\FieldLayoutExceptionInterface;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;

/**
 * Where layouts come from: the files and classes of the configuration, a settings table, a designer. A service
 * implementing this interface is a source of `Layouts`, through autoconfiguration or the tag
 * `phil_field_layout.layout_source`.
 *
 * A name belongs to one source only: two sources giving the same name are refused.
 */
interface LayoutSourceInterface
{
    /**
     * The names of the layouts this source gives, for the lint command.
     *
     * @return list<string>
     */
    public function names(): array;

    /**
     * The layout of this name, or `null` when this source has none.
     *
     * @throws UnreadableLayout              when the stored layout cannot be read
     * @throws FieldLayoutExceptionInterface when the library refuses the stored definition: `Layouts` reports it as an
     *                                       UnreadableLayout
     */
    public function layout(string $name): ?FieldLayout;
}
