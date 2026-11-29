# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\CustomFieldsBundle\PhilCustomFieldsBundle` | The bundle: its configuration `phil_custom_fields` and its services. |
| `Phil\CustomFieldsBundle\Application\Schema` | The custom fields of one kind of record: its field set and its kits. |
| `Phil\CustomFieldsBundle\Application\Schemas` | Every schema of every source, kept for a request. |
| `Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface` | A source of schemas. |
| `Phil\CustomFieldsBundle\Application\FieldValues` | Values checked, read back for a page, and the ones a person sees. |
| `Phil\CustomFieldsBundle\Application\ShownValue` | One value a page shows, with its field. |
| `Phil\CustomFieldsBundle\Application\Exposures` | The audience and the exposure of the person of the request. |
| `Phil\CustomFieldsBundle\Application\Exception\CustomFieldsBundleExceptionInterface` | Every exception of the bundle. |
| `Phil\CustomFieldsBundle\Application\Exception\UnknownSchema` | A schema no source gives. |
| `Phil\CustomFieldsBundle\Application\Exception\ConflictingSchema` | A name two sources give, or a schema given under another name. |
| `Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema` | A stored schema that cannot be read. |
| `Phil\CustomFieldsBundle\Infrastructure\Schema\JsonFileSchemaSource` | The schemas of the configuration, in JSON files. |
| `Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType` | The edit form of a record's custom fields. |
| `Phil\CustomFieldsBundle\Infrastructure\Security\SecurityPermissions` | The permissions, asked of Symfony Security. |
| `Phil\CustomFieldsBundle\Infrastructure\Twig\CustomFieldsExtension` | `custom_field_set()` and `custom_field_values()`. |
| `Phil\CustomFieldsBundle\Infrastructure\Console\LintSchemasCommand` | `phil:custom-fields:lint`. |

| Template | Role |
|---|---|
| `@PhilCustomFields/form/theme.html.twig` | The form theme, fields grouped by section. |
| `@PhilCustomFields/values.html.twig` | The values of a record, a description list per section. |
