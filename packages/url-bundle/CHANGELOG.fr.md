<!-- phil-dev source-sha256=15d27c7b96637986b4b0f36864b06f4a7e7f7ac51c6278b00fcbc85c339b5ecf -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/url-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `link_tag()` écrit le genre international d'une adresse web dans `data-url-type`, `youtube` ou `mastodon`, la valeur
  de son `KnownUrlType`, dont la feuille `social.css` de `phil/ux-css` peint l'icône dans la couleur de la marque ; un
  site web, une adresse courriel ou un numéro de téléphone n'en porte aucun.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `LinkType`, le champ d'un lien tel qu'un rédacteur le règle, vers et depuis un `Link` : une adresse web, une adresse
  courriel, un numéro de téléphone, un message texte, ou un genre de l'application — une page, un fichier — par un
  service qui implémente `LinkKind` ; son texte, une nouvelle fenêtre, un titre, un nom pour les lecteurs d'écran, un
  téléchargement et une ancre. `link_tag()` l'écrit en balise `<a>` entière, chaque attribut échappé,
  `rel="noopener noreferrer"` avec une nouvelle fenêtre.
- `phil_url.trusted_origins` et le service `TrustedRedirects` : un formulaire ne redirige que vers les pages du site
  lui-même et vers ces origines.
- `phil_url.locale_origins`, le service `LocaleOrigins` et `canonical_url()` : l'adresse canonique d'une page sur le
  domaine de sa langue, quel que soit le domaine qui l'a servie.
- `campaign_url`, les liens du site lui-même marqués des paramètres `utm_*` d'une campagne.
- `phil_url.public_suffix_list` et le service `PublicSuffixList`, tirés de la liste que l'application tient à jour.
- L'option `strip_tracking` de `TypedUrlType`, `phil_url.link.strip_tracking` et `phil_url.tracking_parameters` : les
  paramètres de pistage retirés des adresses gardées.

### Modifié

- Exige `phil/url` 0.3, la version mineure qui sort avec lui, et aucune plus ancienne.
- Accepte `phil/enums` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/form` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `Url` est associée à `phil_url`, de sorte que son `#[ORM\Column]` ne nomme aucun type : le
  bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après celui de
  l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.3-alpha - 2026-11-18

### Ajouté

- La clé de configuration `phil_url.column_type`, `null` par défaut : `null` enregistre le type de colonne `phil_url`
  quand `doctrine/dbal` et DoctrineBundle sont installés, `true` les exige et refuse de construire le conteneur, en
  nommant le paquet manquant, quand l'un est absent, `false` ne l'enregistre jamais.

### Corrigé

- Le bundle démarre sans `doctrine/dbal` : `PhilUrlBundle::boot()` et `shutdown()` ne touchent `UrlColumnType` que si ce
  paquet est installé, et le type de colonne n'est enregistré qu'alors. `doctrine/dbal` reste une suggestion.

## 0.1.2-alpha - 2026-11-15

### Corrigé

- `PhilUrlBundle::shutdown()` remet `UrlColumnType::allowLocalhost()` à `false` : un noyau démarré après un autre qui
  permettait `localhost`, ou un test qui s'exécute après lui dans le même processus, n'hérite plus de son réglage.

## 0.1.1-alpha - 2026-11-11

### Ajouté

- La clé de configuration `phil_url.allow_localhost`, `false` par défaut, aussi un paramètre du conteneur : `true`, en
  développement et en test, laisse `TypedUrlType`, `UrlOfTypeValidator`, `UrlColumnType` et `UrlExtension` lire
  `localhost` et les noms sous `.localhost` ; une adresse IP et tout autre nom seul restent refusés. Chacun la prend
  comme `allowLocalhost`, `TypedUrlTransformer` aussi ; `UrlColumnType::allowLocalhost()` est réglé au démarrage du
  bundle.

### Modifié

- Le paquet exige `phil/url` 0.1.3, qui refuse les noms sous `.localhost` à moins qu'ils soient permis.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `AcceptedUrlTypes`, les sortes acceptées en ensembles d'enums.
- `UrlColumnType` (`phil_url`).
- `PhilUrlBundle`, alias d'extension `phil_url`.
- `UrlExtension`.
- `TypedUrlType` et `TypedUrlTransformer`.
- `UrlOfType`, dont le `@param` nomme l'`EnumSet` qu'il accepte, et son validateur.
- Les messages en anglais et en français, dans `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
