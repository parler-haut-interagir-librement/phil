<!-- phil-dev source-sha256=4412e2f17febcf886a6b8f46135f208d110af7f55f1c9fa36a16e13d92acf8a1 -->
# Stockage

## La table

`phil_ownership_transfers` garde chaque transfert, en attente ou terminé, une ligne chacun :

| Colonne | Type | Ce qu'elle garde |
|---|---|---|
| `id` | chaîne, 26 | L'ULID du transfert, sa clé primaire |
| `resource_type`, `resource_id` | chaîne, 32 et 191 | La ressource |
| `pending_resource` | chaîne, 224, nulle | La clé de la ressource tant que le transfert attend, nulle une fois terminé |
| `from_member`, `to_member` | chaîne, 191, nulle | L'ancien propriétaire et le destinataire ; nuls quand la ressource n'avait pas de propriétaire, ou une fois oubliés |
| `kept_role` | chaîne, 32, nulle | Le rôle que garde l'ancien propriétaire |
| `status` | chaîne, 16 | `pending`, `accepted`, `declined`, `cancelled`, `expired` ou `forced` |
| `offered_at`, `expires_at`, `settled_at` | `datetime_utc_immutable` | Quand il a été offert, jusqu'à quand, quand il a pris fin |
| `settled_by` | chaîne, 191, nulle | Le membre qui l'a terminé, nul quand c'est la bibliothèque |
| `reason` | texte, nul | Pourquoi un administrateur l'a imposé |

Ses index : `pending_resource`, unique ; la ressource et ses offres dans l'ordre ; le destinataire et le statut ;
l'auteur et le statut ; le statut et l'expiration ; le membre qui l'a réglé. Sur MySQL et MariaDB, les identifiants
prennent la collation `utf8mb4_bin`, pour se comparer octet par octet, comme les comparent PostgreSQL et SQLite.

## Une offre en attente par ressource

Toutes les plateformes laissent un index unique tenir plusieurs nuls : `pending_resource`, rempli seulement tant que
l'offre attend, tient une seule offre en attente par ressource. De deux requêtes qui offrent la même ressource en même
temps, la seconde rencontre l'index et reçoit `TransferPending`, comme si elle avait lu la première. L'`INSERT` tourne
dans une transaction à lui — un point de sauvegarde quand celle de l'application est ouverte —, pour que le refus
n'interrompe pas la transaction de l'application sur PostgreSQL.

Un enregistrement lit si la ligne existe, puis la met à jour ou l'insère : MySQL compte les lignes qu'un `UPDATE`
change, pas celles qu'il trouve. Les transferts se lisent dans l'ordre où ils ont été offerts, par instant puis par
identifiant, un ULID qui croît avec le temps. Une ligne que le bundle n'écrit jamais — un statut inconnu, un identifiant
ou un instant mal formé — est refusée par `StoredTransferUnreadable` plutôt que devinée.

Le rôle de l'application demande `SELECT`, `INSERT`, `UPDATE` et `DELETE` sur la table.

## L'expiration

Une offre ne reçoit jamais de réponse une fois son temps écoulé, que quelque chose ait tourné ou non : la bibliothèque
compare l'expiration à chaque lecture. L'expiration termine seulement ces offres dans la table, les plus anciennes
d'abord, mille à la fois, pour que chacune envoie `TransferExpired` et que l'application prévienne le propriétaire. Elle
tourne sur le message `ExpireOffers`, qu'envoie l'horaire `phil_ownership_transfer` à chaque période, et sur la commande
`phil:ownership-transfer:expire`.

## Vie privée

Avec phil/privacy-bundle installé, le module `ownership_transfer` répond aux demandes d'un membre :

- l'export donne chaque transfert que le membre a donné, reçu ou réglé, tel que l'écrit `Transfer::toArray()` ;
- l'effacement annule les offres que le membre a faites ou reçues, puis retire son nom de chaque transfert. Les
  transferts restent, pour que l'historique de chaque ressource garde ses dates et ses statuts pour ses autres
  propriétaires ; le rapport dit `anonymised`. Le relancer ne trouve rien de plus et rapporte la même chose.

La raison d'un transfert imposé est montrée au nouveau propriétaire et donnée dans son export, et l'effacement la
garde : un nom qui y est écrit reste. Le formulaire le dit à l'administrateur.

Quand une ressource est supprimée, l'application appelle `OwnershipTransfers::forgetResource()`, qui retire ses
transferts.
