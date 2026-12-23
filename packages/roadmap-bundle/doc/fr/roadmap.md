<!-- phil-dev source-sha256=f57a47e85a509132d872bfea0ccfea42351c472262832c1709b87204e670ac75 -->
# Utiliser la feuille de route

Les services sont `Roadmap` (ce que les éditeurs font des éléments), `Links` (les idées derrière chaque élément),
`RoadmapPages` (ce que le public lit) et `RoadmapMaintenance` (l'entretien). Un membre est un identifiant stable,
jamais une adresse courriel ; un tableau est la clé que phil/ideas-bundle donne aux idées d'un produit.

## Éléments et colonnes

```php
use Phil\RoadmapBundle\Domain\Enum\Horizon;

$item = $roadmap->plan('member-1', 'product', 'Dark mode', 'A dark theme for the editor.', Horizon::Next);
$roadmap->revise('member-1', $item->id(), 'Dark and light modes', null);
$roadmap->move('member-1', $item->id(), Horizon::Now);
```

Un élément a un titre de 3 à 150 caractères et un résumé facultatif de 5 000 au plus. Il est planifié dans la colonne
`later` sauf si une autre est donnée, et passe de `now` à `next` ou à `later` tant qu'il est ouvert ; le déplacer vers
la colonne où il est déjà est refusé. Une feuille de route promet un ordre, jamais une date.

## Liens aux idées

```php
$links->link('member-1', $item->id(), $idea->id());
$links->unlink('member-1', $item->id(), $idea->id());

$ideas = $links->ideasOf($item->id());
$item = $links->itemOf($idea->id());
$byIdea = $links->itemsOf($ideaIds);
```

Un éditeur lie à un élément ouvert les idées du même tableau, 50 au plus ; une idée fusionnée est refusée, et l'idée
dans laquelle elle a été fusionnée est liée à sa place. Une idée appartient à un seul élément : la lier à un autre est
refusé tant qu'elle n'est pas déliée, et la base de données le garantit quand deux éditeurs la lient en même temps. Lier
de nouveau une idée à son élément ne change rien.

Le compte d'un élément est la somme des appuis de ses idées, relue dans phil/ideas-bundle après chaque lien. Avec
`listen_to_ideas`, un appui donné ou retiré recompte l'élément ; un doublon fusionné passe son élément à l'idée dans
laquelle il a été fusionné, sauf si cette idée appartient à un autre élément ; une idée supprimée quitte son élément.
`Links::recount()` relit un élément, `RoadmapMaintenance::recount()` les éléments ouverts d'un tableau.

`itemsOf()` lit, pour 200 idées au plus, l'élément auquel appartient chacune, pour qu'une liste d'idées montre où en est
chacune.

## Livrer, abandonner, rouvrir

```php
$roadmap->ship('member-1', $item->id(), '2.4', 'https://example.com/releases/2.4');
$roadmap->drop('member-1', $item->id(), 'The editor is being replaced.');
$roadmap->reopen('member-1', $item->id(), Horizon::Next);
$roadmap->delete('member-1', $item->id());
```

Un élément ouvert est livré dans une version, nommée en 64 caractères au plus, avec l'adresse de ses notes s'il y en a
une : une adresse HTTPS qui nomme un hôte, sans identifiants, gardée sous sa forme canonique par phil/url. Un élément
abandonné dit pourquoi, en 5 000 caractères au plus. Un élément livré ou abandonné garde ses liens et la colonne qu'il a
quittée, qu'une réouverture sans colonne lui rend ; rouvrir efface sa version ou sa raison. Un élément supprimé emporte
ses liens ; les idées restent, avec leurs statuts.

## Lire la feuille de route

```php
$columns = $pages->columns('product');          // ['now' => [...], 'next' => [...], 'later' => [...]]
$next = $pages->column('product', Horizon::Next, 20, 0);
$changelog = $pages->shipped('product');
$dropped = $pages->dropped('product');
$canEdit = $pages->edits('member-1', 'product');
```

Une colonne liste les plus appuyés d'abord, puis les plus anciens ; les éléments livrés et abandonnés listent les
derniers fermés d'abord. Une liste rend de 1 à 200 éléments.

## Les statuts des idées

Avec `sync_idea_statuses: true`, chaque changement donne aux idées liées le statut de leur élément par le service
`Statuses` de phil/ideas-bundle : un élément dans « maintenant » les met en cours, un élément dans « bientôt » ou
« plus tard » les prévoit, un élément livré les rend faites. Un élément abandonné les laisse telles quelles, et seules
les idées encore considérées changent : une idée faite, refusée ou fusionnée n'est jamais ramenée. L'éditeur doit
modérer les idées du tableau ; c'est vérifié avant toute écriture, pour qu'un changement refusé laisse la feuille de
route telle qu'elle était.

## Événements

Chaque changement diffuse un événement de `Phil\RoadmapBundle\Domain\Event`, qui ne porte que des identifiants, quand
un diffuseur d'événements est enregistré :

| Événement | Quand |
|---|---|
| `ItemPlanned` | Un élément a été mis sur une feuille de route, dans une colonne. |
| `ItemRevised` | Son titre ou son résumé a changé. |
| `ItemMoved` | Un élément ouvert a changé de colonne. |
| `ItemShipped` | Un élément a été livré ; ses idées liées sont nommées, pour aviser leurs partisans. |
| `ItemDropped` | Un élément a été abandonné ; ses idées liées sont nommées. |
| `ItemReopened` | Un élément livré ou abandonné est revenu dans une colonne. |
| `ItemDeleted` | Un élément a été supprimé avec ses liens. |
| `IdeaLinked` | Une idée a été liée à un élément. |
| `IdeaUnlinked` | Une idée a quitté un élément : déliée, fusionnée dans une autre, ou supprimée. |

## Effacement

`RoadmapMaintenance::forget($member)` donne les éléments qu'un membre effacé a créés et les liens qu'il a faits au
remplaçant, `deleted-member` sauf si `stand_in` en nomme un autre, et rend le nombre de changements. Avec
phil/privacy-bundle installé, `RoadmapPrivacy` le fait à chaque demande d'effacement, sous le module `roadmap` ; sans
lui, l'application appelle `forget()` quand elle efface un compte.
