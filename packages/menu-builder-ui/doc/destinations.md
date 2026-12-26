# Destinations

An editor chooses where an entry leads among the destinations your application offers. The menu keeps the identifier of
the destination, never an address. When a page changes its address, the menu follows.

## In the configuration

`FixedDestinations` holds the pages that have their own route and the site's accounts elsewhere:

```yaml
# config/services.yaml
services:
    app.menu.destinations:
        class: Phil\MenuBuilderUi\Application\FixedDestinations
        autoconfigure: true
        arguments:
            $destinations:
                home: { title: 'page.home', route: app_home }
                help: { title: 'page.help', route: app_page, parameters: { slug: help } }
                mastodon: { title: 'Mastodon', url: 'https://social.example/@site', group: 'group.elsewhere' }
            $translator: '@translator'
            $translationDomain: messages
```

Each has a `route` or a `url`, not both. The `group` is the title it is listed under. With a translation domain, titles
and groups are translated; without one, they are shown as written.

An address is checked by `phil/menu-bundle`: on the site, or `https:`, `http:`, `mailto:` or `tel:`. `localhost` is
refused unless `$allowLocalhost` is true.

## From your own pages

Implement `DestinationProvider` for what is in a database. Autoconfiguration finds it:

```php
namespace App\Menu;

use App\Repository\PageRepository;
use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;

final readonly class PageDestinations implements DestinationProvider
{
    public function __construct(private PageRepository $pages)
    {
    }

    public function offer(string $search, string $locale, int $limit): iterable
    {
        foreach ($this->pages->searchPublished($search, $limit) as $page) {
            yield Destination::route('page:'.$page->id, $page->title($locale), 'app_page', ['slug' => $page->slug], 'Pages');
        }
    }

    public function find(array $ids, ?string $locale): iterable
    {
        $numbers = [];

        foreach ($ids as $id) {
            if (str_starts_with($id, 'page:')) {
                $numbers[] = (int) substr($id, 5);
            }
        }

        foreach ($this->pages->findPublished($numbers) as $page) {
            yield Destination::route('page:'.$page->id, $page->title($locale), 'app_page', ['slug' => $page->slug], 'Pages');
        }
    }
}
```

`searchPublished()` and `findPublished()` stand for your own queries.

- `offer()` fills the lists of the editor. Give at most `$limit` destinations.
- `find()` runs on each page that shows the menu. It receives every identifier of the menu, those of other providers
  too: ignore the ones you do not know, and read yours in one query.
- What a provider gives can be published. Leave out drafts and private pages: their title would show in the editor, and
  their link in the menu.
- A destination without a title is refused by an exception. Give another title to a page that is not translated yet, or
  leave it out. Nothing checks that a route exists before the menu is shown.
- When a provider throws an exception, the public pages show the default menu and an error is logged. The editor does not
  hide it: its page fails until the provider answers.
- Start each identifier with the name of its provider, `page:42`, so that no two are the same. When it happens, the first
  provider is kept.

An identifier holds up to 190 letters, digits and `_`, `.`, `:`, `/`, `@`, `-`. Keep it stable: a menu that names one
that no longer exists loses that link, and must be corrected before its next save.
