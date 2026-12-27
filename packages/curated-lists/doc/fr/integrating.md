<!-- phil-dev source-sha256=f35cc3a5b90aa62da84b58096e7959515034712fe6f4baf4cfc2166e86e279df -->
# Intégrer une fonctionnalité

## La page d'un élément

La page d'un jeu, d'un livre ou d'un article montre les listes qui le contiennent, telles que le lecteur peut les voir,
et lui permet de l'ajouter à l'une des siennes :

```php
$item = new ItemRef('game', $game->id());

$holding = $lists->listsContaining($viewer, $item);   // public lists, and the private ones the viewer curates

foreach ($lists->listsOf($viewer) as $list) {
    $onIt = null !== $lists->entryOf($viewer, $list->id, $item);   // the box ticked, or the "add" button
}
```

`listsCuratedBy()` donne les listes dont le lecteur est curateur comme collaborateur, pour les offrir aussi, et
`invitationsOf()` celles où le membre est invité et répond.
`publicListsOf()` donne les listes fermées et ouvertes d'un membre, pour son profil.

## Ajouter, annoter, ordonner

```php
$entry = $lists->add($member, $listId, $item, 'Long, and worth every hour.');
$lists->annotate($member, $listId, $entry->id, 'Long, and worth every hour. Play it with four.');
$lists->move($member, $listId, $entry->id, 1);   // first: its rank on a ranked list
$lists->remove($member, $listId, $entry->id);
```

Un formulaire ou une API lit les identifiants qu'il reçoit par le service, qui les vérifie : un mauvais identifiant de
liste ou d'entrée donne `Exception\InvalidCuratedList`, une liste que le membre ne peut pas voir
`Exception\ListNotFound`, une entrée absente de la liste `Exception\EntryNotFound`, une action que le membre ne peut pas
faire `Exception\ContributionRefused`.

## Une liste ouverte et sa règle

Une liste ouverte est remplie par ses lecteurs : les livres que suggère un cercle de lecture, les conférences que
recommande une communauté. L'application décide qui peut y ajouter par `Contract\ContributionPolicyInterface`,
consultée avant chaque ajout d'un membre qui n'est pas curateur de la liste :

```php
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\CuratedList;

final readonly class TrustedMembersPolicy implements ContributionPolicyInterface
{
    public function __construct(private TrustLevels $trust, private Blocks $blocks)
    {
    }

    public function mayContribute(string $member, CuratedList $list): bool
    {
        return $this->trust->levelOf($member) >= 1 && !$this->blocks->blocks($list->owner, $member);
    }
}
```

Sans règle, seuls ses curateurs ajoutent à une liste ouverte : `CuratorsOnlyPolicy` refuse tout autre membre tant que
l'application ne branche pas sa règle. Un site ouvert aux inscriptions devrait demander un niveau de confiance, avec
`phil/trust-levels` par exemple, avant de laisser des inconnus écrire sur la liste d'un autre ; `AnyMemberPolicy` laisse
ajouter tout membre, pour un site dont tous les membres sont connus. Un refus
lève `Exception\ContributionRefused`, qui ne donne aucune raison.

`Event\EntryAdded` porte le membre qui a ajouté l'entrée : l'application peut prévenir le propriétaire d'une liste
ouverte qu'on y a contribué, ou retenir l'entrée pour la relire en la retirant. Un contributeur ne modifie et ne retire
que ce qu'il a ajouté ; les curateurs gardent le dernier mot sur chaque entrée.

## Les exports

Une liste s'exporte en Markdown ou en OPML, pour une forge, un blogue, un logiciel de plans ou un lecteur de fils.
L'application présente chaque élément par `Contract\ItemPresenterInterface` : son libellé et l'adresse de sa page, ou
`null` pour le laisser de côté — un élément supprimé, ou que le lecteur de l'export ne peut pas voir.

```php
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;

final readonly class GamePresenter implements ItemPresenterInterface
{
    public function __construct(private Games $games, private Urls $urls)
    {
    }

    public function present(ItemRef $item): ?ItemView
    {
        $game = $this->games->find($item->id);

        return null === $game ? null : new ItemView($game->title(), $this->urls->absolute('game', $game->slug()));
    }
}

$list = $lists->get($viewer, $listId);
$markdown = new MarkdownExport($presenter)->render($list, $lists->entries($viewer, $listId));
```

- **Markdown** : le titre en en-tête, la description en paragraphes, puis une ligne par entrée — numérotée sur une
  liste classée, à puce sinon —, un lien vers la page de l'élément, un tiret et la note. Chaque texte est échappé : rien
  de ce qu'un membre ou un contenu a écrit ne devient un lien, une image, une balise HTML, une emphase ou un titre.
- **OPML 2.0** : le titre et le moment de la dernière modification de la liste dans l'en-tête, un `outline` par
  entrée, de type `link` avec son `url` quand l'élément a une page, la note dans l'attribut `_note` que lisent les
  logiciels de plans. La description ne fait pas partie du plan.
- Les sauts de ligne d'une note deviennent des espaces dans les deux exports.
- `ItemView` ne garde qu'une adresse absolue en `http` ou `https`, sérialisée comme le ferait un navigateur ; un
  libellé est rendu sûr — l'UTF-8 invalide remplacé, les caractères de contrôle et les suites d'espaces réduits à une
  espace, coupé à 200 caractères —, jamais refusé. Un élément sans libellé est nommé par sa clé, `type:id`.

Servez un export Markdown en `text/markdown; charset=utf-8` et un export OPML en `text/x-opml; charset=utf-8`, chacun
en pièce jointe au nom de la liste.

## Les données d'un membre et l'effacement d'un contenu

- `exportOf($member)` donne les listes dont le membre est propriétaire avec leurs entrées, et les entrées qu'il a
  ajoutées à d'autres listes, pour l'export de ses données. La note d'une telle entrée est omise quand un autre membre
  l'a écrite, ou quand son auteur n'est pas connu.
- `forgetMember($member)` supprime les listes dont il est propriétaire avec leurs entrées, le retire des collaborateurs
  et des invitations de toutes les listes, retire toutes les entrées qu'il a ajoutées, et vide les notes qu'il a écrites
  sur les entrées des autres. Rien n'est déclenché : l'effacement d'un compte n'est pas un changement à annoncer.
- `forgetItem($item)` retire un contenu de toutes les listes quand l'application le supprime ; rien n'est déclenché.
