<!-- phil-dev source-sha256=9efdb87e832095f3bba3e251773f5e4ffa1556acc621ed1c715f380219e06e4e -->
# Schémas

Un `Schema` garde les champs personnalisés d'un type d'enregistrement : les champs que chaque enregistrement de ce type
possède, avec les relations que leurs formules agrègent, et les `Kits` qui ajoutent des champs à certains
enregistrements seulement. `Schemas` trouve un schéma par son nom parmi ses sources, et le garde pour la durée de la
requête : la réinitialisation du noyau l'oublie, de sorte que la requête suivante d'un worker lit une définition
modifiée.

```php
use Phil\CustomFieldsBundle\Application\Schemas;

$schema = $schemas->get('course');
$fieldSet = $schema->fieldSet(categories: ['health/nursing', 'health'], chosen: ['translation']);
```

`fieldSet()` donne les champs propres du schéma, puis les champs de chaque trousse qui s'applique à l'une des
catégories ou qui a été choisie, comme le fait `Kits::fieldSet()` de `phil/custom-fields`. Pour un arbre de catégories,
passez la catégorie de l'enregistrement et ses ancêtres. Sans catégories ni trousses choisies, il donne l'ensemble de
champs propre du schéma.

Une trousse choisie pour chaque enregistrement peut tenir lieu de son type : `phil/commerce-catalog-bundle` lit les
trousses d'un schéma `product` comme ses types de produit, de sorte qu'un livre a les champs propres du schéma — un
GTIN — et ceux de la trousse `book` — ses pages, son format —, vérifiés par le validateur de la bibliothèque.

| Exception | Quand |
|---|---|
| `UnknownSchema` | Aucune source ne donne le nom. |
| `ConflictingSchema` | Deux sources donnent le nom, ou une source donne un schéma d'un autre nom que celui demandé. |
| `UnreadableSchema` | La source ne peut pas le lire : un fichier manquant, un fichier plus gros que `max_definition_bytes`, une définition que le codec refuse, gardée comme exception précédente. |

Les trois implémentent `CustomFieldsBundleExceptionInterface`. Une clé apportée deux fois par deux trousses, ou une
trousse choisie inconnue, est refusée par `phil/custom-fields` avec ses propres exceptions.

## Fichiers JSON

Les schémas de la configuration sont lus dans des fichiers au format versionné de `JsonCodec` : un fichier pour
l'ensemble de champs, relations comprises, et un pour les trousses, s'il y en a.

```yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
            kits: '%kernel.project_dir%/config/custom_fields/course.kits.json'
```

Un fichier est lu quand son schéma est demandé pour la première fois dans une requête, dans la limite de
`max_definition_bytes`. Les fichiers font partie de l'application, comme sa configuration : gardez-les dans le dépôt,
et changez-les par un déploiement.

## Vos propres sources

Les définitions que modifient les administrateurs vivent dans le stockage de l'application — une table de réglages, une
colonne de la catégorie. Un service qui implémente `SchemaSourceInterface` est une source, par l'autoconfiguration, ou
par l'étiquette `phil_custom_fields.schema_source` sans elle :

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

Un nom appartient à une seule source : deux sources qui le donnent sont refusées plutôt qu'ordonnées. `names()` énumère
les schémas que la commande lint vérifie. Une source répond `null` pour un nom qu'elle n'a pas, et ne garde rien entre
les requêtes : `Schemas` garde déjà ce qu'elle donne pour la requête.

## La commande lint

```sh
bin/console phil:custom-fields:lint
bin/console phil:custom-fields:lint course learner
```

La commande lit chaque schéma de chaque source, ou ceux qu'on nomme, et construit l'ensemble de champs de chacun avec
chacune de ses trousses choisie : une définition que le codec refuse, une clé qu'une trousse apporte deux fois ou une
formule qui lit un champ que la trousse n'a pas est signalée avec son schéma et sa trousse. Elle retourne un échec
quand un schéma est refusé, pour un script de déploiement ou une tâche d'intégration continue.
