<!-- phil-dev source-sha256=27d34a9b00c2981aa01526421cc5fef2dca0b1f07fff5a221ff1d1900b526d45 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ownership-transfer` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Sécurité

- `accept()` redemande à la règle si l'ancien propriétaire peut garder le rôle offert, et lève la nouvelle
  `RoleRefused` sinon : un rôle retiré pendant l'attente était donné quand même. L'offre attend toujours. Voir
  [Mise à niveau](doc/fr/upgrading.md#de-la-02-à-la-03).

### Corrigé

- Oublier un membre note les offres dont le délai était passé comme expirées, et non annulées.
- Un transfert imposé envoie l'événement de l'offre qu'il a close même si un écouteur d'`OwnershipTransferred` échoue.

## 0.2.0-alpha - 2026-12-26

### Ajouté

- `Contract\TransactionInterface`, le dernier argument, facultatif, d'`OwnershipTransfers` : `accept()` et `force()`
  déplacent la ressource et enregistrent le transfert dans une même transaction, et envoient les événements une fois
  celle-ci validée.
- **Rupture.** `OwnershipTransferStoreInterface` gagne `waitingTo()` et `waitingFrom()`, qu'implémente un magasin de
  l'application. Voir [Mise à niveau](doc/fr/upgrading.md#de-la-01-à-la-02).

### Modifié

- **Rupture.** Un transfert imposé envoie `OwnershipTransferred` avant l'événement de l'offre qu'il termine, et non
  après.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un transfert imposé est enregistré, avec l'administrateur et la raison, avant l'envoi de tout événement : un écouteur
  de `TransferCancelled` qui échouait faisait perdre les deux, alors que la ressource avait changé de mains.
- L'offre d'un ancien propriétaire ne bloque plus le propriétaire de la ressource : elle est annulée quand il fait la
  sienne.
- Les offres expirées que `expire()` n'a pas encore terminées ne cachent plus celles qui attendent dans `offersTo()` et
  `offersFrom()`, et ne lèvent plus la limite de cinquante offres par destinataire.
- Une raison de plusieurs lignes envoyée par un navigateur est acceptée : ses sauts de ligne, CRLF ou CR, deviennent
  `\n`, et comptent pour un caractère.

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
