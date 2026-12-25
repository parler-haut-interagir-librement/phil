<!-- phil-dev source-sha256=2afa7f80d06d946353af253a79e78a9fbf428eb1fc7d51aab96ab718a9474b2e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/easy-read-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilEasyReadBundle` et sa configuration `phil_easy_read` : le magasin, la connexion et le préfixe des tables ; les
  approbations de lecteurs qu'exige une version en facile à lire, de 1 à 20 ; les langues du formulaire du brouillon ;
  les règles du vérificateur, les limites par niveau de celles qui mesurent, et les règles du style maison par
  service ; la voix passive laissée de côté par défaut, puisqu'elle trouve aussi les verbes de mouvement qui prennent
  « être » ; l'adresse du logo du facile à lire.
- `EasyRead` et `Checker` de `phil/easy-read` en services publics, sur l'horloge de Symfony et son répartiteur
  d'événements.
- `DbalEasyReadStore` et `EasyReadTables` : les versions et les relectures de leur ronde en cours dans deux tables de
  Doctrine DBAL, une seule version validée par contenu, niveau et langue sous un index unique, `ValidationConflict`
  quand une relecture concurrente en a validé une autre d'abord ; les identifiants en `utf8mb4_bin` et le texte en
  MEDIUMTEXT sur MySQL ; `StoredVersionUnreadable` pour une ligne que le bundle n'écrit jamais.
  `EasyReadSchemaListener` ajoute les tables au schéma de l'ORM.
- `DraftType`, `ReviseType`, `JustificationsType` et `ReviewType`, les formulaires du déroulement, chacun donnant ce
  que prend une méthode de `EasyRead` et vérifiant les bornes de la bibliothèque sur chaque champ ; `LinesTransformer`
  et `FormErrors`.
- `phil_easy_read_current()`, `phil_easy_read_logo()` et le gabarit `@PhilEasyRead/version.html.twig` : la version
  validée à côté de sa source, dans sa langue, avec le logo seulement sur une version en facile à lire que ses lecteurs
  ont approuvée.
- Les traductions du domaine `phil_easy_read`, en anglais et en français.
- `EasyReadPrivacy`, l'export et l'effacement de `phil/privacy-bundle` : les versions d'un membre sans les autres
  membres qu'elles nomment, et son nom retiré des versions et des relectures.
- La recette Flex.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Sécurité

- Refuse `symfony/form` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.
