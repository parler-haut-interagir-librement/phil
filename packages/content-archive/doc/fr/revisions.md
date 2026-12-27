<!-- phil-dev source-sha256=92580b038c1a1486e36eb2a304b4b67efc524ecbc93bf5597869a9b1b4d58476 -->
# Révisions

L'application garde les révisions de ses contenus ; la bibliothèque les lit. Un `RevisionHistory` les contient, la plus
ancienne d'abord, avec celle qui est courante. Deux révisions sont le même texte quand aucun champ éditorial ne diffère :
les champs `bookkeeping` du [modèle](archives.md#modèles), comme un compteur de vues, ne comptent jamais.

```php
use Phil\ContentArchive\Revision\RevisionHistory;
use Phil\ContentArchive\Revision\Revisions;
use Phil\ContentTransfer\ItemRef;

$revisions = new Revisions($models);
$history = new RevisionHistory(new ItemRef('page', '42'), $saved, currentId: 'r7');
```

## Un historique allégé

`groups()` regroupe les sauvegardes qui se suivent sans changement éditorial. Un texte remis en place reste visible : la
suite A, B, A donne trois groupes, et `returnsTo` du dernier est la dernière révision du premier.

`matchingCurrent()` donne les anciennes révisions dont le texte est redevenu courant. Elle compare le titre et le corps,
ou les champs que vous nommez ; chaque correspondance dit quels champs elle couvre, et donne les autres qui diffèrent
quand même, comme une image.

## Un lien de relecture sur une révision

```php
use Phil\ContentArchive\Revision\RevisionRef;
use Phil\ShareLinks\SharedResource;

$ref = new RevisionRef(new ItemRef('page', '42'), 'r5');
$resource = new SharedResource(RevisionRef::RESOURCE_TYPE, $ref->resourceId());

// À l'ouverture du lien.
$review = $revisions->review($history, RevisionRef::fromResourceId($resource->id));
```

`Review` contient la révision que vise le lien, jamais une plus récente à sa place, les révisions enregistrées depuis, et
ce qu'elles changent : `isOutdated()` dit à la personne qui révise que le texte a bougé. Gardez `resourceId()` avec chaque
commentaire, pour qu'il reste sur le texte que son auteur avait sous les yeux. `review()` donne `null` quand la révision a
été purgée.

## Purger les brouillons

```php
use Phil\ContentArchive\Revision\RevisionPurge;

$purge = new RevisionPurge($store, $revisions);
$plan = $purge->preview(new ItemRef('page', '42'), drafts: 20);

$plan->kept();    // chaque révision qui reste, et pourquoi
$plan->removed(); // chaque révision qui part, et pourquoi
$purge->apply($plan);
```

| Raison | |
|---|---|
| `Current`, `Published`, `Labelled` | Gardée : les repères du contenu. |
| `Autosave` | Gardée : une sauvegarde automatique n'est pas un brouillon, et a sa propre purge. |
| `Recent` | Gardée : parmi les derniers brouillons demandés. |
| `Repeated` | Retirée : la révision gardée à côté contient le même texte. |
| `OverQuota` | Retirée : assez de brouillons plus récents sont gardés. |

Seul un texte prend une place parmi les brouillons gardés : cent sauvegardes qui changent un compteur en prennent une, et
les textes d'avant restent. `apply()` lance `StalePurge`, et ne retire rien, quand l'historique a changé depuis l'aperçu.
