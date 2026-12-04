<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application\Contract;

/**
 * Gives values of the context variables a layout's conditions read beside its fields: a permission of the person, a
 * setting of the organisation, the state of the record. A service implementing this interface is a provider of
 * `LayoutContext`, through autoconfiguration or the tag `phil_field_layout.context_provider`.
 *
 * A variable belongs to one provider only. A provider is called for every form built with a layout that declares
 * context variables: it keeps no state between requests.
 */
interface ContextProviderInterface
{
    /**
     * The values this provider gives among the variables asked for, by name; a variable it does not give is left out.
     *
     * @param list<string> $names the context variables the layout declares that the form's own `context` option leaves out
     *
     * @return array<string, mixed> scalars, nulls or lists of them
     */
    public function values(array $names): array;
}
