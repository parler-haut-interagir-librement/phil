<!-- phil-dev source-sha256=ae38027c646f67985836235d80008c8c83df28568f1a974ea98010c79ba21494 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Field` | Un champ : clé, type, libellé, obligatoire, valeur par défaut, choix, bornes, échelle, formule, visibilité, permission, section, dépréciation, condition. |
| `Condition` | La valeur d'un autre champ qui montre un champ. |
| `FieldType` | Texte, texte long, entier, décimal, booléen, date, choix, choix multiple ou formule. |
| `FieldSet` | Les champs d'un genre d'enregistrement et ses relations ; vérifie les formules et les conditions, et les ordonne. |
| `Relation` | Des enregistrements liés, par nom, avec leur ensemble de champs, pour les agrégats des formules. |
| `Kit` | Un groupe nommé de champs appliqué à des catégories ou sur demande. |
| `Kits` | Toutes les trousses d'une application ; construit l'ensemble de champs d'un enregistrement. |
| `Formula` | Une formule analysée : les champs et agrégats qu'elle lit, et son calcul. |
| `Validator` | Vérifie les valeurs saisies d'un enregistrement et calcule ses formules. |
| `Validation` | Les violations d'une saisie, ses champs cachés, et son enregistrement quand il n'y en a aucune. |
| `Violation` | Une valeur refusée : le champ, le code et la limite franchie. |
| `ViolationCode` | Pourquoi une valeur a été refusée. |
| `Record` | Les valeurs vérifiées d'un enregistrement, ses valeurs stockées et ses secrets. |
| `Visibility` | Public, interne, réservé ou secret. |
| `Audience` | Public ou personnel : à qui s'adresse une page. |
| `Exposure` | Ce qu'une personne voit et modifie d'un enregistrement, pour un public. |
| `PermissionCheckerInterface` | Dit si la personne détient une permission, pour les champs réservés. |
| `JsonCodec` | Les ensembles de champs et les trousses en JSON versionné. |
| `Exception\CustomFieldsExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidDefinition` | Une définition que la bibliothèque refuse de construire. |
| `Exception\InvalidFormula` | Une formule qui ne s'analyse pas, avec le décalage. |
| `Exception\InvalidInput` | Un appel refusé à l'exécution. |
| `Exception\InvalidEncoding` | Une définition stockée que le codec refuse. |

Les classes de l'espace de noms `Internal` — l'analyseur, l'évaluateur, les nœuds d'une formule et la lecture des
valeurs — ne font pas partie de l'interface publique.
