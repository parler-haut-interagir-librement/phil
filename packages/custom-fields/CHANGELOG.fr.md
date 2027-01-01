<!-- phil-dev source-sha256=0b545e7e8069195145389251b362d7c00b664a7f4efddd494eb309e67e139480 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/custom-fields` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- La documentation prévient que les formules calculent en nombres flottants et peuvent arrondir un montant au mauvais
  cent. Voir [Valeurs](doc/fr/formulas.md#valeurs).

## 0.2.0-alpha - 2026-12-29

### Ajouté

- `Field::$shownWhen`, une `Condition`, ne montre un champ que si un autre champ a l'une des valeurs données. Un champ
  caché n'est pas lu : ce qui est saisi pour lui est ignoré, il ne manque jamais et sa valeur est `null`.
  `Record::isShown()` et `Validation::$hidden` disent quels champs sont cachés. Une condition qui dépend d'elle-même,
  qui attend une valeur que l'autre champ refuse ou qui révélerait un champ à des gens qui ne peuvent pas le voir est
  refusée à la construction de l'ensemble de champs.
- `Validator::validate()` prend en quatrième argument les valeurs que l'enregistrement avait : un champ caché garde la
  sienne dans `Record::stored()` et `Record::secrets()`. Sans elles, la valeur d'un champ caché est omise.
- `Field::$removedIn` marque un champ comme déprécié, avec la version de l'application qui le retire ;
  `Field::isDeprecated()` et `FieldSet::deprecated()` trouvent les champs dont les valeurs sont à déplacer.
- `FieldSet::optional()` donne le même ensemble sans champ obligatoire, pour relire un enregistrement dont la définition
  demande plus que ce qu'il contient ; `Field::optional()` fait de même pour un champ.

### Modifié

- `JsonCodec` n'écrit `removedIn` et `shownWhen` que pour les champs qui en ont : les définitions stockées par la 0.1
  sont lues, et la 0.1 lit celles qui n'emploient ni l'un ni l'autre.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Field` : un champ personnalisé de neuf types (`FieldType`) — texte, texte long, entier, décimal, booléen, date,
  choix, choix multiple et formule —, avec son libellé, son indicateur d'obligation, sa valeur par défaut, ses choix,
  ses bornes, son échelle et sa section, le tout vérifié à sa construction.
- `FieldSet` : les champs d'un genre d'enregistrement et ses relations (`Relation`) ; chaque formule est vérifiée
  contre lui — des champs qui existent et qu'une formule lit, aucun cycle, aucune valeur montrée à des gens qui ne
  peuvent pas la voir — et les formules sont mises dans l'ordre où elles se calculent.
- `Kit` et `Kits` : des groupes nommés de champs appliqués automatiquement aux enregistrements des catégories qu'ils
  nomment, ou sur demande ; `Kits::fieldSet()` construit l'ensemble de champs d'un enregistrement et refuse une clé
  apportée deux fois, en nommant la trousse.
- `Formula` : un langage de formules borné sur des nombres et des booléens — arithmétique, comparaisons, `and`, `or`,
  `not`, `if`, `min`, `max`, `abs`, `floor`, `ceil`, `round`, `coalesce` et les agrégats `sum`, `avg`, `min`, `max` et
  `count` des enregistrements liés —, d'au plus 1 024 octets, 256 nœuds et 32 niveaux ; `InvalidFormula` donne le
  décalage d'une erreur d'analyse.
- `Validator`, `Validation`, `Violation` et `ViolationCode` : les valeurs saisies lues selon leur type (décimaux comme
  chaînes exactes, dates comme `YYYY-MM-DD`), valeurs par défaut, clés obligatoires et inconnues, chaque violation
  signalée, formules calculées à partir de l'enregistrement et de ses enregistrements liés ; rien n'est gardé entre
  les appels.
- `Record` : les valeurs vérifiées, avec `stored()` pour une colonne JSON, `secrets()` pour un stockage chiffré et
  `forFormulas()`.
- `Visibility`, `Audience`, `Exposure` et `PermissionCheckerInterface` : les champs publics, internes, réservés et
  secrets, les champs et les valeurs qu'une personne voit et modifie.
- `JsonCodec` : les ensembles de champs et les trousses en JSON versionné, décodés dans une limite de taille et de
  profondeur.
- Les exceptions `InvalidDefinition`, `InvalidFormula`, `InvalidInput` et `InvalidEncoding`, sous
  `CustomFieldsExceptionInterface`.
- Les cibles de fuzzing de l'analyseur de formules et du codec, et le banc d'essai de la validation et du décodage.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
