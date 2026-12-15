# Schemas

A `Schema` holds the custom fields of one kind of record: the fields every record of that kind has, with the relations
their formulas aggregate, and the `Kits` that add fields to some records only. `Schemas` finds a schema by its name
among its sources, and keeps it for the length of the request: the kernel's reset forgets it, so that the next request
of a worker reads a changed definition.

```php
use Phil\CustomFieldsBundle\Application\Schemas;

$schema = $schemas->get('course');
$fieldSet = $schema->fieldSet(categories: ['health/nursing', 'health'], chosen: ['translation']);
```

`fieldSet()` gives the schema's own fields, then the fields of each kit that applies to one of the categories or was
chosen, as `Kits::fieldSet()` of `phil/custom-fields` does. For a tree of categories, pass the record's category and
its ancestors. Without categories nor chosen kits, it gives the schema's own field set.

A kit chosen for each record can stand for the record's type: `phil/commerce-catalog-bundle` reads the kits of a
`product` schema as its product types, so that a book has the schema's own fields — a GTIN — and those of the kit
`book` — its pages, its format —, checked by the library's validator.

| Exception | When |
|---|---|
| `UnknownSchema` | No source gives the name. |
| `ConflictingSchema` | Two sources give the name, or a source gives a schema of another name than the one asked. |
| `UnreadableSchema` | The source cannot read it: a missing file, a file larger than `max_definition_bytes`, a definition the codec refuses, kept as the previous exception. |

All three implement `CustomFieldsBundleExceptionInterface`. A key brought twice by two kits, or an unknown chosen kit,
is refused by `phil/custom-fields` with its own exceptions.

## JSON files

The schemas of the configuration are read from files in the versioned format of `JsonCodec`: one file for the field
set, its relations included, and one for the kits, if any.

```yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
            kits: '%kernel.project_dir%/config/custom_fields/course.kits.json'
```

A file is read when its schema is first asked for in a request, within `max_definition_bytes`. The files are part of the
application, like its configuration: keep them in the repository, and change them through a deployment.

## Your own sources

Definitions edited by administrators live in the application's store — a settings table, a column of the category.
A service that implements `SchemaSourceInterface` is a source, through autoconfiguration, or the tag
`phil_custom_fields.schema_source` without it:

```php
use Phil\CustomFields\JsonCodec;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Schema;

final readonly class SettingsSchemas implements SchemaSourceInterface
{
    public function __construct(private SettingsRepository $settings, private JsonCodec $codec)
    {
    }

    public function names(): array
    {
        return ['learner'];
    }

    public function schema(string $name): ?Schema
    {
        if ('learner' !== $name) {
            return null;
        }

        return new Schema('learner', $this->codec->decodeFieldSet($this->settings->get('learner_fields')));
    }
}
```

A name belongs to one source: two sources giving it are refused rather than ordered. `names()` lists the schemas the
lint command checks. A source answers `null` for a name it does not have, and keeps nothing between requests: `Schemas`
already keeps what it gives for the request.

## The lint command

```sh
bin/console phil:custom-fields:lint
bin/console phil:custom-fields:lint course learner
```

The command reads every schema of every source, or the ones named, and builds the field set of each with each of its
kits chosen: a definition the codec refuses, a key a kit brings twice or a formula that reads a field the kit lacks is
reported with its schema and kit. It returns a failure when one schema is refused, for a deployment script or a
continuous integration job.
