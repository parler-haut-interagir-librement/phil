<!-- phil-dev source-sha256=238d2bd30e354b4d4a9fb99bf42db7f8d0cf221b8b7e946d1cb8d08c46bf92e6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/contact` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.4-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Accepte `phil/enums` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-08

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- `InvalidContact::email()` ne copie plus l'entrée dans son message, qui peut aboutir dans un journal : une adresse
  courriel mal tapée est le plus souvent la vraie. Le message dit `The text is not an email address.`, et la nouvelle
  propriété `$input` garde les 100 premiers caractères de l'entrée, pour un formulaire qui la remontre à la personne
  qui l'a tapée. Les autres refus gardent leur message, et leur `$input` est vide.
- `Email::of()` vérifie une adresse par `phil/email-address` plutôt que par le `FILTER_VALIDATE_EMAIL` de PHP sur la
  forme ASCII que donnait `idn_to_ascii()`, comme dans les autres paquets PHIL : le domaine est vérifié par IDNA avec
  les règles STD3 et les contrôles bidi et de liants, et un domaine de premier niveau d'une seule lettre ou fait de
  chiffres seulement est refusé. Une partie entre guillemets avant le @ reste acceptée, car une carte peut en porter
  une. Exige `phil/email-address` 0.1.
- Exige `phil/address` 0.1.1-alpha, dont `DataImporter` n'efface plus les fichiers vers lesquels pointe un lien
  symbolique ; les versions antérieures ne sont plus acceptées.
- Exige `phil/instant-messenger` 0.1.2-alpha, qui ne copie plus un identifiant refusé dans ses messages ; les versions
  antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Corrigé

- La majuscule de ce que `PersonName::sortKey()` garde d'une particule suit les règles de la langue du nom, par
  `symfony/string`, désormais requis : `İbn Sina, Ali` pour un nom turc plutôt que `Ibn Sina, Ali`, `IJ` en néerlandais.

### Sécurité

- Exige `phil/instant-messenger` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ;
  les versions antérieures ne sont plus acceptées.
- Exige `phil/phone` 0.1.2-alpha, qui n'écrit plus le numéro saisi dans les messages de ses exceptions ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `ContactCard`, `Email`, `PhoneLine`, `PhoneRole` ; `VCard`, `SchemaOrg`, `ContactCardArray` ; `ContactException`,
  `InvalidContact` et `UnreadableContact`. `Email::of()` garde toute la partie locale quand mettre le domaine en
  minuscules change sa longueur en octets (`ada@İnfo.com`). `VCard` échappe un retour de chariot seul dans une valeur
  texte, si bien qu'une valeur ne peut pas commencer une nouvelle propriété vCard.
- `PersonName`, le nom d'une personne en ses parties — prénom, autres prénoms, particule, nom de famille, second nom de
  famille, titre de civilité, génération, titre professionnel, culture et ordre —, avec `display()`, `formal()`,
  `sortKey()` et `sortFamily()` ; `NameOrder` ; `NameConvention` et `NameConventions`, l'ordre et la clé de tri des noms
  de chaque culture, testés sur de vrais noms. Le `structuredName` de `ContactCard`, qui donne son nom à la fiche quand
  elle n'en a pas ; `N` dans `VCard`, avec `LANGUAGE`, `SORT-AS` et les composants de la RFC 9554 ; les parties du nom
  dans `SchemaOrg` ; la clé `structuredName` dans `ContactCardArray`, absente des fiches stockées sans elle.
- `JSContactCard`, `JSContactWriter`, `JSContactReader`, `JSContactNotice` et `UnreadableJSContact` : JSContact 1.0 (RFC
  9553) écrit et lu, les adresses postales comme valeurs de `phil/address`, les propriétés que la bibliothèque n'associe
  pas gardées et récrites, un avis pour ce qui est lu mais non gardé ; le lecteur strict et borné en octets, en
  profondeur et en entrées, avec une cible de fuzzing.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `doc/storage.md` dit comment chiffrer une
  fiche stockée avec `#[Encrypted]` et y chercher avec `#[BlindIndexed]` du composant KeyManagement de Symfony.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
