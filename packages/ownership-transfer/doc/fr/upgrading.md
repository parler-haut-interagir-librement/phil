<!-- phil-dev source-sha256=fb9e6f292b95cbc85ec8bc7d3ef14eb18fcc15e0664824efc3db4ba4fac045c3 -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

## De la 0.2 à la 0.3

`accept()` consulte de nouveau `mayKeep()` et lève `RoleRefused` quand le rôle offert n'est plus permis : une
application qui l'appelle l'attrape, et une règle à vous s'attend à la question à l'acceptation. L'offre attend encore ;
son auteur l'annule et en fait une autre.

## De la 0.1 à la 0.2

- **Un magasin de l'application** ajoute `waitingTo()` et `waitingFrom()` : les offres en attente faites à un membre, ou
  par lui, qui expirent après le moment donné, la plus ancienne d'abord. Comparez l'expiration dans la requête, avant la
  limite. `InMemoryOwnershipTransferStore` et le magasin de `phil/ownership-transfer-bundle` 0.2 les ont.
- **La transaction.** Passez un `Contract\TransactionInterface` par l'argument `transaction` d'`OwnershipTransfers` quand
  le registre des propriétaires et le magasin écrivent dans la même base de données : voir
  [Transferts](transfers.md#répondre). Sans lui, rien ne change.
- **L'ordre des événements.** Quand un transfert imposé termine une offre en attente, `OwnershipTransferred` vient
  maintenant avant `TransferCancelled` ou `TransferExpired`. Un écouteur qui comptait sur l'ordre d'avant change.
- **L'offre d'un ancien propriétaire** est annulée, avec `TransferCancelled`, quand le nouveau fait la sienne ; avant,
  `offer()` levait `TransferPending`.
