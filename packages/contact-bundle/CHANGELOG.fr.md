<!-- phil-dev source-sha256=9f7d25dcfc8f00d5ed46018055cc6f2d6ecc78683a29e8b81f1ee63b97bec7f4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/contact-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.4-alpha.

### Modifié

- Les dépendances de développement prennent `phil/structured-data` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/instant-messenger-bundle` 0.1.5-alpha, son dernier correctif de sécurité ; les versions antérieures ne
  sont plus acceptées.
- Exige `phil/phone-bundle` 0.2.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/url-bundle` 0.4.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-18

### Modifié

- Accepte `phil/url-bundle` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.1.
- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.

### Sécurité

- Refuse `symfony/http-foundation` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267`.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.
- Exige `phil/instant-messenger-bundle` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/phone-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/url-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/contact` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/contact` 0.1.2-alpha, qui ne copie plus une adresse électronique refusée dans ses messages, et la vérifie
  avec `phil/email-address` ; les versions antérieures ne sont plus acceptées.
- Exige `phil/instant-messenger-bundle` 0.1.2-alpha, qui n'accepte plus les versions de `phil/instant-messenger`
  antérieures à son correctif de sécurité ; les versions antérieures ne sont plus acceptées.

### Modifié

- Les prérequis de développement prennent `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions
  antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `ContactCard` est associée à `phil_contact`, de sorte que son `#[ORM\Column]` ne nomme aucun
  type : le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après
  celui de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Exige `phil/url-bundle` 0.2, la mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/instant-messenger-bundle` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/contact` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/phone-bundle` 0.2, la mineure publiée le 2026-12-01 : la 0.1.1-alpha et les précédentes, dont le
  `PhoneNumberTransformer` écrivait le numéro saisi dans ses messages jusqu'à la 0.1.2-alpha, ne sont plus acceptées.
- Exige `phil/phone` 0.1.2-alpha, qui n'écrit plus le numéro saisi dans les messages de ses exceptions ; les versions
  antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `ContactCardType`, `EmailAddressType`, `PhoneLineType` et leurs transformateurs ; le thème de formulaire
  `@PhilContact/form/theme.html.twig`, qui donne au contrôleur de collection l'index après la plus haute clé, si bien
  qu'une entrée ajoutée après une soumission échouée ne prend jamais la clé d'une entrée gardée ; le contrôleur Stimulus
  `collection`.
- `PersonNameType` et `PersonNameTransformer`, un nom de personne en ses parties avec les jetons `autocomplete` de ses
  champs, et les options `structured_name` et `culture` de `ContactCardType`, le nom structuré donnant à la fiche le nom
  qui lui manque.
- `ContactCardColumnType`, qui garde le nom structuré dans la même colonne ; `VCardResponse` et `JSContactResponse`, qui
  changent une barre oblique ou une barre oblique inverse du nom de fichier en `_` ; `ContactExtension`, dont
  `contact_json_ld` ajoute la fiche au graphe de la page de phil/structured-data-bundle quand ce bundle est installé, et
  affiche sinon son propre élément script, et dont `person_name` écrit un nom affiché, formel ou trié.
- Le service `JSContactReader` de phil/contact, ses bornes et sa région sous `phil_contact.jscontact`.
- Les libellés et les messages en anglais et en français, dans `translations/`.
- `PhilContactBundle`, alias d'extension `phil_contact`, et sa configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
