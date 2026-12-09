<!-- phil-dev source-sha256=75fec02f80e025727c18ca0c8399c72ed3257134521bf74c90558aca6852aad7 -->
# Listes

Une liste est tenue par un membre, son **propriétaire**, et contient d'autres membres. La bibliothèque désigne les
membres par l'identifiant stable que leur donne l'application (1 à 191 octets d'UTF-8 imprimable, jamais une adresse
courriel) et les listes par un ULID qu'elle crée, 26 caractères en base 32 majuscule.

## Ce que contient une liste

| Champ | Ce que c'est | Par défaut |
|---|---|---|
| `title` | 1 à 100 caractères sur une ligne, sans espaces autour, sans caractère de contrôle | obligatoire |
| `description` | Au plus 500 caractères, sans espaces autour, sauts de ligne permis, aucun autre caractère de contrôle ; `\r\n` devient `\n` | vide |
| `visibility` | `private` ou `shared` | `private` |
| `exclusive` | Si les publications des membres quittent le fil d'accueil du propriétaire, pour se lire dans la liste | `false` |
| `replies_policy` | Les réponses que montre le fil de la liste : `followed` (à quiconque le propriétaire suit), `list` (aux membres de la liste), `none` | `list` |

`ListDefinition` porte ces champs, et `UserList` y ajoute l'identifiant, le propriétaire, et les moments où la liste a
été créée et modifiée pour la dernière fois. Les membres se lisent à part : on ne charge pas une liste de 5 000 membres
pour montrer son titre.

`exclusive` et `replies_policy` sont des choix du propriétaire ; la fonctionnalité qui compose les fils les lit. La
bibliothèque lui rassemble les membres des listes exclusives et lui laisse les fils.

## Qui voit une liste

- Une liste **privée** n'est vue que par son propriétaire : `get()` et `members()` lèvent `Exception\ListNotFound`
  pour tout autre, connecté ou non, avec le même message que pour une liste qui n'existe pas. Son existence n'est
  jamais révélée.
- Une liste **partagée** est vue par quiconque a son adresse, connecté ou non (un spectateur `null`), et
  `sharedListsOf()` donne les listes partagées d'un membre pour son profil.

Personne d'autre que le propriétaire ne modifie une liste, partagée ou non : `update()`, `delete()`, `add()`,
`addMany()`, `remove()` et `recipientsOf()` lisent la liste d'un autre comme une liste qui n'existe pas.

## Qui est mis sur une liste

- Un membre met d'autres membres sur ses listes, jamais lui-même.
- Un membre figure au plus une fois sur une liste ; l'y remettre ne change rien et ne déclenche rien.
- La **règle d'ajout** de l'application est consultée pour chaque membre qui n'est pas encore sur la liste, avant
  toute écriture : un seul refus refuse tout l'appel, avec `Exception\MemberRefused`, qui ne donne aucune raison.
- Le membre mis sur une liste n'en est **jamais averti**. `Event\MemberAdded` sert à la tenue de l'application (un fil
  en cache à vider, un compte à mettre à jour), jamais à une notification.

## Bornes

| Borne | Valeur | Refusée par |
|---|---|---|
| Listes par membre | `UserLists::MAX_LISTS`, 100 | `Exception\ListLimitReached` |
| Membres par liste | `UserLists::MAX_MEMBERS`, 5 000 | `Exception\ListLimitReached` |
| Membres par appel | `UserLists::MAX_BATCH`, 100 | `Exception\ListLimitReached` |

`addMany()` fait tout ou rien : chaque identifiant est vérifié, le propriétaire refusé, la règle consultée et la limite
comptée avant d'écrire dans le magasin. Seuls les membres qui ne sont pas encore sur la liste comptent pour la limite.
Le magasin compte et écrit d'un seul geste : deux requêtes qui ajoutent au même moment ne dépassent jamais une borne,
la seconde attendant la première, comme le décrit [Stockage](storage.md).

## Le format d'un formulaire ou d'une API

`ListDefinition::fromArray()` lit une liste comme la donnent un formulaire, une requête d'API ou un import, et
`toArray()` la rend sous la même forme :

```json
{
    "title": "Friday table",
    "description": "Our players.\nBring dice.",
    "visibility": "shared",
    "exclusive": false,
    "replies_policy": "list"
}
```

Seul `title` est obligatoire. Une clé inconnue, une valeur du mauvais type (`"exclusive": 1`, `"visibility":
"public"`), un titre ou une description hors de ses bornes est refusé avec `Exception\InvalidUserList`, jamais lu
avec indulgence.
