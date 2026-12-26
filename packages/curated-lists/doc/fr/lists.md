<!-- phil-dev source-sha256=4ec31012968670c2de1b3ac0037e17fff8d28be126a30f629d930770c8315786 -->
# Listes

Une liste est tenue par un membre, son **propriétaire**, et contient des **entrées**, chacune pointant vers un élément
de l'application. La bibliothèque nomme les membres par l'identifiant stable que leur donne l'application — 1 à 191
octets d'UTF-8 imprimable, jamais une adresse courriel — et les listes et les entrées par un ULID qu'elle crée, 26
caractères de base 32 en majuscules.

## Ce que contient une liste

| Champ | Ce que c'est | Par défaut |
|---|---|---|
| `title` | 1 à 100 caractères sur une ligne, sans espace autour, sans caractère de contrôle | requis |
| `description` | Au plus 1 000 caractères, sans espace autour, sauts de ligne permis, aucun autre caractère de contrôle ; `\r\n` devient `\n` | vide |
| `access` | `private`, `closed` ou `open` | `private` |
| `ranked` | Si l'ordre des entrées est un rang, numéroté dans un export | `false` |

`ListDefinition` les contient, et `CuratedList` y ajoute l'identifiant, le propriétaire, les collaborateurs, et les
moments où la liste a été créée et modifiée pour la dernière fois. Les entrées se lisent à part : une liste de 1 000
entrées n'est pas chargée pour afficher son titre.

## Ce que contient une entrée

Une `Entry` pointe vers un `ItemRef` : le **type** de l'élément, 1 à 32 caractères parmi les lettres ASCII minuscules,
les chiffres, `_` et `-`, commençant par une lettre (`game`, `book`, `blog-post`), et son **identifiant** dans ce type,
1 à 191 octets d'UTF-8 imprimable. La bibliothèque ne lit jamais l'élément : l'application montre son libellé, son
image et sa page.

À côté de l'élément, une entrée garde sa **note**, au plus 1 000 caractères, sans espace autour, sauts de ligne
permis, aucun autre caractère de contrôle, et qui l'a écrite ; qui a ajouté l'élément ; et quand elle a été ajoutée et modifiée pour la dernière
fois. Un élément figure au plus une fois sur une liste ; un même élément figure dans autant de listes qu'il en faut.

Les entrées gardent l'ordre que leur donnent leurs curateurs : une nouvelle va à la fin, et `move()` en place une à un
rang compté à partir de 1. Sur une liste classée, cette place est son rang.

## Qui voit une liste, qui la remplit

Les **curateurs** d'une liste sont son propriétaire et ses collaborateurs.

| Accès | Qui voit la liste et ses entrées | Qui y ajoute |
|---|---|---|
| `private` | Ses curateurs | Ses curateurs |
| `closed` | Quiconque a son adresse, connecté ou non | Ses curateurs |
| `open` | Quiconque a son adresse, connecté ou non | Ses curateurs, et tout membre qu'accepte la règle de contribution |

- Une liste privée dont le membre n'est pas curateur se lit comme **une liste qui n'existe pas** : `get()`,
  `entries()`, `add()` et les autres lèvent `Exception\ListNotFound`, avec le même message que pour une liste absente.
- Un membre qui peut voir une liste mais pas faire ce qu'il demande — ajouter à une liste fermée, modifier une entrée
  qu'un autre a ajoutée, déplacer une entrée d'une liste dont il n'est pas curateur — reçoit
  `Exception\ContributionRefused`, qui ne donne aucune raison.
- Un curateur ajoute, annote, déplace et retire toute entrée. Un contributeur d'une liste ouverte n'annote et ne
  retire que les entrées qu'il a ajoutées, et n'en déplace aucune.
- Le propriétaire seul modifie la liste elle-même (`update()`, `delete()`) et invite des collaborateurs
  (`inviteCollaborator()`). Le propriétaire retire un collaborateur ; un collaborateur se retire lui-même. Leurs entrées
  restent sur la liste.

## Inviter un collaborateur

Personne ne tient une liste sans l'avoir accepté. Le propriétaire invite un membre par `inviteCollaborator()`, et le
membre répond depuis sa propre page :

```php
$lists->inviteCollaborator($owner, $listId, $member);

foreach ($lists->invitationsOf($member) as $list) {
    // The title, the description and the owner of the list, which the member reads before they answer.
}

$lists->acceptInvitation($member, $listId);    // the member curates the list from now on
$lists->declineInvitation($member, $listId);   // the invitation is gone
```

- Tant qu'il n'a pas accepté, un membre invité n'a aucun droit sur la liste : une liste privée se lit encore comme une
  liste qui n'existe pas, et il n'en voit pas les entrées.
- `CuratedList::$invited` nomme les membres qui n'ont pas répondu, pour le propriétaire. Ne la montrez à personne
  d'autre : ils n'ont pas accepté d'y être vus.
- `removeCollaborator()` permet au propriétaire d'annuler une invitation, comme elle retire un collaborateur.
- Le propriétaire peut inviter de nouveau un membre qui a décliné. La bibliothèque ne garde aucune trace du refus : une
  application où un membre peut en bloquer un autre consulte sa propre règle avant `inviteCollaborator()`.

## Bornes

| Borne | Valeur | Refusée par |
|---|---|---|
| Listes par membre | `CuratedLists::MAX_LISTS`, 200 | `Exception\ListLimitReached` |
| Entrées par liste | `CuratedLists::MAX_ENTRIES`, 1 000 | `Exception\ListLimitReached` |
| Collaborateurs par liste, membres invités compris | `CuratedLists::MAX_COLLABORATORS`, 20 | `Exception\ListLimitReached` |

La note, l'élément et les droits sont vérifiés avant d'écrire dans le magasin. Le magasin compte et écrit d'un seul
geste : deux requêtes qui ajoutent au même moment ne dépassent jamais une borne, ni ne mettent deux fois un élément sur
une liste, la seconde attendant la première, comme le décrit [Stockage](storage.md).

## Le format d'un formulaire ou d'une API

`ListDefinition::fromArray()` lit une liste telle qu'un formulaire, une requête d'API ou un import la donne, et
`toArray()` la rend sous la même forme :

```json
{
    "title": "Best games of 2026",
    "description": "Our picks.\nPlayed at least twice.",
    "access": "closed",
    "ranked": true
}
```

Seul `title` est requis. Une clé inconnue, une valeur du mauvais type — `"ranked": 1`, `"access": "public"` —, un titre
ou une description hors de ses bornes est refusé par `Exception\InvalidCuratedList`, jamais lu avec indulgence.
