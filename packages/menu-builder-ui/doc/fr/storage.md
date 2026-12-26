<!-- phil-dev source-sha256=901c94d7dee62de12779df2c1ad260771af5a0653578711b617d9178ad7e8819 -->
# Rangement

Une table, mappée avec Doctrine ORM. Une fois le mappage de l'[installation](installation.md) en place, Doctrine
Migrations écrit sa migration :

```sh
bin/console doctrine:migrations:diff
```

| `phil_menu_outline` | Contenu |
|---|---|
| `menu` | Le nom du menu : la clé primaire |
| `outline` | Les éléments, en JSON ; `NULL` quand le menu est revenu à son état par défaut |
| `revision` | Combien de fois il a été enregistré ou remis par défaut |
| `updated_at` | Quand, en UTC |

Un enregistrement est une seule instruction, dans une transaction, sur la révision ouverte par la page. Quand la ligne
est à une autre révision, rien n'est écrit et `MenuConflict` est lancée. Un menu remis par défaut garde sa ligne, pour
qu'une page ouverte avant ne puisse pas l'écraser.

La table ne garde pas le nom de la personne qui a modifié.

## Événements

`MenuSaved` et `MenuReset` sont envoyés après la transaction. Videz-y les pages que vous gardez en cache, ou notez qui a
enregistré :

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

## Depuis le code

```php
use Phil\MenuBuilderUi\Domain\Enum\Move;

$menu = $editor->menu('footer');
$draft = $editor->open($menu);
$entry = $editor->newEntry('contact');

$outline = $draft->outline->with($entry)->move($entry->key, Move::Up, $menu->maxLevels);

$editor->save($menu, $outline, $draft->revision);
```

`$editor` est le service `MenuEditor`. `menu()` rend `null` pour un menu qui n'est pas déclaré.
