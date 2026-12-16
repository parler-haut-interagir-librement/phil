<!-- phil-dev source-sha256=20e53f4d6725273cfdadd64fac671526a7f01f275a0569f3ad9364c00f7b1626 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

## Services à donner ou à remplacer

| Service | Par défaut | Pour |
|---|---|---|
| `Phil\OwnershipTransfer\Contract\OwnerRegistryInterface` | aucun : l'application le donne | Dire qui possède une ressource et la déplacer |
| `Phil\OwnershipTransfer\Contract\TransferPolicyInterface` | `NamedAdministrators` sur `administrators` et `kept_roles` | Refuser un destinataire, choisir les rôles gardés, laisser un rôle de l'application imposer |
| `Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface` | `DbalOwnershipTransferStore`, ou `InMemoryOwnershipTransferStore` | Garder les transferts ailleurs |
| `Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface` | `TokenMemberDirectory` | Nommer le membre connecté, et trouver le destinataire depuis un pseudonyme ou un nom d'utilisateur |

Nommez le premier, le deuxième et le quatrième dans la configuration (`owners`, `policy`, `members`), ou faites de
l'interface un alias vers votre service.

## Événements

La bibliothèque envoie ses événements sur le répartiteur d'événements de Symfony, avec des identifiants seulement — le
transfert et la clé de la ressource : `TransferOffered`, `TransferDeclined`, `TransferCancelled`, `TransferExpired` et
`OwnershipTransferred`, dont `forced` dit si un administrateur l'a déplacée. Prévenir le destinataire d'une offre,
prévenir l'ancien propriétaire, rediriger les anciennes adresses d'une ressource et écrire la piste d'audit sont des
écouteurs de l'application sur ces événements.

## Messages

| Message | Traité par | Envoyé par |
|---|---|---|
| `Phil\OwnershipTransferBundle\Application\Message\ExpireOffers` | `ExpireOffersHandler` | L'horaire `phil_ownership_transfer` |

## Gabarits et traductions

Remplacez un gabarit sous `templates/bundles/PhilOwnershipTransferBundle/`, ou donnez aux pages votre mise en page par
`layout`. Les messages sont dans le domaine `phil_ownership_transfer`.
