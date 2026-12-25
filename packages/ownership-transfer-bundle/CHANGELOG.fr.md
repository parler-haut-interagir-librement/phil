<!-- phil-dev source-sha256=c5d6e870b1c8a4946d761ae70eb811921d2efb8fd620e25adaabd98b7698da39 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ownership-transfer-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- Les avis des pages sont marqués `data-slot="alert"`, sans la classe `isAlert`, que `phil/ux-css` 0.9 n'a plus. Il leur
  faut `phil/ux-css` 0.8 ou plus : avec une version antérieure, ils perdent leur allure.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Un test tient la page des offres à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne. Les
  dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-18

### Modifié

- La recette Flex dit d'écrire le registre des propriétaires qu'elle nomme, sans lequel le conteneur ne se construit
  pas.

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `PhilOwnershipTransferBundle` et sa configuration `phil_ownership_transfer` : le magasin et sa connexion, le registre
  des propriétaires, la règle ou ses administrateurs et rôles gardés, la durée d'une offre, l'annuaire des membres, le
  mode sudo, les pages et leur mise en page, l'horaire de l'expiration, les demandes de vie privée ; une valeur fausse
  arrête la construction du conteneur, comme une application sans registre des propriétaires.
- `OwnershipTransfers` de `phil/ownership-transfer` comme service public, sur le magasin configuré, le registre des
  propriétaires de l'application, la règle, l'horloge et le répartiteur d'événements de Symfony.
- `DbalOwnershipTransferStore` : les transferts dans une table Doctrine DBAL, une offre en attente par ressource tenue
  par un index unique même quand deux requêtes l'offrent en même temps (`TransferPending`), l'insertion dans un point de
  sauvegarde, les instants en UTC, les identifiants comparés octet par octet sur MySQL et MariaDB, les lignes que le
  bundle n'a pas écrites refusées par `StoredTransferUnreadable`.
- `OwnershipTransferTables` et `OwnershipTransferSchemaListener` : la table et ses index décrits une fois et ajoutés au
  schéma que génère l'ORM pour leur connexion.
- Les pages, des formulaires simples avec un jeton CSRF : les offres du membre, une offre à accepter, refuser ou, pour
  son auteur seul, annuler ; la page d'une ressource pour son propriétaire, avec l'offre en attente, le formulaire
  d'offre et l'historique ; le formulaire par lequel un administrateur impose, avec une raison. La page d'une ressource,
  l'offre et le transfert imposé passent par le mode sudo de Symfony (`IS_AUTHENTICATED_RECENTLY` ou
  `IS_AUTHENTICATED_VERY_RECENTLY`), dont le refus lance une réauthentification par le pare-feu ; chaque refus de la
  bibliothèque revient avec son message et son statut.
- `MemberDirectoryInterface` et `TokenMemberDirectory` : le membre connecté et le destinataire que nomme un propriétaire.
- Les gabarits en Twig et les messages en anglais et en français, dans le domaine `phil_ownership_transfer`.
- L'expiration des offres dont le temps est écoulé : le message `ExpireOffers`, qui ne porte rien, et son gestionnaire ;
  l'horaire `phil_ownership_transfer` de symfony/scheduler ; la commande `phil:ownership-transfer:expire`.
- `OwnershipTransferPrivacy`, avec phil/privacy-bundle : le module `ownership_transfer` exporte les transferts d'un
  membre ; son effacement, idempotent, annule ses offres et retire son nom de l'historique.
- La recette Flex `recipe/0.1` : le bundle inscrit, sa configuration avec l'expiration à l'heure, ses routes sous
  `/transfers`.
- La suite fonctionnelle : la table depuis le schéma de l'ORM, une offre faite et acceptée par les formulaires, un
  transfert imposé, une session trop ancienne envoyée se reconnecter avant une offre.
- La suite d'intégration sur MySQL 8.4 et PostgreSQL 17 : instants, l'index unique dans une transaction, identifiants
  distincts par la casse et l'accent, le tour complet de la bibliothèque.
- La documentation dans `doc/` : installation, configuration, pages, stockage, points d'extension, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
