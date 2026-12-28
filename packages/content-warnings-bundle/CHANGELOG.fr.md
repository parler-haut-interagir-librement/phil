<!-- phil-dev source-sha256=65ac61c5c5b89dc4f8c8e128ad0de06745e986703cc3484f39ccde0a4e4d0a81 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-warnings-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.4-alpha.

### Corrigé

- Les préférences enregistrées par une personne sans session valent pour la même réponse, et pas seulement à la requête
  suivante.

## 0.2.3-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/http-foundation` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267`.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `ContentWarnings` est associée à `phil_content_warnings`, de sorte que son `#[ORM\Column]` ne
  nomme aucun type : le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`,
  chaîné après celui de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Exige la dernière mineure de chaque dépendance (`symfony/service-contracts` 3.8), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilContentWarningsBundle`, alias d'extension `phil_content_warnings`, avec les clés `base_catalogue`,
  `catalogue_files`, `catalogue`, `default_display`, `fallback_locales` et `preferences_store` ; le catalogue est
  construit à la compilation du conteneur, si bien qu'une définition qui enfreint une règle arrête la construction.
- `CatalogueFactory`, `CatalogueLabels` et `WarningScreen`, qui construisent le catalogue, l'étiquettent dans la locale
  courante et décident pour le lecteur courant.
- `Contract\WarningPreferencesStore`, `SessionWarningPreferences`, qui ne démarre jamais de session pour lire et donne
  les valeurs par défaut pour les préférences qu'il ne peut pas relire, `InMemoryWarningPreferences`, remis à zéro entre
  les requêtes, et `Exception\PreferencesNotSaved`.
- `ContentWarningsColumnType`, le type de colonne `phil_content_warnings`.
- `ContentWarningsType` et `ContentWarningsTransformer`, qui gardent la gravité et la note d'un avertissement gardé et
  les avertissements de thèmes que le catalogue n'a plus ; le thème de formulaire
  `@PhilContentWarnings/form/theme.html.twig`, un groupe de champs par catégorie ; `WarningPreferencesType` et
  `WarningPreferencesTransformer`, qui gardent ce que le formulaire ne liste pas et la gravité d'un affichage gardé.
- `ContentWarningsExtension` : `content_warnings_decision`, `content_warning_label`, `content_warning_description`,
  `content_warning_category` ; le gabarit `@PhilContentWarnings/fold.html.twig`.
- Le contrôleur Stimulus `reveal` et la feuille de style `assets/styles/content-warnings.css`, son fondu seulement sans
  `prefers-reduced-motion: reduce`.
- Les libellés et les messages en anglais, en français, en espagnol, en allemand, en italien et en portugais, dans
  `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
