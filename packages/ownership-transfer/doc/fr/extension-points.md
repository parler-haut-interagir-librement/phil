<!-- phil-dev source-sha256=50010c48d9ee19233f62d0a2fa03a7f11b7d1d053bbfae941c40fc706979423b -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faire |
|---|---|
| Garder les transferts ailleurs | Implémentez `Contract\OwnershipTransferStoreInterface` et passez-le à `OwnershipTransfers`. |
| Dire qui possède quoi, et déplacer une ressource | Implémentez `Contract\OwnerRegistryInterface` et passez-le à `OwnershipTransfers`. |
| Décider qui reçoit, quels rôles sont gardés et qui impose | Implémentez `Contract\TransferPolicyInterface` et passez-le à `OwnershipTransfers`. |
| Choisir combien de temps une offre attend | Passez une durée ISO 8601, de `PT1H` à `P30D`, par l'argument `lifetime` de `OwnershipTransfers`. |
| Déplacer une ressource et l'enregistrer d'un seul tenant | Implémentez `Contract\TransactionInterface` sur la base de données et passez-le par l'argument `transaction` de `OwnershipTransfers`. |
| Prévenir le destinataire, le propriétaire ou l'ancien propriétaire | Écoutez les événements sur le répartiteur PSR-14. |
| Rediriger les anciennes adresses, écrire la piste d'audit | Écoutez `Event\OwnershipTransferred`. |
| Demander au propriétaire de s'authentifier de nouveau | Vérifiez-le avant d'appeler `offer()`, avec la sécurité de l'application. |
| Figer le temps | Passez une horloge PSR-20. |

## Implémenter le magasin

- Indexez les transferts par identifiant, par ressource, par destinataire et par auteur, avec l'état ; rendez les
  transferts d'une ressource dans l'ordre des offres.
- `pendingFor()` trouve le transfert en attente d'une ressource : une clé unique sur la ressource, limitée aux
  transferts en attente, en garde un au plus.
- `pendingTo()` et `pendingFrom()` donnent les transferts en attente, expirés compris, la plus ancienne offre d'abord :
  la bibliothèque les termine tous quand un membre est oublié.
- `waitingTo()` et `waitingFrom()` donnent ceux qui expirent après un moment donné, la plus ancienne offre d'abord.
  Comparez l'expiration dans la requête, avant la limite : une page d'offres expirées cacherait sinon celles qui
  attendent.
- `pendingExpiredAt()` donne les transferts en attente dont l'expiration tombe à un moment donné ou avant, la plus
  proche d'abord : indexez l'état et l'expiration.
- `involving()` donne les transferts qu'un membre a faits, reçus ou réglés ; `forgetMember()` met ces noms à null et
  garde les transferts ; `forgetResource()` supprime les transferts d'une ressource.
- La bibliothèque vérifie chaque identifiant, chaque borne et chaque droit avant d'appeler le magasin : le magasin
  garde ce qu'on lui donne.

## Implémenter le registre des propriétaires

- `ownerOf()` donne le membre qui possède la ressource, ou null.
- `transfer()` fait du destinataire le propriétaire et, quand un rôle est donné, le laisse à l'ancien propriétaire ;
  sans rôle, l'ancien propriétaire ne garde aucun accès par la propriété. La bibliothèque l'appelle une fois par
  transfert, avant d'enregistrer le transfert : écrivez sur la connexion de la `transaction` donnée, et les deux ont
  lieu ou aucune.
