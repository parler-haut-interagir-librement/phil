<!-- phil-dev source-sha256=38f5f8a8d49be366b63d5bff0646ceba627f7744a5ade313b548873f9f151875 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `OwnershipTransfers` | Le service : `offer()`, `accept()`, `decline()`, `cancel()`, `force()`, `expire()`, `find()`, `pendingFor()`, `offersTo()`, `offersFrom()`, `historyOf()`, `exportOf()`, `forgetMember()`, `forgetResource()`. |
| `Transfer` | Un transfert gardé : identifiant, ressource, ancien propriétaire, destinataire, rôle gardé, état, moments de l'offre, de l'expiration et du règlement, qui l'a réglé, raison ; `isPendingAt()`, `settled()`, `involves()`, `withoutMember()`, `toArray()`. |
| `Status` | En attente, accepté, refusé, annulé, expiré ou imposé ; `moved()`. |
| `ResourceRef` | Une ressource de l'application par type et identifiant ; `fromKey()`, `key()`, `equals()`. |
| `Identifier` | Les vérifications des membres, des noms, des identifiants de transfert et des raisons. |
| `Contract\OwnerRegistryInterface`, `InMemoryOwnerRegistry` | Qui possède quoi, et le déplacement d'une ressource ; celui en mémoire ajoute `own()` et `roleOf()`. |
| `Contract\TransferPolicyInterface`, `NamedAdministrators` | Qui reçoit, quels rôles sont gardés, qui impose ; administrateurs et rôles nommés par défaut. |
| `Contract\OwnershipTransferStoreInterface`, `InMemoryOwnershipTransferStore` | Où les transferts sont gardés. |
| `Contract\TransactionInterface` | La transaction qui déplace une ressource et l'enregistre d'un seul tenant. |
| `Event\TransferOffered`, `Event\TransferDeclined`, `Event\TransferCancelled`, `Event\TransferExpired` | Envoyés après qu'une offre est faite, refusée, annulée ou expire, aux seuls identifiants. |
| `Event\OwnershipTransferred` | Envoyé après qu'une ressource a changé de mains, aux seuls identifiants et avec le fait qu'il ait été imposé. |
| `Exception\OwnershipTransferExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidTransfer` | Un identifiant, une ressource, un rôle, une raison, une durée, une limite ou un décalage refusé, ou un transfert au propriétaire lui-même. |
| `Exception\NotOwner` | Le membre ne possède pas la ressource qu'il offre. |
| `Exception\NotAllowed` | Le membre ne peut pas répondre, annuler ou imposer, sans raison donnée. |
| `Exception\RecipientRefused` | La règle refuse le destinataire, sans raison donnée. |
| `Exception\RoleRefused` | À l'acceptation, la règle ne permet plus le rôle offert à l'ancien propriétaire. |
| `Exception\TransferNotFound` | Aucun transfert n'a cet identifiant. |
| `Exception\TransferNotPending` | L'offre n'attend plus de réponse. |
| `Exception\TransferPending` | La ressource est déjà offerte à quelqu'un. |
| `Exception\OfferLimitReached` | Le destinataire a déjà cinquante offres en attente. |
