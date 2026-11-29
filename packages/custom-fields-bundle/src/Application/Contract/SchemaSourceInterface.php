<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application\Contract;

use Phil\CustomFields\Exception\CustomFieldsExceptionInterface;
use Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema;
use Phil\CustomFieldsBundle\Application\Schema;

/**
 * Where schemas come from: the JSON files of the configuration, a settings table, an import. A service implementing
 * this interface is a source of `Schemas`, through autoconfiguration or the tag `phil_custom_fields.schema_source`.
 *
 * A name belongs to one source only: two sources giving the same name are refused.
 */
interface SchemaSourceInterface
{
    /**
     * The names of the schemas this source gives, for the lint command.
     *
     * @return list<string>
     */
    public function names(): array;

    /**
     * The schema of this name, or `null` when this source has none.
     *
     * @throws UnreadableSchema               when the stored schema cannot be read
     * @throws CustomFieldsExceptionInterface when the stored definition is refused by the library: `Schemas` reports it
     *                                        as an UnreadableSchema
     */
    public function schema(string $name): ?Schema;
}
