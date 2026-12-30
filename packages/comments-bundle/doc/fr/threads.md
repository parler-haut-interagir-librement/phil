<!-- phil-dev source-sha256=f22fe6dd0874b21c8ceadedf34ae6892e7d70a7193d57b5fe01481ece4c294e7 -->
# Fils

## Les auteurs et les ressources

Les auteurs et les ressources commentées sont des références opaques de `phil/resource` : `user:42`,
`article:0192f3c4-…`. Le bundle les stocke et les compare, mais ne les résout jamais ; l'application nomme ses
utilisateurs et ses ressources comme elle le souhaite. Un auteur, et la personne qui résout un fil, sont nommés par un
identifiant stable, jamais par une adresse de courriel : une référence dont l'identifiant contient `@` est refusée avec
`InvalidComment`, et les points de terminaison y répondent par un 400.

## Les fils sur un passage, les fils sur la page

Un fil porte sur un passage — quelques mots sélectionnés dans le texte, voyez [l'ancrage](anchoring.md) — ou sur la page
entière. Les deux genres vivent côte à côte sur la même ressource, sous la même politique, avec les mêmes réponses, les
mêmes résolutions et réouvertures, modifications et suppressions. Un fil sur la page n'a pas d'ancre (`anchor()`
retourne `null`, `isOnPage()` est vrai) : il ne bouge jamais quand le texte change, n'est jamais orphelin et ne propose
aucun remplacement.

```php
$comments->open($subject, Anchor::of('a1B2c3', 'text', 4, 'cat'), $author, 'Why a cat?');   // on a passage
$comments->openOnPage($subject, $author, 'A clear article, thank you.');                   // on the page
```

## La vie d'un fil

| Appel | Qui | Ce qui se passe |
|---|---|---|
| `open($subject, $anchor, $author, $body, $suggestion)` | `mayComment` | Un fil sur le passage, avec son premier commentaire ; une suggestion quand `$suggestion` est un texte |
| `openOnPage($subject, $author, $body)` | `mayComment` | Un fil sur la page entière, avec son premier commentaire |
| `reply($thread, $author, $body)` | `mayComment` | Un commentaire ajouté à la fin |
| `edit($comment, $author, $body)` | son auteur, ou `mayModerate` | Le texte du commentaire remplacé, l'ancien gardé ; `editedAt` défini, sauf pour une correction faite aussitôt |
| `history($comment, $reader, $limit)` | son auteur, ou `mayModerate`, tant qu'il peut lire la ressource | Les anciens textes du commentaire, le plus récent d'abord |
| `delete($comment, $author)` | son auteur, ou `mayModerate` | Le commentaire retiré ; un fil laissé sans commentaire est retiré avec lui, et `null` est retourné |
| `resolve($thread, $actor)` | `mayResolve` | `resolved`, avec qui et quand ; résoudre de nouveau ne change rien |
| `reopen($thread, $actor)` | `mayResolve` | `open` de nouveau ; une décision sur sa suggestion tient |
| `accept($thread, $actor)`, `reject($thread, $actor)` | `mayDecide` | La suggestion décidée, le fil résolu ; voyez [les suggestions](suggestions.md) |
| `discussions($subject, $reader)` | `mayRead` | Chaque fil de la ressource avec ses commentaires, du plus ancien au plus récent, sur des passages et sur la page, fils résolus et orphelins compris |

Chaque appel retourne une `Discussion` : le fil et ses commentaires, du plus ancien au plus récent. Un auteur modifie
et supprime ses propres commentaires tant qu'il peut encore commenter la ressource.

Un commentaire est du texte simple, sans espaces aux extrémités, de 1 à 10000 caractères : jamais du HTML, et le
contrôleur l'affiche comme du texte. Les heures sont en UTC, à la seconde.

## Anciens textes

Chaque modification garde le texte qu'elle remplace, avec son auteur et sa date : `FormerText` porte `number`,
`author`, `body`, `writtenAt`, `null` pour le texte publié en premier, et `replacedAt`. Une modification qui ne change
aucun texte ne garde rien, et deux modifications au même moment n'en perdent aucun.

**Une correction ne laisse rien**, ni ancien texte ni `editedAt`, quand son auteur la fait dans les cinq minutes qui
suivent le commentaire, que personne d'autre n'a commenté dans le fil depuis et que le commentaire n'a jamais été
modifié. `correction_seconds` règle la durée, `0` pour garder chaque modification. La modification d'un modérateur est
toujours gardée ; `editedBy()` nomme qui a fait la dernière.

Les anciens textes durent autant que leur commentaire et sont supprimés avec lui. `MemberComments` s'occupe d'un
compte :

| Appel | Ce qui se passe |
|---|---|
| `export($member)` | Ce que le membre a écrit : ses fils, et ses commentaires avec les anciens textes, pour une demande d'accès |
| `forget($member)` | Ses fils et ses commentaires passent à `stand_in`, et les anciens textes de ses commentaires sont supprimés |

Avec `privacy: true`, `CommentsPrivacy` répond par eux aux demandes de `phil/privacy-bundle`, comme module `comments`,
pour une personne nommée par la référence de l'auteur, `user:42`. L'ancien texte écrit par un modérateur est indiqué
comme n'étant pas du membre ; le modérateur n'est pas nommé.

## Les événements

Quand `Comments` reçoit un répartiteur d'événements — le bundle lui donne le service `event_dispatcher` quand
l'application en a un —, il répartit, après l'enregistrement :

| Événement | Quand | Porte |
|---|---|---|
| `CommentWritten` | Un fil ouvert, sur un passage ou sur la page, une réponse, une modification | `comment`, `thread`, `edited` |
| `CommentDeleted` | Un commentaire supprimé | `comment`, son ancien identifiant, `thread`, `threadRemoved` |

Ils sont répartis dans la requête qui a enregistré le commentaire, pour des écouteurs de la même application — le pont
de `phil/mentions-bundle` lit ainsi les mentions des commentaires ; ce qui doit s'exécuter plus tard, c'est à
l'écouteur de l'envoyer sur un bus de messages, par identifiants.

## La politique

```php
use Phil\CommentsBundle\Application\CommentPolicy;

final readonly class ReviewPolicy implements CommentPolicy
{
    public function mayRead(ResourceReference $reader, ResourceReference $subject): bool { /* … */ }
    public function mayComment(ResourceReference $author, ResourceReference $subject): bool { /* … */ }
    public function mayResolve(ResourceReference $actor, Thread $thread): bool { /* … */ }
    public function mayDecide(ResourceReference $actor, Thread $thread): bool { /* … */ }
    public function mayModerate(ResourceReference $actor, Comment $comment): bool { /* … */ }
}
```

`DefaultCommentPolicy`, que `Comments` utilise quand l'application n'en configure aucune, permet à tous de lire et de
commenter, à l'auteur d'un fil de le résoudre, et à personne de décider des suggestions ni de modérer. Les points de
terminaison ne sont jamais servis avec elle.

## Les noms

Les points de terminaison affichent un auteur sous le nom que donne l'`AuthorDirectory` de l'application, ou sous sa
référence quand l'annuaire n'en donne aucun ou qu'aucun annuaire n'est configuré.
