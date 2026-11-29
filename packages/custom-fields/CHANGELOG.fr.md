<!-- phil-dev source-sha256=7b485fdc80701e0b85243dd2591a75ae26efe233b0d2fb3c27f5f8af2df41831 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/custom-fields` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
