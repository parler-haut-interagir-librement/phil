<!-- phil-dev source-sha256=4f45e240e47af532b063198759325f113d6f96dc3fe23f0d9ad5d876402b1807 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

## Les ports

Écrivez un service qui implémente le port, et nommez-le dans l'option :

| Port | Option | Ce qu'il dit |
|---|---|---|
| `Application\Contract\ContentPublisher` | `publisher` | Comment un contenu est publié |
| `Application\Contract\ContentLibrary` | `contents` | Le titre d'un contenu, et où il se modifie |
| `Application\Contract\AuthorDirectory` | `authors` | Les noms des auteurs et autrices, et le choix offert |
| `Application\Contract\CalendarAccess` | `access` | Qui voit, planifie, publie et s'abonne, et quel compte est là |
| `Phil\EditorialCalendar\Contract\TransitionReader` | `transitions` | Les transitions prévues ailleurs |

Les quatre premiers sont sous `Phil\EditorialCalendarBundle`. Remplacez le stockage par un alias de
`Domain\Contract\CalendarRepository` ou de `Domain\Contract\FeedTokenRepository` vers votre propre service.

```php
namespace App\Editorial;

use App\Repository\ArticleRepository;
use Phil\EditorialCalendarBundle\Application\Contract\ContentLibrary;
use Phil\Resource\ResourceReference;

final readonly class Articles implements ContentLibrary
{
    public function __construct(private ArticleRepository $articles)
    {
    }

    public function title(ResourceReference $content): ?string
    {
        return 'article' === $content->key ? $this->articles->find($content->id)?->title : null;
    }

    public function address(ResourceReference $content): ?string
    {
        return 'article' === $content->key ? '/admin/articles/'.rawurlencode($content->id) : null;
    }
}
```

Une adresse ne devient un lien que si elle est un chemin du site ou une adresse `http(s)`.

## Les événements

Envoyés par le répartiteur PSR-14 une fois le changement enregistré, dans `Phil\EditorialCalendarBundle\Domain\Event`.

| Événement | Quand |
|---|---|
| `ItemPlanned` | Un élément est au calendrier |
| `ItemChanged` | Un élément a un autre titre, contenu, auteur, moment ou lot |
| `ItemStateChanged` | Un élément passe à un autre état, publié compris, avec celui d'où il vient, `from` |
| `ItemRemoved` | Un élément est supprimé |
| `BatchPublished` | Chaque élément d'un lot a été publié |
| `PublicationFailed` | Une publication due a échoué, avec sa `cause`, et si c'était le dernier essai, `last` |

Un lot renommé ou déplacé n'en envoie aucun.

Un écouteur qui échoue ne change rien : son erreur va au journal, les autres événements sont envoyés quand même, et la
page ou la commande continue.

## Les gabarits

Les pages étendent le gabarit nommé par `layout`, qui définit les blocs `title` et `content`. Pour changer une page,
copiez son gabarit dans `templates/bundles/PhilEditorialCalendarBundle/` : chacun commence par la liste de ses variables.

| Gabarit | Ses blocs |
|---|---|
| `calendar.html.twig` | `filter`, `days`, `review` |
| `item.html.twig` | `states`, `fields`, `batch`, `removal` |
| `batch.html.twig` | `publication`, `fields`, `removal` |

Les phrases sont dans le domaine `phil_editorial_calendar`.
