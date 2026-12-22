<!-- phil-dev source-sha256=ee282cc2ec04023434c46247271eda706f100dba627784ec0ab7e1d4b2d38567 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/address-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.5-alpha.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.4-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.2.3-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony
  du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/address` 0.1.1-alpha, dont `DataImporter` n'efface plus les fichiers vers lesquels pointe un lien
  symbolique ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-02

### Modifié

- `symfony/translation` est exigé, et non plus suggéré : son `LocaleSwitcher`, dont les filtres d'adresse suivent la
  locale quand on ne leur en donne aucune, est toujours là pour rendre sa locale à la page après une sous-requête. La
  locale par défaut de PHP ne sert plus qu'à une application qui désactive le traducteur.

### Corrigé

- Les filtres `address`, `address_lines` et `address_label` et la fonction `country_name` sans locale écrivent dans la
  locale courante du `LocaleSwitcher` de Symfony, et dans la locale par défaut de PHP seulement sans lui : une
  sous-requête dans une autre langue, qui laisse derrière elle la locale par défaut de PHP, ne change plus la langue du
  reste de la page.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `Address` est associée à `phil_address`, de sorte que son `#[ORM\Column]` ne nomme aucun type :
  le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après celui
  de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Exige la dernière mineure de chaque dépendance (`symfony/translation-contracts` 3.8), et de chaque prérequis de
  développement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `CountryFields` et `KnownCountries`.
- `ValidAddress` et son validateur.
- `AddressColumnType`.
- `PhilAddressBundle`, alias d'extension `phil_address`, avec les clés `default_country` et `format_url`.
- `AddressType` et `AddressTransformer` : le formulaire ne garde que les champs qu'écrit le pays soumis, si bien que
  changer le pays d'une adresse en cours de modification retire les champs cachés de l'autre pays, et qu'une violation
  sur un champ que le formulaire ne montre pas va au formulaire. L'URL du format que le formulaire donne au contrôleur
  demande les champs du destinataire avec `with_recipient`.
- `AddressFormatController` et `config/routes.php` : le point d'accès du format prend sa langue du paramètre de requête
  `locale` que le formulaire écrit dans l'URL, et n'est public qu'alors ; sans lui, la réponse suit la langue de la
  requête et est privée, si bien qu'un cache partagé ne sert jamais les libellés d'une langue à une personne qui en lit
  une autre.
- `AddressExtension`, avec la fonction Twig `address_schema` : des données schema.org pour le JSON-LD. La suggestion
  `twig/twig` nomme les filtres et les fonctions ; le bundle n'a pas de thème de formulaire.
- Le contrôleur Stimulus `address`, dans `assets/`, qui n'applique que la réponse pour le pays encore choisi, et
  déclenche `failed` quand la requête échoue.
- Les libellés et les messages en anglais et en français, dans `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
