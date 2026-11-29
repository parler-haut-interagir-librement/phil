<!-- phil-dev source-sha256=31a47f880c434ae792c16de5926a0d063dc1ca6f0a3820994bcaf4f2324da74b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\CustomFieldsBundle\PhilCustomFieldsBundle` | Le bundle : sa configuration `phil_custom_fields` et ses services. |
| `Phil\CustomFieldsBundle\Application\Schema` | Les champs personnalisés d'un type d'enregistrement : son ensemble de champs et ses trousses. |
| `Phil\CustomFieldsBundle\Application\Schemas` | Chaque schéma de chaque source, gardé pour une requête. |
| `Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface` | Une source de schémas. |
| `Phil\CustomFieldsBundle\Application\FieldValues` | Les valeurs vérifiées, relues pour une page, et celles qu'une personne voit. |
| `Phil\CustomFieldsBundle\Application\ShownValue` | Une valeur qu'une page montre, avec son champ. |
| `Phil\CustomFieldsBundle\Application\Exposures` | L'audience et l'exposition de la personne de la requête. |
| `Phil\CustomFieldsBundle\Application\Exception\CustomFieldsBundleExceptionInterface` | Chaque exception du bundle. |
| `Phil\CustomFieldsBundle\Application\Exception\UnknownSchema` | Un schéma qu'aucune source ne donne. |
| `Phil\CustomFieldsBundle\Application\Exception\ConflictingSchema` | Un nom que deux sources donnent, ou un schéma donné sous un autre nom. |
| `Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema` | Un schéma stocké qui ne se lit pas. |
| `Phil\CustomFieldsBundle\Infrastructure\Schema\JsonFileSchemaSource` | Les schémas de la configuration, dans des fichiers JSON. |
| `Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType` | Le formulaire d'édition des champs personnalisés d'un enregistrement. |
| `Phil\CustomFieldsBundle\Infrastructure\Security\SecurityPermissions` | Les permissions, demandées à Symfony Security. |
| `Phil\CustomFieldsBundle\Infrastructure\Twig\CustomFieldsExtension` | `custom_field_set()` et `custom_field_values()`. |
| `Phil\CustomFieldsBundle\Infrastructure\Console\LintSchemasCommand` | `phil:custom-fields:lint`. |

| Gabarit | Rôle |
|---|---|
| `@PhilCustomFields/form/theme.html.twig` | Le thème de formulaire, champs regroupés par section. |
| `@PhilCustomFields/values.html.twig` | Les valeurs d'un enregistrement, une liste de description par section. |
