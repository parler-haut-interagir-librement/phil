<!-- phil-dev source-sha256=04658d9c049e3895b302412f34d56416a7b45da412f43d4f4443739535385c3d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les schémas dans votre propre stockage | Implémentez `Application\Contract\SchemaSourceInterface` ; l'autoconfiguration l'étiquette `phil_custom_fields.schema_source` |
| Décider autrement des permissions | Créez un alias de `Phil\CustomFields\PermissionCheckerInterface` vers votre service |
| Changer qui reçoit l'audience du personnel | Définissez `staff_permission`, ou `null` pour vérifier vous-même l'accès aux pages |
| Produire le rendu du formulaire à votre façon | Redéfinissez le bloc `phil_custom_fields_widget`, avec les `sections` de la vue |
| Montrer les valeurs à votre façon | Parcourez `custom_field_values()` dans un gabarit à vous |
| Formuler les messages | Redéfinissez les clés du domaine de traduction `phil_custom_fields` |
| Agréger des enregistrements liés | Passez `related` au formulaire, ou à `FieldValues` |

## Services

| Service | Rôle |
|---|---|
| `Phil\CustomFieldsBundle\Application\Schemas` | Les schémas de chaque source, gardés pour une requête. |
| `Phil\CustomFieldsBundle\Application\FieldValues` | Les valeurs vérifiées, relues et montrées. |
| `Phil\CustomFieldsBundle\Application\Exposures` | L'exposition de la personne de la requête pour une audience. |
| `Phil\CustomFields\PermissionCheckerInterface` | Un alias de `SecurityPermissions`. |
| `Phil\CustomFields\Validator`, `Phil\CustomFields\JsonCodec` | Le validateur et le codec de la bibliothèque, avec les bornes de la configuration. |

## Étiquettes

| Étiquette | Sur |
|---|---|
| `phil_custom_fields.schema_source` | Un `SchemaSourceInterface` de l'application ; donnée par l'autoconfiguration. |

## Ce qui est stable

- Les noms des options de `CustomFieldsType` et la forme de sa variable de vue `sections`.
- Les clés de traduction du domaine `phil_custom_fields`.
- Les noms des fonctions Twig et des gabarits.
