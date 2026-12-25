<!-- phil-dev source-sha256=f2f81c97e4e343dad05bea9ca7ab96b8519b973e3e8cb495de3529337c4da4aa -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/markup-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.8-alpha.

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.7-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.6-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/form` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.
- Exige `phil/markup` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-12-16

### Modifié

- Exige `phil/markup` 0.4 et `phil/ujo` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/typography` 0.3, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/translation-contracts` 3.8), et de chaque dépendance de
  développement (`twig/twig` 3.31).
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

## 0.1.3-alpha - 2026-11-18

Trois clés facultatives, sur `phil/markup` 0.3.

### Ajouté

- La configuration `max_bytes`, `ujo_max_bytes` et `purifier_max_bytes` : le plafond d'une source compilée ou lue dans
  un format écrit, 1 Mio par défaut, d'une source UJO, 4 Mio, et d'un HTML purifié, 4 Mio — les valeurs par défaut de
  `phil/markup` —, chacun un entier positif vérifié à la construction du conteneur. Ils atteignent `DefaultCompiler` et
  chaque purificateur construit par `defaultPolicies()`, même quand un autre bundle enregistre le même service après
  celui-ci : la passe de compilation `MaxBytesPass` redonne au compilateur ses plafonds, et `MediaHostsPass` au
  purificateur son plafond avec ses hôtes.
- La section [Plafonds](doc/fr/configuration.md#plafonds) de la page de configuration.

### Modifié

- `phil/markup` 0.3 est requis : ses lecteurs, son compilateur et ses purificateurs refusent ce qui dépasse leur
  plafond.

## 0.1.2-alpha - 2026-11-15

### Ajouté

- La configuration `purifier` : `auto`, la valeur par défaut, pour `Purifiers::defaultPolicies()` de `phil/markup`
  0.2 — l'extension `ammonia` de PHP là où elle est chargée, `symfony/html-sanitizer` autrement —, `sanitizer` ou
  `ammonia`, ce dernier refusé là où l'extension n'est pas chargée ; le service `phil_markup.purifier`, dont
  `HtmlPurifier` est l'alias.

### Modifié

- `MediaHostsPass` donne aussi les `media_hosts` à `AmmoniaPurifier` et à `Purifiers`, et repointe `HtmlPurifier` vers
  le purificateur choisi quand un bundle chargé plus tard le pointe vers `SanitizerPurifier`.
- `phil/markup` ^0.2.1 et `phil/ujo` ^0.1.2 sont requis : `Purifiers` et `AmmoniaPurifier`, le gras et l'italique de
  Markdown et des wikis en `<strong>` et `<em>`, et les cases à cocher accessibles des listes de contrôle.

## 0.1.1-alpha - 2026-11-14

### Modifié

- `phil/markup` 0.2 accepté aussi bien que 0.1.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `MarkupFormats` : les formats activés par nom, celui par défaut, les libellés des formats des modules
  complémentaires, et le niveau d'un texte abaissé au plafond de son format ;
  `UnavailableFormat`, un format non activé, une `MarkupException` de `phil/markup`.
- `UjoConverter` : le lecteur de chaque format activé, et une source lue en un document UJO, ses métadonnées et son
  JSON, à un niveau abaissé au plafond du format.
- `PhilMarkupBundle` et la configuration `phil_markup` : `formats`, les formats activés dans l'ordre où un formulaire
  les offre ; `default_format` ; `default_level` ; `levels`, le niveau le plus élevé auquel chaque format est purifié ;
  `added_formats`, les formats qu'apportent les modules complémentaires — leur libellé et le service de leur
  `ReaderProvider`, donnés à `DefaultCompiler` —, qu'un bundle complémentaire ajoute en tête ; `media_hosts`, les hôtes
  d'où peuvent venir les images.
- `MarkupServices` : le moteur de rendu UJO de `phil/ujo` ; `DefaultCompiler` qui rend avec lui et
  `SanitizerPurifier`, dont `MarkupCompiler` et `HtmlPurifier` sont les alias ; `Markup`, `MarkupFormats` et
  `UjoConverter`, publics.
- `MediaHostsPass` : les `media_hosts` donnés à `SanitizerPurifier` une fois tous les bundles chargés, pour qu'un
  bundle qui enregistre le même adaptateur les garde.
- `SmartPunctuationCompiler` et `SmartPunctuationPass` : la ponctuation typographique dans chaque format quand
  `phil/typography` est installé — le HTML du compilateur passé par un typographe, avant le purificateur —, dans la
  locale configurée ou celle du `LocaleSwitcher` de Symfony, avec les typographes de `phil/typography-bundle` quand il
  les enregistre, et les formats qu'il corrige déjà par le moteur de rendu UJO lui étant laissés ; la configuration
  `smart_punctuation`, pour la désactiver ou fixer sa locale.
- `MarkupFormatType` : un choix d'un format activé, par nom, les formats des modules complémentaires avec leur libellé,
  enregistré quand Symfony Form est installé, ses libellés dans le
  domaine de traduction `phil_markup`, en anglais et en français.
- `MarkupExtension` : les filtres Twig `markup_html`, `markup_purify` et `markup_ujo`, enregistrés quand Twig est
  installé.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
