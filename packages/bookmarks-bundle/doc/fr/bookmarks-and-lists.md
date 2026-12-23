<!-- phil-dev source-sha256=263056b1ccb9de7278c98a475d644fad72d7c0f0bd781bc09b6fbd17dc961673 -->
# Signets et listes

## Les cibles

Un signet pointe vers une cible que l'application nomme : une `Target` faite d'un type et d'un identifiant.

```php
use Phil\BookmarksBundle\Domain\ValueObject\Target;

$target = new Target('lesson', '42');
$target->key(); // "lesson:42"
```

Un type compte de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commence par une lettre et ne contient
jamais `:` ; la clé `type:id` de deux cibles n'est donc jamais la même. Un identifiant compte de 1 à 191 octets d'UTF-8
imprimable, sans espace. Le bundle ne lit jamais la cible elle-même : l'application dit si elle existe et qui la lit,
par sa [politique](extension-points.md).

## Ajouter, retirer, basculer

`Bookmarks` est le service des signets d'un membre. Un membre est un identifiant stable de 1 à 191 octets, jamais une
adresse courriel.

```php
$bookmark = $bookmarks->add($memberId, $target, $lesson->getTitle());
$bookmarks->remove($memberId, $bookmark->id());
$bookmark = $bookmarks->toggle($memberId, $target, $lesson->getTitle()); // null when it was removed
```

- Un membre garde un signet par cible : `add()` d'une cible déjà gardée rend le signet gardé, inchangé, et n'envoie
  rien.
- `note` et `listId` l'ajoutent avec une note et dans une des listes du membre, dans la même écriture ; la liste d'un
  autre membre donne `ListNotFound`.
- Le libellé est le titre qu'avait la cible, sans espaces autour et coupé à 191 caractères ; il est gardé, et ne change
  que si l'application dit que la cible a été renommée.
- `add()` refuse un type hors de `target_types` et une cible que la politique ne laisse pas le membre mettre en signet,
  par `TargetNotAllowed`, et un membre qui garde autant de signets que permis, par `LimitReached`.
- Un membre n'atteint que ses propres signets : `get()`, `remove()` et les autres appels par identifiant répondent
  `BookmarkNotFound` pour le signet d'un autre membre, comme pour un inconnu.

## Les boutons d'une page

`among()` répond quelles cibles d'une page le membre garde, par clé de cible, en une requête par type de cible :

```php
$kept = $bookmarks->among($memberId, $targets); // at most 200 targets
$isKept = isset($kept[$target->key()]);
```

## Lister, annoter, ranger

```php
$page = $bookmarks->bookmarks($memberId);                          // the newest first, 50 rows
$page = $bookmarks->bookmarks($memberId, $listId, limit: 20, offset: 40);
$bookmarks->annotate($memberId, $bookmarkId, "Read it twice.\nThen the exercises.");
$bookmarks->file($memberId, $bookmarkId, $listId);                 // null takes it out of its list
$bookmarks->allows($memberId, $target);                            // the type is bookmarked and the policy agrees
```

Une liste de résultats compte de 1 à 200 lignes. Une note compte 1 000 caractères au plus, sur autant de lignes qu'il
lui faut : chaque saut de ligne, Windows (`\r\n`) ou Mac OS classique (`\r`), est gardé comme `\n`, et les gabarits le
montrent. Une note vide la retire.

## Les listes

`BookmarkLists` garde les listes nommées d'un membre. Une liste est un dossier : un signet est dans une liste au plus.

```php
$list = $lists->create($memberId, 'Before the exam');
$lists->rename($memberId, $list->id(), 'Exam week');
$lists->delete($memberId, $list->id()); // its bookmarks stay, out of any list
$all = $lists->lists($memberId);        // by name
```

Un nom compte de 1 à 100 caractères sur une ligne, unique parmi les listes du membre sans égard à la casse :
`ListNameTaken` refuse un second. La comparaison se fait sur une clé en minuscules gardée dans sa propre colonne, pour
que MySQL et SQLite appliquent la même règle.

## Le partage par lien secret

```php
$token = $lists->share($memberId, $list->id()); // given once
$shared = $lists->shared($token, $viewerId);    // $viewerId is null for a visitor
$lists->unshare($memberId, $list->id());
```

- Le lien compte 256 bits aléatoires en base64url, 43 caractères ; seul son SHA-256 est gardé, donc le lien est donné
  une fois et jamais montré de nouveau. Partager de nouveau fait un nouveau lien, et l'ancien cesse de fonctionner ;
  `unshare()` le retire.
- Une liste partagée montre son nom et ses signets — cible, libellé et date —, les plus récents d'abord. Elle ne montre
  jamais le membre ni ses notes ; la date du lien reste dans la liste, pour son membre.
- Les signets dont la cible a été retirée, et ceux dont la cible est cachée au lecteur par `canSee()` de la politique,
  sont exclus : une page d'une liste partagée peut donc compter moins de lignes que demandé.
- Un lien d'une autre forme, inconnu ou retiré répond `ListNotFound`, dont le message ne répète jamais le lien.
