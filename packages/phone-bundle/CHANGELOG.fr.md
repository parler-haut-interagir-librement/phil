<!-- phil-dev source-sha256=3b795e719f10e3cddaeca0031884e3c1550965dcce62d9db9e3567124990a326 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/phone-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `PhoneNumber` est associée à `phil_phone`, de sorte que son `#[ORM\Column]` ne nomme aucun type :
  le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après celui
  de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Sécurité

- Exige `phil/phone` 0.1.2-alpha, qui n'écrit plus le numéro saisi dans les messages de ses exceptions ; les versions
  antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-25

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- `PhoneNumberTransformer` refusait un numéro d'aucun plan de numérotation avec un message qui contenait le numéro, et
  transmettait les messages de `phil/phone` qui contenaient le texte tapé : un message qui atteignait un journal y
  gardait des données personnelles. Ils ne nomment que la raison.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilPhoneBundle`, alias d'extension `phil_phone`, avec la clé `default_region`.
- `PhoneNumberColumnType` : `phil_phone` est un `VARCHAR(33)`, `PhoneNumberColumnType::LENGTH` : le plus long numéro
  qu'accepte `PhoneNumber::parse()`, avec un indicatif de pays de trois chiffres, dix-sept chiffres nationaux et un
  poste de sept chiffres, y tient.
- `PhoneType` et `PhoneNumberTransformer` ; le `maxlength` du champ est `PhoneNumber::MAX_INPUT`.
- `ValidPhoneNumber` et son validateur, qui demande une seule fois son type à un numéro, ce qui règle à la fois sa
  validité et les types acceptés.
- `PhoneExtension`.
- Les messages en anglais et en français, dans `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
