<!-- phil-dev source-sha256=0177c733e9bf0cbc758a177b1d608ad95264f158f5e227ca503ed739f1c11417 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/settings-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.4-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.4.3-alpha - 2026-12-29

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

## 0.4.2-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

### Sécurité

- Un réglage qui contiendrait un secret est refusé à la construction du conteneur, avec le conseil de le garder dans
  le coffre des secrets de Symfony (`secrets:set`) et de le lire par `%env()%` : celui déclaré `sensitive: true`, ou un
  texte dont la clé nomme un mot de passe, un jeton, une clé, des identifiants ou un DSN. La table des réglages garde
  ses valeurs lisibles, dans ses sauvegardes et ses exportations aussi. Un texte ainsi nommé qui ne contient aucun
  secret se déclare `sensitive: false`.

### Ajouté

- `Settings::source()` et l'énumération `ValueSource` disent d'où vient une valeur : conservée, témoin d'un visiteur
  ou valeur par défaut.
- L'aperçu dit d'où vient chaque valeur, maintenant et une fois enregistrée : un réglage ramené à sa valeur par défaut
  montre la valeur par défaut qui reprend la main. Le gabarit reçoit `current_source` et `proposed_source`, traduits
  en anglais et en français.

### Modifié

- `SettingPreview` prend les provenances de ses deux valeurs, `currentSource` et `proposedSource`, en arguments
  obligatoires.

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core`
  en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne
  sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ;
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-15

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).

### Ajouté

- Les réglages du site dans une interface d'administration EasyAdmin : quand EasyAdminBundle 5.11 ou plus récent est
  enregistré, `SettingsController` greffe la page des réglages du site sur chaque tableau de bord par `#[AdminRoute]`
  (`admin_settings_site` sous un tableau de bord dont la route est `admin`), avec les mêmes sections, les mêmes rôles,
  le même formulaire et le même aperçu, rendue dans `@PhilSettings/easyadmin/layout.html.twig` ; les liens entre les
  sections et les redirections restent sur le tableau de bord. Les routes propres du bundle et les préférences
  fonctionnent comme avant, sans EasyAdmin.
- `SettingsAdmin::menuItem()`, le lien du menu du tableau de bord vers les réglages du site (`MenuItem::linkTo()` sur
  l'action `site`), `SettingsAdmin::siteRoute()` et `SettingsAdmin::dashboardRoute()`, les routes d'une requête.

### Modifié

- `template` est le gabarit des pages hors d'un tableau de bord EasyAdmin ; sur un tableau de bord, les réglages du
  site sont rendus dans `SettingsAdmin::LAYOUT`.
- [Les pages de réglages](doc/fr/pages.md) décrivent les réglages du site dans une interface d'administration
  EasyAdmin.

## 0.2.3-alpha - 2026-12-08

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- `phil_document_attributes()`, dont Twig n'échappe pas la sortie, échappe chaque valeur qu'elle écrit et refuse, avec
  une `LogicException`, un nom qui n'est pas `data-` et un nom qu'une déclaration pourrait donner. Les déclarations
  restreignent déjà les deux aux lettres minuscules, aux chiffres, à `_` et à `-`, donc aucune page ne change ; la
  fonction ne compte plus sur elles seules.

## 0.2.2-alpha - 2026-11-25

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.4, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.2.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node déclare obsolète
  (DEP0205).
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.3 et `phil/privacy-bundle` 0.3, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/service-contracts` 3.8, `symfony/translation-contracts` 3.8) et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4).

## 0.2.0-alpha - 2026-11-18

Les portées, les sujets, les clés et les versions des deux tables se comparent octet par octet sur
MySQL et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/storage.md#mise-à-niveau-depuis-01).

### Modifié

- `SettingTables::configure()` reçoit la plateforme de la connexion comme deuxième argument, et l'écouteur de schéma la
  lui donne : sur MySQL et MariaDB, `scope`, `subject` et `setting_key` de `phil_settings` et `version` de
  `phil_settings_migrations` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`. PostgreSQL et
  SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Corrigé

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, les utilisateurs `Ann` et `ann` partageaient
  une ligne par clé : chacun lisait et écrasait les réglages de l'autre.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `Domain\Setting\SettingDefinition` : la clé d'un réglage, son type (`SettingType` : booléen, entier, texte, choix,
  choix multiples), sa valeur par défaut, ses règles — bornes, longueur, motif, jusqu'à 100 choix —, sa portée (`Scope`
  : utilisateur ou site), sa section, ses clés de traduction, son rôle, si les visiteurs le gardent, son attribut de
  l'élément racine et son ordre ; il vérifie une valeur, avec un motif qu'un formulaire traduit
  (`InvalidSettingValue`), et l'encode et la décode en JSON, une valeur stockée qu'il n'accepte plus étant lue comme
  nulle. `SectionDefinition`, `Keys` et `Ordering`, qui place les déclarations selon `before` et `after`.
- `Domain\ValueObject\Subject`, un utilisateur par identifiant ou le site ; `Domain\Contract\SettingRepository` ; les
  exceptions `SettingsException`, `InvalidSetting` et `UnknownSetting`.
- `Application\SettingCatalog`, les déclarations dans leur ordre, qui refuse une clé en double, une section manquante
  ou un cercle, avec les réglages de l'élément racine tenus à part.
- `Application\Settings` : la lecture typée avec la valeur par défaut — la valeur du site, celle d'un utilisateur,
  celle de l'utilisateur courant ou celle d'un visiteur —, l'aperçu de ce que ferait un enregistrement
  (`SettingPreview`), l'enregistrement de ce qui diffère seulement de la valeur par défaut après vérification de chaque
  valeur, la restauration des valeurs par défaut, l'oubli d'un sujet, une lecture par sujet et par requête, chaque
  valeur décodée une seule fois, et une réinitialisation entre les requêtes ; `Event\SettingsChanged`, fait
  d'identifiants.
- Les migrations des valeurs stockées : `Domain\Contract\SettingMigration` déclarée avec `#[AsSettingMigration]` et sa
  version, ordonnée par `before` et `after` ; les étapes `Step::rename()`, `convert()`, `defaultChanged()` et
  `remove()` ; `Application\Migration\SettingMigrator`, qui applique chaque migration en attente une seule fois dans une
  transaction avec sa version, ou les essaie à blanc ; le port `SettingMigrationStore` ; la commande
  `phil:settings:migrate` et son `--dry-run` ; `SettingMigrationsPass`, qui refuse une version mal formée ou donnée
  deux fois.
- `Application\BuiltInSettings` : les sections général, notifications, vie privée et affichage ; les préférences
  d'affichage — thème, mouvement, contraste, taille du texte —, gardées pour les visiteurs et écrites sur l'élément
  racine ; les préférences de notification — condensé, courriel, Web Push, heures calmes.
- `Application\Visitor\PreferenceCookieFormat`, le témoin borné et tolérant des préférences d'un visiteur, avec sa
  cible de fuzz ; `Application\DocumentAttributes`, les attributs de l'élément racine ; les ports `CurrentUser` et
  `VisitorPreferences`.
- `Infrastructure\Doctrine\DbalSettingRepository` sur la table `phil_settings`, une ligne par sujet et par clé, et la
  table `phil_settings_migrations` des versions appliquées, ajoutées au schéma de l'ORM par `SettingSchemaListener` ;
  `Infrastructure\Memory\InMemorySettingRepository` pour les tests.
- `Infrastructure\Http\SettingsController` : les préférences et les réglages du site, une section par page, affichés
  selon la portée, le visiteur et le rôle, prévisualisés sans enregistrement, enregistrés puis redirigés, refusés par
  un `422` ; `Http\PreferenceCookie`, strictement nécessaire, HTTP seulement et `SameSite=Lax` ; `Form\SettingsForm`,
  un formulaire sans classe par section, ses erreurs traduites, son jeton CSRF sans état ; les gabarits, les routes, et
  les textes en anglais et en français.
- `Infrastructure\Twig\SettingsExtension` : `phil_setting()` et `phil_document_attributes()` ; le contrôleur Stimulus
  `document`, qui applique une préférence d'affichage dès qu'elle est choisie.
- `Infrastructure\Notifications\SettingsNotificationPreferences`, les préférences du bundle de notifications, fixées
  comme celles de ce bundle quand il est installé ; `Infrastructure\Privacy\SettingsPrivacy`, l'exportation et
  l'effacement du bundle de vie privée.
- `PhilSettingsBundle` et sa configuration `phil_settings` ; `#[AsSetting]` et `#[AsSettingSection]`, lus par
  `DeclaredSettingsPass`, qui construit le catalogue à la construction du conteneur et refuse les formulaires sans leur
  protection CSRF.
- Les bancs d'essai des attributs de l'élément racine et du témoin ; une suite fonctionnelle avec SecurityBundle, qui
  se connecte par HTTP Basic, pour les réglages du site et leurs rôles.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_settings.yaml` avec le rôle des
  réglages du site et `config/routes/phil_settings.yaml` avec les préférences et les pages du site.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
