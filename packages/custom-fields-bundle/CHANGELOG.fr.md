<!-- phil-dev source-sha256=2f8ec36db631129db9a8fcd21ebdd1b9b9b68022b6cb6a8ff638e0f35f306d66 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/custom-fields-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- `values.html.twig` montre une section nommée par un nombre, `2026`, sous son nom, ses valeurs ensemble : elle était
  coupée sous les titres `0` et `1`. Une application qui a copié le gabarit y porte aussi la correction.

## 0.2.0-alpha - 2026-12-29

### Ajouté

- `CustomFieldsType` suit les conditions des champs, `Field::$shownWhen` : un champ caché ne bloque jamais le
  formulaire, ce qui est envoyé pour lui est ignoré, et il garde la valeur qu'il avait. Sa rangée porte
  `data-shown-when` et `data-shown-when-values` pour le script de la page.
- `FieldValues::validate()` prend en quatrième argument les valeurs que l'enregistrement avait, et `read()` et `shown()`
  omettent les champs cachés.

### Modifié

- Exige `phil/custom-fields` 0.2, qui apporte les conditions.

## 0.1.2-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/security-core` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent
  les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form`
  `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Schema` et `Schemas` : l'ensemble de champs et les trousses d'un type d'enregistrement, trouvés par nom parmi les
  sources et gardés pour la durée d'une requête, oubliés par la réinitialisation du noyau ; un nom que deux sources
  donnent est refusé (`UnknownSchema`, `ConflictingSchema`, `UnreadableSchema`, sous
  `CustomFieldsBundleExceptionInterface`).
- `SchemaSourceInterface`, autoconfiguré avec l'étiquette `phil_custom_fields.schema_source`, et
  `JsonFileSchemaSource`, les schémas de la configuration lus dans des fichiers JSON versionnés, dans la limite de
  `max_definition_bytes`.
- `CustomFieldsType` : le formulaire d'édition généré depuis un ensemble de champs ou un schéma, un enfant par champ
  que la personne peut modifier, de son type Symfony avec les bornes du navigateur ; les valeurs que le formulaire ne
  montre pas et les secrets vides gardent leur valeur, le validateur de la bibliothèque vérifie tout l'enregistrement et
  ses violations s'affichent à côté de leurs champs ; une soumission valide donne les valeurs stockées ou, avec
  `output: record`, le `Record`, dont un ensemble de champs avec secrets a besoin.
- Le thème de formulaire `@PhilCustomFields/form/theme.html.twig`, champs regroupés par section dans des fieldsets,
  ajouté aux thèmes de formulaire de TwigBundle.
- `FieldValues` et `ShownValue` : les valeurs vérifiées, relues avec leurs formules — une valeur qu'une définition
  modifiée refuse est écartée —, et celles qu'une personne voit pour une audience.
- `Exposures` et `SecurityPermissions` : les champs restreints demandés à Symfony Security, et l'audience du personnel
  accordée seulement à qui détient `staff_permission`, `ROLE_ADMIN` par défaut.
- Les fonctions Twig `custom_field_set()` et `custom_field_values()`, et le gabarit
  `@PhilCustomFields/values.html.twig`, une liste de description par section.
- La commande `phil:custom-fields:lint`, qui lit chaque schéma et construit son ensemble de champs avec chacune de ses
  trousses.
- Les messages du domaine de traduction `phil_custom_fields`, en anglais et en français.
- La configuration `phil_custom_fields` : `schemas`, `staff_permission`, `max_definition_bytes` et `max_related`.
- Le banc d'essai des valeurs qu'une page montre.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
