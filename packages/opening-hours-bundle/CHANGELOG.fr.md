<!-- phil-dev source-sha256=0118a134a85220fa0279b667e55a449f04f9b973e065f53283c2e15f50939182 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/opening-hours-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `OpeningHours` est associée à `phil_opening_hours`, de sorte que son `#[ORM\Column]` ne nomme
  aucun type : le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné
  après celui de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Corrigé

- Les libellés de jours d'`OpeningHoursType` n'ont que leur première lettre en majuscule : `Segunda-feira` en portugais
  plutôt que `Segunda-Feira`. Ces libellés et le `heading` d'`opening_hours_week` prennent leur majuscule selon les
  règles de la langue, par `symfony/string`, désormais requis : le `İ` pointé du turc, le `IJ` du néerlandais.
  `ext-mbstring` n'est plus requis.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilOpeningHoursBundle`, alias d'extension `phil_opening_hours`, avec la clé `default_timezone`.
- `OpeningHoursColumnType`.
- `OpeningHoursType` et ses transformateurs.
- `Intl`, qui garde ses formateurs ICU par langue et par style.
- `OpeningHoursExtension`, qui prend une `ClockInterface`, le service `clock` du conteneur, sans se rabattre sur l'heure
  du système : `opening_hours_week()` donne à chaque rangée un `heading`, ses jours avec seulement leur première lettre
  en capitale, et `opening_hours_specials()` lit le moment dans le fuseau horaire du lieu ; le gabarit
  `@PhilOpeningHours/table.html.twig`, qui affiche l'en-tête de chaque rangée.
- Les libellés et les messages en anglais et en français, dans `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; le README, `doc/installation.md` et les
  suggestions de Composer disent qu'avec Twig le conteneur a besoin d'un service `clock`, celui de `symfony/clock`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
