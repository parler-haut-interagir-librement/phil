<!-- phil-dev source-sha256=21ed9b152254622cf37fb40b119bf7228395bcd0c29dd6f0506bc4122227df29 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/recurrence-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.4-alpha.

**À la mise à niveau** : exécutez la migration que le prochain `doctrine:migrations:diff` écrit, qui agrandit à
1024 caractères les colonnes de type `phil_rrule` et garde chaque ligne.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Une règle d'au plus 1024 caractères est gardée, dont un calendrier importé peut remplir les listes de jours ou de
  positions ; une plus longue est refusée par un `InvalidRule` avant la requête. Au-delà de 255 caractères, la base la
  refusait, ou MySQL la coupait hors de son mode strict, et la règle ne se lisait plus.

## 0.2.3-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.2.1-alpha - 2026-12-02

### Corrigé

- Les places du catalogue français `phil_recurrence+intl-icu` (`recurrence.nth_day`, `recurrence.month_day`,
  `recurrence.month_day_from_end`, `recurrence.set_position`) sont des arguments `selectordinal`, comme en anglais, et
  nomment la catégorie `one` à côté de leur `=1` exact, comme le demandent les règles ordinales du français : le premier
  jour du mois se lit « le 1er » et une place éloignée « le 21e ».

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `RecurrenceRule` est associée à `phil_rrule`, de sorte que son `#[ORM\Column]` ne nomme aucun
  type : le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après
  celui de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.2-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Exige la dernière mineure de chaque dépendance (`symfony/translation-contracts` 3.8), and of each development
  requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `RuleDescription`, qui garde un formateur ICU par langue, motif et fuseau horaire, 64 au plus ; `describe()` et le
  filtre `rrule_text` prennent le fuseau horaire de la première occurrence, dans lequel une heure de fin est écrite
  comme un jour. Les mots des positions depuis la fin : *l’avant-dernier dimanche*, *le 3e jour en partant de la fin*,
  *the 3rd Saturday from the end*, *keeping the last and the first*.
- Les messages ICU et les libellés en anglais et en français, dans `translations/` ; les messages de positions
  `recurrence.nth_day` et `recurrence.set_position` prennent `n` et `from_end`.
- `RecurrenceRuleColumnType`.
- `PhilRecurrenceBundle`, alias d'extension `phil_recurrence`.
- `RecurrenceRuleType` et `RecurrenceRuleTransformer`, qui redonne la règle qu'il a montrée quand ses champs reviennent
  avec le même sens, si bien qu'enregistrer un formulaire sans toucher à une règle plus riche — *le vendredi 13*, des
  positions d'ensemble, un début de semaine, une heure de fin — la garde telle quelle. Les champs `interval` et `count`
  vont de 1 à 9999, et une règle au-delà rend le formulaire invalide au lieu d'être stockée.
- Le contrôleur Stimulus `recurrence`, dans `assets/`.
- `RecurrenceExtension`, avec la fonction Twig `rrule_schema` : des données schema.org pour le JSON-LD.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
