<!-- phil-dev source-sha256=159ad569688ea3604d10f6a8bceafd36c8d07c33c1c5683637baca0da53ee8fd -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les définitions dans une table, un fichier ou une colonne de réglages | Construisez des valeurs `Field`, `Kit` et `FieldSet` à partir de vos lignes, ou utilisez `JsonCodec` |
| Apporter des champs par catégorie | Déclarez des valeurs `Kit` avec leurs catégories et appelez `Kits::fieldSet()` avec les catégories de l'enregistrement et leurs ancêtres |
| Décider qui détient une permission | Implémentez `PermissionCheckerInterface` au-dessus de votre sécurité |
| Montrer les bons champs et les bonnes valeurs | Construisez un `Exposure` par requête, avec le public de la page |
| Rédiger les messages | Traduisez chaque `ViolationCode`, avec la `limit` de la violation |
| Stocker les secrets | Stockez `Record::secrets()` dans un stockage chiffré et refusionnez-les avant de valider |
| Agréger des enregistrements liés | Déclarez une `Relation` et passez les valeurs `Record` liées au validateur |
| Lire plus d'enregistrements liés | Passez `maxRelated` à `Validator` |
| Essayer une formule dans un éditeur | Appelez `Formula::parse()`, montrez `InvalidFormula::$offset`, et `evaluate()` sur des valeurs d'essai |
| Ajouter un type que la bibliothèque n'a pas — une adresse, un lien, un fichier | Gardez-le à côté des champs personnalisés, dans une colonne ou dans un paquet à part |

## Ce qui est stable

- Les valeurs de `FieldType`, `Visibility`, `Audience` et `ViolationCode`, propres aux colonnes de base de données.
- La forme JSON de la version 1 de `JsonCodec` : une forme ultérieure prendra une autre version.
- La manière dont chaque type lit son entrée, et le langage des formules : les changer modifierait les valeurs
  stockées et les formules acceptées ; ils ne changent donc qu'avec une version mineure, annoncée dans le CHANGELOG.

## Exceptions

Chaque exception implémente `Exception\CustomFieldsExceptionInterface` :

- `Exception\InvalidDefinition` : un champ, une relation, un ensemble de champs ou une trousse que la bibliothèque
  refuse de construire ; ses propriétés `field` et `kit` les nomment, quand il y en a une ;
- `Exception\InvalidFormula` : une formule qui ne s'analyse pas ; son `offset` est l'octet où l'analyseur s'est
  arrêté ;
- `Exception\InvalidInput` : un appel refusé à l'exécution — une clé ou une trousse inconnue, un secret lu comme une
  valeur, l'enregistrement d'une validation échouée, une relation inconnue ou trop d'enregistrements liés ;
- `Exception\InvalidEncoding` : une définition stockée que le codec refuse.
