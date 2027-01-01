<!-- phil-dev source-sha256=18c7ecfc4a2f118d7d62dae98ef21695b12c61250cef948cff299afd529bbbb1 -->
# Transferts

Un transfert fait passer une ressource d'un membre à un autre. La ressource est un `ResourceRef` : son type, comme
`page`, `course`, `group` ou `order`, et son identifiant dans ce type. La bibliothèque ne copie jamais la ressource et
ne garde jamais qui la possède : le registre des propriétaires de l'application s'en charge.

## Offrir

Seul le propriétaire offre, à tout autre que lui-même, avec le rôle qu'il garde une fois que la ressource a changé de
mains, ou aucun :

```php
$offer = $transfers->offer(new ResourceRef('course', $courseId), $ownerId, $recipientId, 'editor');

$offer->expiresAt;     // seven days from now, unless the application chose another lifetime
```

Demandez au propriétaire de s'authentifier de nouveau avant l'offre, comme le fait le mode sudo de Symfony : celui qui
a donné une ressource ne peut pas revenir en arrière.

Une offre est refusée quand :

- le membre ne possède pas la ressource (`NotOwner`), ou que le destinataire est le propriétaire (`InvalidTransfer`) ;
- le rôle n'est pas l'un de ceux que permet la règle (`InvalidTransfer`) ;
- le propriétaire a déjà offert la ressource à quelqu'un (`TransferPending`) : il annule d'abord cette offre. Une offre
  expirée cède la place, et est enregistrée comme expirée ; celle d'un ancien propriétaire aussi, enregistrée comme
  annulée ;
- la règle refuse le destinataire (`RecipientRefused`) ;
- le destinataire a déjà cinquante offres qui attendent sa réponse (`OfferLimitReached`).

## Répondre

```php
$transfers->offersTo($memberId);                // the offers waiting for the member, the oldest first
$transfers->accept($transferId, $memberId);     // the resource changes hands
$transfers->decline($transferId, $memberId);    // the resource stays with its owner
$transfers->cancel($transferId, $ownerId);      // the owner withdraws the offer
```

Seul le destinataire accepte ou refuse, seul l'auteur de l'offre l'annule (`NotAllowed`). Une offre ne reçoit qu'une
réponse : une offre acceptée, refusée, annulée ou expirée lève `TransferNotPending`. À l'acceptation, la bibliothèque
vérifie de nouveau que :

- l'auteur de l'offre possède toujours la ressource ; sinon, l'offre est annulée et `TransferNotPending` est levée ;
- la règle laisse toujours le destinataire la recevoir ; sinon, `RecipientRefused` est levée et l'offre attend
  encore, si bien que le destinataire peut l'accepter une fois autorisé ;
- la règle permet toujours à l'ancien propriétaire de garder le rôle offert ; sinon, `RoleRefused` est levée et l'offre
  attend encore : son auteur l'annule et en fait une autre.

La bibliothèque appelle alors une fois le registre des propriétaires, qui fait du destinataire le propriétaire et
laisse à l'ancien propriétaire le rôle offert, puis enregistre le transfert comme accepté. Quand le registre lève une
exception, rien n'est enregistré.

L'écriture du registre et celle du magasin vont dans une même transaction de la base de données, pour que les deux aient
lieu ou aucune. Passez un `Contract\TransactionInterface` par l'argument `transaction` d'`OwnershipTransfers` :
`accept()` et `force()` y font ces écritures, et envoient les événements une fois la transaction validée. N'entourez pas
plutôt tout l'appel : une offre trouvée expirée ou dépassée est enregistrée comme terminée avant que
`TransferNotPending` soit levée, et votre transaction l'annulerait.

## Imposer

Un administrateur qui traite une demande — un propriétaire parti, une commande achetée pour quelqu'un d'autre —
déplace une ressource sans offre, et dit pourquoi en 1 à 500 caractères :

```php
$transfers->force($resource, $administratorId, $recipientId, 'The teacher left the school; request 1234.', 'viewer');
```

Seuls les membres que permet la règle imposent un transfert (`NotAllowed`) ; par défaut, personne. Le destinataire ne
doit pas déjà posséder la ressource (`InvalidTransfer`), et la règle peut le refuser (`RecipientRefused`). Une
ressource sans propriétaire peut être donnée ainsi ; le rôle est alors ignoré. Une offre qui attend sur la ressource
est annulée. L'événement dit que le transfert a été imposé, pour que l'application prévienne l'ancien propriétaire.

Le transfert est enregistré, avec l'administrateur et la raison, avant l'envoi de tout événement :
`OwnershipTransferred` d'abord, puis celui de l'offre terminée. Un écouteur qui échoue ne défait aucun
des deux enregistrements et n'empêche pas le second événement de partir.

Le nouveau propriétaire lit la raison, et `exportOf()` la lui donne ; elle reste quand un membre est oublié. Demandez à
l'administrateur de n'y nommer personne.

## États

| État | Sens |
|---|---|
| `Pending` | Offert, en attente de la réponse du destinataire jusqu'à son expiration. |
| `Accepted` | Le destinataire a accepté : la ressource a changé de mains. |
| `Declined` | Le destinataire a refusé. |
| `Cancelled` | Retiré par son auteur, ou par la bibliothèque quand la ressource a changé de mains autrement ou qu'un membre a été oublié. |
| `Expired` | Aucune réponse n'est venue avant l'expiration. |
| `Forced` | Un administrateur a déplacé la ressource sans offre : elle a changé de mains. |

`Status::moved()` dit si la ressource a changé de mains. Une offre dont le temps est écoulé ne reçoit jamais de
réponse, que son état ait été mis à jour ou non : `pendingFor()`, `offersTo()` et `offersFrom()` la laissent de côté,
et y répondre l'enregistre comme expirée. Une tâche planifiée appelle `expire()` pour enregistrer les offres expirées,
mille à la fois, et envoyer leurs événements.

## La règle

`Contract\TransferPolicyInterface` répond à trois questions, et ses raisons lui restent :

- `mayReceive()` : le membre peut-il devenir propriétaire de la ressource ? Une application refuse, par exemple, le
  membre qui a déjà une commande active, ou celui qui a atteint le nombre de groupes qu'il peut posséder. Elle est
  consultée quand l'offre est faite, quand elle est acceptée et quand un transfert est imposé.
- `mayKeep()` : l'ancien propriétaire peut-il garder ce rôle sur la ressource ? Elle est consultée quand l'offre est
  faite, quand elle est acceptée et quand un transfert est imposé.
- `mayForce()` : le membre peut-il déplacer la ressource sans offre ?

`NamedAdministrators`, le défaut, laisse quiconque recevoir une ressource, permet les rôles nommés (`editor` et
`viewer` à moins d'en donner d'autres) et ne laisse imposer un transfert qu'aux administrateurs nommés.

## Historique et lectures

```php
$transfers->historyOf($resource);       // every transfer of the resource, in the order they were offered
$transfers->pendingFor($resource);      // the offer waiting on it, if any
$transfers->offersFrom($memberId);      // the offers the member made that still wait
$transfers->find($transferId);
```

Les lectures donnent de 1 à 1 000 transferts, 100 par défaut ; l'historique prend un décalage.

## Les données d'un membre

`exportOf()` donne chaque transfert qu'un membre a fait, reçu ou réglé, en valeurs simples avec les dates en ISO 8601.
`forgetMember()` annule les offres encore en attente que le membre a faites ou reçues, note comme expirées celles dont
le délai est passé, puis retire son nom de chaque transfert : les transferts restent, si bien que l'historique de chaque
ressource garde ses dates et ses états. `forgetResource()` retire chaque transfert d'une ressource que l'application a
supprimée.

## Événements

Chaque événement porte l'identifiant du transfert et la clé de la ressource (`type:id`), rien de plus :

| Événement | Envoyé après |
|---|---|
| `TransferOffered` | Une offre a été faite : prévenir le destinataire. |
| `TransferDeclined` | Le destinataire a refusé : prévenir le propriétaire. |
| `TransferCancelled` | Une offre a été annulée : prévenir le destinataire. |
| `TransferExpired` | Une offre a expiré sans réponse. |
| `OwnershipTransferred` | La ressource a changé de mains ; `forced` dit si un administrateur l'a imposé. Prévenir l'ancien propriétaire, rediriger les anciennes adresses de la ressource, écrire la piste d'audit. |

## Bornes

| Borne | Valeur |
|---|---|
| Durée d'une offre | 7 jours par défaut, d'une heure à 30 jours |
| Offres qui attendent un même destinataire | 50 |
| Offres qui attendent sur une même ressource | 1 |
| Transferts par lecture | 1 à 1 000, 100 par défaut |
| Raison d'un transfert imposé | 1 à 500 caractères, sans caractère de contrôle autre que les sauts de ligne, gardés et comptés comme `\n`, et les tabulations |
| Identifiants des membres et des ressources | 1 à 191 octets d'UTF-8 imprimable, jamais une adresse courriel |
| Types de ressource et rôles | 1 à 32 lettres minuscules, chiffres, `_` ou `-`, commençant par une lettre |
