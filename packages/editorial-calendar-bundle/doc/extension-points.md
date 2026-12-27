# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## The ports

Write a service that implements the port, and name it in the option:

| Port | Option | What it says |
|---|---|---|
| `Application\Contract\ContentPublisher` | `publisher` | How a content is published |
| `Application\Contract\ContentLibrary` | `contents` | The title of a content, and where it is edited |
| `Application\Contract\AuthorDirectory` | `authors` | The names of the authors, and those to choose from |
| `Application\Contract\CalendarAccess` | `access` | Who sees, plans, publishes and subscribes, and which account is there |
| `Phil\EditorialCalendar\Contract\TransitionReader` | `transitions` | The transitions planned elsewhere |

The first four are under `Phil\EditorialCalendarBundle`. Replace the storage by an alias of
`Domain\Contract\CalendarRepository` or `Domain\Contract\FeedTokenRepository` to your own service.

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

An address is made a link only when it is a path of the site or an `http(s)` address.

## The events

Dispatched through the PSR-14 dispatcher once the change is saved, in `Phil\EditorialCalendarBundle\Domain\Event`.

| Event | When |
|---|---|
| `ItemPlanned` | An item is in the calendar |
| `ItemChanged` | An item has another title, content, author, moment or batch |
| `ItemStateChanged` | An item goes to another state, published included, with the one it comes `from` |
| `ItemRemoved` | An item is deleted |
| `BatchPublished` | Every item of a batch was published |
| `PublicationFailed` | A due publication failed, with its `cause`, and whether it was the `last` attempt |

A batch renamed or moved dispatches none.

A listener that fails changes nothing: its error goes to the log, the other events are still dispatched, and the page or
the command goes on.

## The templates

The pages extend the template named by `layout`, which defines the blocks `title` and `content`. To change a page, copy
its template to `templates/bundles/PhilEditorialCalendarBundle/`: each begins with the list of its variables.

| Template | Its blocks |
|---|---|
| `calendar.html.twig` | `filter`, `days`, `review` |
| `item.html.twig` | `states`, `fields`, `batch`, `removal` |
| `batch.html.twig` | `publication`, `fields`, `removal` |

The sentences are in the domain `phil_editorial_calendar`.
