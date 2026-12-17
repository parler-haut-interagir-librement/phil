<!-- phil-dev source-sha256=e6d9ab744f28da4a0a4755729ee6e775a79bba00a5e32631b6abedcb708756e2 -->
# Installation

```sh
composer require phil/custom-fields-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\CustomFieldsBundle\PhilCustomFieldsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente. Il suggère trois
paquets :

| Paquet | Pour |
|---|---|
| `twig/twig` avec TwigBundle | Le thème de formulaire, `custom_field_set()`, `custom_field_values()` et le gabarit des valeurs |
| `symfony/security-bundle` | Les permissions des champs restreints et de l'audience du personnel |
| `symfony/console` | `phil:custom-fields:lint` |

## Un premier schéma

Écrivez l'ensemble de champs d'un type d'enregistrement en JSON, avec `JsonCodec` de `phil/custom-fields` — depuis une
page de réglages, un jeu de données d'essai ou un script ponctuel :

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

Nommez-le dans la configuration :

```yaml
# config/packages/phil_custom_fields.yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
```

Gardez les valeurs dans une colonne JSON de l'enregistrement, et modifiez-les avec le formulaire :

```php
#[ORM\Column(type: 'json')]
public array $fields = [];
```

```php
$builder->add('fields', CustomFieldsType::class, ['schema' => 'course']);
```

Vérifiez ensuite le schéma avec `bin/console phil:custom-fields:lint`.
