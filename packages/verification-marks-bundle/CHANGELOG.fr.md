<!-- phil-dev source-sha256=262c40bd1ad790888acd3a7dca1d12dca9bd41bf3162d05164b74b8692d8b8ce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/verification-marks-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- Les dépendances de développement prennent `phil/organizations-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Les dépendances de développement prennent `phil/organizations-bundle` 0.5, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les avis des pages sont marqués `data-slot="alert"`, sans la classe `isAlert`, que `phil/ux-css` 0.9 n'a plus. Il leur
  faut `phil/ux-css` 0.8 ou plus : avec une version antérieure, ils perdent leur allure.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/organizations-bundle` 0.4, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilVerificationMarksBundle` et sa configuration `phil_verification_marks` : le magasin et sa connexion, le type de
  sujet, la règle ou ses vérificateurs et porte-parole, le nom d'une preuve de domaine, l'adresse du profil par route ou
  par service, les limites des lectures, le résolveur, l'annuaire des membres, les pages et leur mise en page, la
  période, la grâce, le lot et l'horaire des revérifications, les demandes de vie privée ; une valeur fautive arrête la
  construction du conteneur, tout comme des pages sans protection CSRF ou sans Security.
- `VerificationMarks` de `phil/verification-marks` en service public, sur le magasin configuré, la règle, l'horloge et
  le répartiteur d'événements de Symfony.
- Les preuves : `ProofChecks` lit un site par `SafeProofReader`, sur phil/safe-http avec ses propres limites et son
  User-Agent, et un domaine par ses enregistrements TXT, avec `DnsGetRecordTxt` ou le `TxtRecordsInterface` de
  l'application, puis son fichier ; une lecture qui échoue est `ProofUnreachable`, jamais une preuve absente.
- `ProfileAddressesInterface` et `RouteProfileAddresses` : l'adresse du profil vers laquelle un site renvoie.
- `DbalVerificationMarksStore` : les marques et les défis de domaine dans deux tables Doctrine DBAL, une marque en
  vigueur par déclaration tenue par un index unique même quand deux requêtes la confirment à la fois
  (`StandingMarkExists`), l'insertion dans un point de sauvegarde, les instants en UTC, les identifiants et les
  déclarations comparés octet par octet sur MySQL et MariaDB, les lignes que le bundle n'a pas écrites refusées par
  `StoredMarkUnreadable`.
- `VerificationMarksTables` et `VerificationMarksSchemaListener` : les tables et leurs index décrits une fois et ajoutés
  au schéma que génère l'ORM pour leur connexion.
- Les pages, des formulaires simples avec un jeton CSRF : les marques du membre, un site à confirmer, un domaine à
  prouver avec sa valeur, son enregistrement et son fichier, le compte déclaré automatisé, une marque retirée ; pour les
  vérificateurs et les porte-parole, une marque à accorder, un membre à reconnaître, une marque à révoquer avec une
  raison. Chaque refus de la bibliothèque revient avec son message et son statut.
- Les fonctions Twig `verification_marks()` et `is_automated_account()`, sur un service étiqueté `twig.runtime`, et le
  gabarit `_marks.html.twig`.
- `MemberDirectoryInterface` et `TokenMemberDirectory` : le membre connecté et le membre que nomme un vérificateur.
- Les gabarits Twig et les messages en anglais et en français, dans le domaine `phil_verification_marks`.
- Les revérifications des liens et des domaines dont la vérification est due, les plus anciens d'abord, un lot à la
  fois, une preuve illisible gardée pendant un délai de grâce : le message `RecheckMarks` et son gestionnaire ;
  l'horaire `phil_verification_marks` de symfony/scheduler ; la commande `phil:verification-marks:recheck`.
- `VerificationMarksPrivacy`, avec phil/privacy-bundle : le module `verification_marks` exporte les marques d'un membre
  et celles qu'il a émises ; son effacement, idempotent, retire ses marques et ses défis et retire son nom des autres.
- La recette Flex `recipe/0.1` : le bundle inscrit, sa configuration avec les revérifications à l'heure, ses routes sous
  `/verification`.
- La suite fonctionnelle : les tables par le schéma de l'ORM, un compte déclaré automatisé puis retiré, un domaine
  prouvé par son enregistrement, une adresse privée jamais lue, une marque accordée par un vérificateur.
- La suite d'intégration sur MySQL 8.4 et PostgreSQL 17 : les instants, l'index unique dans une transaction, les
  identifiants distincts par la casse et l'accent, la plus longue déclaration, le tour complet de la bibliothèque.
- La documentation dans `doc/` : installation, configuration, preuves, pages, stockage, points d'extension, tests et
  référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Le fichier de preuve du domaine du site, `/.well-known/<name>.txt`, servi par phil/well-known-bundle avec
  `well_known` : une ligne `<name>=<jeton>` par jeton de la configuration, par hôte ; un `404` sans jeton. La
  construction s'arrête quand phil/well-known-bundle n'est pas inscrit.
- `OrganizationNamesInterface`, `OrganizationsBundleNames` sur le magasin de phil/organizations-bundle quand il est
  inscrit, l'option `organizations` et la fonction Twig `verification_mark_organization()` : une marque d'appartenance
  montre le nom de l'organisation, sinon sa clé. `_marks.html.twig` est documenté comme le gabarit qu'une application
  remplace.
- `ExpiredChallengesInterface` : chaque tour de revérifications retire les défis de domaine expirés, par leur
  expiration indexée ; `RecheckReport::$expiredChallenges` et la commande disent combien.

### Sécurité

- Les cinquante marques en vigueur d'un sujet sont tenues par la table : `standing_slot` donne à chaque marque en
  vigueur une place, de 0 à 49, unique par sujet, si bien que deux requêtes qui lisent le compte en même temps ne
  donnent plus de cinquante et unième marque ; la requête qui perd la dernière place reçoit `MarkLimitReached`.
- Accorder, reconnaître et révoquer sur la page des vérificateurs demandent `IS_AUTHENTICATED_RECENTLY` : une session
  restée ouverte au-delà de `security.recent_authentication_lifetime`, ou un membre retenu, est renvoyé se connecter.
- Un défi de domaine expiré, qui nomme encore un sujet et un domaine, ne reste plus dans la table jusqu'à ce que le sujet
  recommence ou soit effacé.
- Exige `phil/safe-http` 0.5.1-alpha ou plus récent, sa dernière version de sécurité.
