<!-- phil-dev source-sha256=c01197604e92bfd72b74bbf63509d25618d644b4db88583c340f260f26be59ed -->
# Patreon

L'adaptateur lit seulement l'API v2 de Patreon : l'API v1 est retirée.

## Un membre

`PatreonMember` lit une ressource de membre, telle qu'un webhook l'envoie et telle que la liste des membres de la
campagne la rend. Il exige les champs nommés dans `PatreonMember::FIELDS` et la relation `currently_entitled_tiers` ;
tout autre champ est ignoré, si bien que la bibliothèque ne manipule jamais le nom ni l'adresse courriel d'un soutien.

| `patron_status` | `last_charge_status` | État |
|---|---|---|
| `active_patron` | autre que ci-dessous | `Active` |
| `declined_patron` | autre que ci-dessous | `Lapsed` |
| `former_patron` | autre que ci-dessous | `Cancelled` |
| tout | `Refunded`, `Refunded by Patreon`, `Fraud` | `Revoked` |
| null | tout | `None`, un abonné qui n'a jamais payé |

Les niveaux sont les identifiants de `currently_entitled_tiers` ; un palier listé deux fois est refusé.

## La période payée

| État | Fin de la période payée |
|---|---|
| `Active` | `next_charge_date`, sinon le dernier paiement réussi plus sa cadence |
| `Lapsed` | Le dernier paiement réussi plus sa cadence ; après un paiement refusé, le jour où il a échoué |
| `Cancelled` | Le dernier paiement réussi plus sa cadence |

Le dernier paiement compte seulement quand `last_charge_status` vaut `Paid`, et la cadence est `pledge_cadence`, de 1 à
12 mois. Un mois ajouté au 31 finit le dernier jour d'un mois plus court. Tout autre cas laisse la fin inconnue.

## Les webhooks

Patreon signe chaque corps avec le secret du webhook, en HMAC-MD5 hexadécimal, dans `X-Patreon-Signature`, et nomme
l'événement dans `X-Patreon-Event`. MD5 est le choix de Patreon ; la comparaison se fait en temps constant.

| Événement | Lu comme |
|---|---|
| `members:create`, `members:update`, `members:pledge:create`, `members:pledge:update` | L'adhésion telle qu'envoyée |
| `members:delete`, `members:pledge:delete` | L'adhésion telle qu'envoyée, une adhésion active comme annulée |
| Tout autre, comme `posts:publish` | Ignoré une fois signé |

## La liste des membres de la campagne

`PatreonMembers` demande des pages de 500 membres, suit `links.next` seulement tant qu'il reste sur
`https://www.patreon.com/api/oauth2/v2/`, ne suit pas les redirections, attend 10 secondes par défaut et s'arrête
après 1000 pages. Patreon permet 100 requêtes par minute par jeton.
