# Storage

One table, mapped with Doctrine ORM. Once the mapping of [Installation](installation.md) is in place, Doctrine Migrations
writes its migration:

```sh
bin/console doctrine:migrations:diff
```

| `phil_menu_outline` | Holds |
|---|---|
| `menu` | The name of the menu: the primary key |
| `outline` | The entries, in JSON; `NULL` when the menu went back to its default |
| `revision` | How many times it was saved or put back |
| `updated_at` | When, in UTC |

A save is one statement, in one transaction, on the revision the page was opened at. When the row is at another one,
nothing is written and `MenuConflict` is thrown. A menu put back to its default keeps its row, so that a page opened
before cannot save over it.

The table holds no name of who edited.

## Events

`MenuSaved` and `MenuReset` are dispatched after the transaction. Clear there the pages you keep in a cache, or note who
saved:

```php
namespace App\Menu;

use Phil\MenuBuilderUi\Application\Event\MenuSaved;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class NoteSavedMenu
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(MenuSaved $event): void
    {
        $this->logger->info('The menu "{menu}" was saved, revision {revision}.', ['menu' => $event->menu, 'revision' => $event->revision]);
    }
}
```

## From code

```php
use Phil\MenuBuilderUi\Domain\Enum\Move;

$menu = $editor->menu('footer');
$draft = $editor->open($menu);
$entry = $editor->newEntry('contact');

$outline = $draft->outline->with($entry)->move($entry->key, Move::Up, $menu->maxLevels);

$editor->save($menu, $outline, $draft->revision);
```

`$editor` is the service `MenuEditor`. `menu()` returns `null` for a menu that was not declared.
