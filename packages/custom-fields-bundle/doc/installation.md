# Installation

```sh
composer require phil/custom-fields-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\CustomFieldsBundle\PhilCustomFieldsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2.2 or later. It suggests three packages:

| Package | For |
|---|---|
| `twig/twig` with TwigBundle | The form theme, `custom_field_set()`, `custom_field_values()` and the values template |
| `symfony/security-bundle` | The permissions of restricted fields and of the staff audience |
| `symfony/console` | `phil:custom-fields:lint` |

## A first schema

Write the field set of a kind of record as JSON, with `JsonCodec` of `phil/custom-fields` — from a settings page, a
fixture or a one-off script:

```php
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\Visibility;

file_put_contents('config/custom_fields/course.json', new JsonCodec()->encodeFieldSet(new FieldSet([
    new Field('hours', FieldType::Decimal, 'Training hours', required: true, min: 0, scale: 1),
    new Field('rate', FieldType::Decimal, 'Hourly cost', visibility: Visibility::Internal, section: 'Budget'),
    new Field('cost', FieldType::Formula, 'Cost', formula: 'hours * rate', visibility: Visibility::Internal, section: 'Budget'),
])));
```

Name it in the configuration:

```yaml
# config/packages/phil_custom_fields.yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
```

Keep the values in a JSON column of the record, and edit them with the form:

```php
#[ORM\Column(type: 'json')]
public array $fields = [];
```

```php
$builder->add('fields', CustomFieldsType::class, ['schema' => 'course']);
```

Then check the schema with `bin/console phil:custom-fields:lint`.
