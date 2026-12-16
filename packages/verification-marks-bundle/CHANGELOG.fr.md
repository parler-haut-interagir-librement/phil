<!-- phil-dev source-sha256=03987105c414c4966582c8451142488e6a60a341e2ca1de71f3487c4dc7c9331 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/verification-marks-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Sécurité

- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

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
- Les fonctions Twig `verification_marks()` et `is_automated_account()`, et le gabarit `_marks.html.twig`.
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
