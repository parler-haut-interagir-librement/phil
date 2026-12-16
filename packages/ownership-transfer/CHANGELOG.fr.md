<!-- phil-dev source-sha256=c2665672eef31709860a9817efd574dff1eaf54dd27346f0c638754a6a8635fa -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ownership-transfer` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `OwnershipTransfers`, le service : `offer()`, `accept()`, `decline()`, `cancel()`, `force()`, `expire()`, `find()`,
  `pendingFor()`, `offersTo()`, `offersFrom()`, `historyOf()`, `exportOf()`, `forgetMember()` et `forgetResource()` ;
  une offre attend sept jours par défaut, d'une heure à trente jours au choix de l'application ; une offre par
  ressource, cinquante en attente par destinataire, lectures de 1 à 1 000.
- Les offres vérifiées de nouveau à l'acceptation : une offre dont l'auteur ne possède plus la ressource est annulée,
  et la règle est consultée de nouveau sur le destinataire.
- Les transferts imposés par un administrateur avec une raison de 1 à 500 caractères, ressources sans propriétaire
  comprises ; l'offre qui attend sur la ressource est annulée.
- `Transfer`, un transfert gardé : son identifiant, un ULID, sa ressource, son ancien propriétaire, son destinataire,
  le rôle gardé, son état, les moments de l'offre, de l'expiration et du règlement, qui l'a réglé et la raison d'un
  transfert imposé ; `isPendingAt()`, `settled()`, `involves()`, `withoutMember()`, `toArray()`.
- `Status` : en attente, accepté, refusé, annulé, expiré et imposé ; `moved()`.
- `ResourceRef`, une ressource de l'application par type et identifiant, jamais copiée ; `fromKey()`, `key()`,
  `equals()`.
- `Identifier`, les vérifications des membres, des noms, des identifiants de transfert et des raisons.
- `Contract\OwnerRegistryInterface`, le relevé que tient l'application de qui possède quoi, et
  `InMemoryOwnerRegistry`.
- `Contract\TransferPolicyInterface`, qui peut recevoir, quels rôles un ancien propriétaire peut garder, qui peut
  imposer ; et `NamedAdministrators`, le défaut, à partir de listes d'administrateurs et de rôles.
- `Contract\OwnershipTransferStoreInterface` et `InMemoryOwnershipTransferStore`.
- Les événements `TransferOffered`, `TransferDeclined`, `TransferCancelled`, `TransferExpired` et
  `OwnershipTransferred`, aux seuls identifiants.
- Les exceptions `InvalidTransfer`, `NotOwner`, `NotAllowed`, `RecipientRefused`, `TransferNotFound`,
  `TransferNotPending`, `TransferPending` et `OfferLimitReached`, sous
  `Exception\OwnershipTransferExceptionInterface`.
- Le banc `OwnershipTransfersBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
