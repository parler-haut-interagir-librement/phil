<!-- phil-dev source-sha256=70a28d90399a9b0b436e3dfe79dfebca49a3378c0bc2c63a84355d0d89a4c7ee -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/enums-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `api-platform/serializer` avant la 5.0.16, et la 5.1 avant la 5.1.1 : deux avis du 2026-12-28 y sont corrigés,
  `GHSA-f4fw-x2vr-6r6w` (élevé) et `GHSA-gmjj-x67f-pwrf` (moyen). API Platform reste facultatif.

## 0.2.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- Le réglage `expression_language.allowed_classes` : les enums et les méta-propriétés que `enum_from()` et `enum_meta()`
  peuvent nommer, `App\Enum\*` par défaut, au format du `ConstantFunctionProvider` de Symfony.
- La documentation des formulaires montre une fermeture `choice_label` dans les options de `#[FormField]`, que
  Symfony 8.3 accepte.

### Modifié

- Accepte `phil/enums` 0.4, dont il n'emploie pas les changements de tri.
- `EnumsExpressionProvider` prend la liste des classes permises, et ses `from()` et `meta()` statiques, qu'appellent les
  expressions compilées, prennent l'expression de cette liste ; les deux sont internes. Une expression qui nommait une
  enum hors d'`App\Enum` a besoin que sa classe soit ajoutée à la liste.
- La documentation lit un cas par sa constante avec le `enum()` du `ConstantFunctionProvider` de Symfony, au lieu du
  `enum()` natif du langage, déprécié depuis Symfony 8.2.

### Sécurité

- `enum_from()` et `enum_meta()` refusent une classe hors d'`expression_language.allowed_classes` par une
  `RuntimeException`, avant que la classe soit chargée : la classe est une chaîne, qu'une expression peut lire dans une
  requête, et `enum_from()` appelait `cases()` sur n'importe quelle classe nommée. Une classe de la liste doit être une
  enum pour `enum_from()` et une méta-propriété pour `enum_meta()`.
- Refuse `symfony/expression-language`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/serializer` et
  `symfony/workflow` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution quand l'application les
  a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/expression-language` `CVE-2026-149633` (élevé) ;
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/serializer` `CVE-2026-149609`
  (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636` ; `symfony/workflow` `CVE-2026-151742`.

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.1.3-alpha - 2026-11-25

### Modifié

- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31, `symfony/translation-contracts` 3.8), et de
  chaque prérequis de développement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, …). Les types de colonnes `EnumSet` entrent dans le registre de types que fournit une
  configuration DBAL, sur lequel le fournisseur de types de chaque connexion se rabat, au lieu du `Type::addType()`
  statique, que DBAL 4.6 marque obsolète.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.2-alpha - 2026-11-15

### Modifié

- `EnumSetOf` : les paramètres `{{ count }}` et `{{ limit }}` de ses violations sont des entiers.
- Les messages des contraintes sont traduits par des catalogues en ICU MessageFormat (`validators+intl-icu`), que le
  bundle remet au traducteur de FrameworkBundle quand `MessageFormatter` est installé : en anglais, `minMessage` et
  `maxMessage` d'`EnumSetOf`, dont le pluriel suit `{{ limit }}` ; en français, chaque message par défaut
  d'`EnumCase`, d'`EnumSetOf` et de `Transition`. Les messages par défaut, qui sont les clés de traduction, ne
  changent pas.

## 0.1.1-alpha - 2026-11-14

### Ajouté

- `EnumsExpressionLanguagesPass` : les fonctions d'expression `enum_meta`, `enum_in_group` et `enum_from` dans les
  expressions des attributs de contrôleur (`controller.expression_language`) et des gardes de workflow
  (`workflow.security.expression_language`), pour que le `lint:expressions` de Symfony vérifie les expressions qui
  les y appellent, et qu'une fonction mal écrite fasse échouer la vérification.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `CaseSelection` : des sous-ensembles par `only`, `except`, groupes et valeurs de méta.
- La traduction : `AsTranslatableEnumTrait`, `Translatable`, `TranslatableText`, des clés tirées de `Label` et de
  `Description` ; `EnumTranslation` lit l'attribut `Translatable` d'un enum une fois par processus, et construit une
  seule fois la clé de libellé générée d'un cas ; un extracteur de traductions pour `translation:extract`.
- Doctrine : des types de colonnes `EnumSet`, en masque de bits ou en JSON.
- Les formulaires : les options `group`, `only`, `except`, `where_meta`, `without_deprecated`, `group_by_meta`,
  `preferred_group` d'`EnumType`, des libellés tirés des métadonnées ; `EnumSetType`.
- La validation : la contrainte `EnumCase`, qui lit un entier écrit en chaîne pour un enum adossé à des entiers et ne
  trouve aucun cas, sans erreur, dans une valeur d'un autre type ; la contrainte `EnumSetOf` ; la contrainte
  `Transition`, d'après le `#[TransitionsTo]` du cas précédent, lu de l'objet ou de Doctrine.
- Twig : `enum_cases()`, `enum_label`, `enum_description`, `enum_meta`, `enum_badge` avec `Color` et `Icon`.
- Les commandes : `debug:enums` ; `phil:enums:typescript`, avec les descriptions, les groupes et la valeur par
  défaut, et `--check` ; `phil:enums:icu`, qui refuse, en nommant le cas, une clé qu'ICU n'accepte pas comme mot-clé
  (une espace ou une ponctuation comme `-` ou `.`), une clé `other`, une clé qui revient deux fois et un nom
  d'argument qu'ICU n'accepte pas ; `phil:enums:check-sets`, qui s'exécute aussi quand Doctrine ORM est installé sans
  DoctrineBundle ; `make:enum`, qui rend l'enum avec `EnumBlueprint::source()`, son gabarit ne faisant que
  l'afficher, et refuse deux noms qui donnent la même valeur à un enum de chaînes, et un nom qui finit par un saut de
  ligne.
- `EnumSchema` (JSON Schema) et `EnumsNormalizer` (sérialiseur), avec les ensembles et les tables d'enums relus dans
  le sérialiseur ; les schémas des enums dans API Platform (métadonnées des propriétés) et NelmioApiDoc (descripteur
  de modèles).
- Les arguments de contrôleur `#[ParseEnum]`, les fonctions d'expression `enum_meta`, `enum_in_group` et `enum_from`,
  et les machines à états de Symfony construites d'après `#[TransitionsTo]` (configuration `workflows`).
- Une suite fonctionnelle qui exécute chaque intégration dans un noyau.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
