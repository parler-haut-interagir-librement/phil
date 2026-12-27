<!-- phil-dev source-sha256=917707ac504852eead630dd11d02f45c6d76d579d3f108a42907a3e8e58c63a4 -->
# Embargo et expiration

Chaque date est un instant : donnez-la avec son fuseau horaire. Elle est gardée en UTC, à la seconde.

## Un embargo

```php
$planner->embargo($actor, $page, new DateTimeImmutable('2027-02-01 06:00', new DateTimeZone('America/Toronto')));
$planner->liftEmbargo($actor, $page);
```

Le contenu est publié à la date, par la transition `publish` de `phil/content-bundle`. Un contenu déjà en ligne est refusé :
retirez-le d'abord du site. Un contenu sans brouillon dans cette langue l'est aussi. Lever un embargo annule sa publication et
ne publie pas.

`EmbargoGuard` empêche de publier le contenu avant la date, que ce soit par un horaire, par l'administration ou par
`ContentManager::publish()`. Déplacez la date avec le planificateur, pas avec l'horaire de l'administration : un `publish` qui y
est avancé est refusé, et n'est pas réessayé.

## Une expiration

```php
$planner->expireAt($actor, $page, $at);                    // the action of the kind
$planner->expireAt($actor, $page, $at, 'move', 'archives');
$planner->keep($actor, $page);                             // no expiry any more
```

| Action | Classe | À la date |
|---|---|---|
| `mark` | `MarkExpired` | Rien ne change en ligne ; le contenu est montré comme expiré |
| `unpublish` | `UnpublishContent` | Le contenu est retiré du site dans cette langue ; son brouillon reste |
| `move` | `MoveToSection` | La cible est écrite dans le champ de la rubrique, puis publiée |
| `archive` | `ApplyTransition` | Une transition d'un workflow de l'application est appliquée |

`mark` est toujours offerte ; l'application enregistre les autres. Un changement de rubrique est refusé tant que le brouillon
contient un autre changement, car il publierait un travail inachevé : l'horaire réessaie, puis abandonne.

Une date fixée avec une action que l'application n'offre plus cache le contenu une fois venue, et l'horaire échoue : fixez de
nouveau la date avec une autre action.

Un contenu que son expiration a retiré du site ne peut pas être republié avant que sa date soit déplacée ou retirée.

## La corbeille

Une action ne supprime jamais pour de bon. Une application qui a `phil/trash-bundle` et un `TrashHandler` pour ses contenus
écrit la plus forte :

```php
namespace App\Content;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\TrashBundle\Application\Trash;

final readonly class TrashContent implements ExpiryAction
{
    public function __construct(
        private ContentRootRepository $roots,
        private Trash $trash,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'trash';
    }

    #[Override]
    public function hides(): bool
    {
        return true;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        $root = $this->roots->find($publication->reference);

        if ($root instanceof ContentRoot) {
            $this->trash->trash($root);
        }
    }
}
```

Elle emporte toutes les langues du contenu.

## Ce que voit le public

```php
use Phil\ContentExpiry\State\Audience;

$visibility->isVisible($page);                   // for the public, now
$visibility->isVisible($page, Audience::Drafts); // for someone who may read drafts: always
$visibility->preview($page);                     // one second before each date, and at the date
```

Les dates tiennent à la seconde, même quand l'horaire est en retard. La bibliothèque ne s'interpose pas entre un lecteur et une
page : un contrôleur de l'application qui tient à cette seconde demande `isVisible()` et répond 404. `isVisible()` parle
seulement des dates ; c'est `phil/content-bundle` qui sait si un contenu est en ligne.

## Un contenu supprimé

Quand une transition planifiée arrive pour un contenu supprimé depuis, `ExpiryTransitionHandler` la classe périmée, avec le motif
« Content deleted », et clôt la fiche avec `ClosureReason::ContentDeleted`. `ExpiryClosed` est émis. Le passage quotidien fait de
même pour chaque fiche, avant que la date n'arrive, et annule ce qui était planifié.

Dans un lot de transitions, un contenu supprimé défait tout le lot, et la clôture de sa fiche avec lui : le motif reste sur les
transitions, et le passage quotidien clôt la fiche.
