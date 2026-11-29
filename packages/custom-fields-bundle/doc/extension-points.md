# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep schemas in your own store | Implement `Application\Contract\SchemaSourceInterface`; autoconfiguration tags it `phil_custom_fields.schema_source` |
| Decide permissions otherwise | Alias `Phil\CustomFields\PermissionCheckerInterface` to your service |
| Change who gets the staff audience | Set `staff_permission`, or `null` to check access to the pages yourself |
| Render the form your way | Override the block `phil_custom_fields_widget`, with the view's `sections` |
| Show values your way | Loop over `custom_field_values()` in a template of your own |
| Word the messages | Override the keys of the translation domain `phil_custom_fields` |
| Aggregate related records | Pass `related` to the form, or to `FieldValues` |

## Services

| Service | Role |
|---|---|
| `Phil\CustomFieldsBundle\Application\Schemas` | The schemas of every source, kept for a request. |
| `Phil\CustomFieldsBundle\Application\FieldValues` | Values checked, read back and shown. |
| `Phil\CustomFieldsBundle\Application\Exposures` | The exposure of the person of the request for an audience. |
| `Phil\CustomFields\PermissionCheckerInterface` | An alias of `SecurityPermissions`. |
| `Phil\CustomFields\Validator`, `Phil\CustomFields\JsonCodec` | The library's validator and codec, with the bounds of the configuration. |

## Tags

| Tag | On |
|---|---|
| `phil_custom_fields.schema_source` | A `SchemaSourceInterface` of the application; given by autoconfiguration. |

## What is stable

- The option names of `CustomFieldsType` and the shape of its `sections` view variable.
- The translation keys of the domain `phil_custom_fields`.
- The names of the Twig functions and of the templates.
