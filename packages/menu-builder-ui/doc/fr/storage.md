<!-- phil-dev source-sha256=5c6bfc19aefa07689d1b519ebcdb29aa5fe851b3dc94d3b0d86f6f101fa6d285 -->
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

## Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse, `menu` prend `utf8mb4_bin`, que pose sur le
mappage `BinaryKeysListener`, un service de `config/services.php` : les menus `Main` et `main` ont chacun leur ligne.
PostgreSQL et SQLite comparent déjà ces noms octet par octet.

## Mise à niveau depuis 0.1

Jusqu'à la 0.2, cette colonne gardait sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui l'amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit la table et retient
les écritures pendant ce temps : choisissez un moment calme si elle est grande. Chaque ligne est gardée. Sur PostgreSQL
et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Deux menus dont les noms diffèrent par la casse
partageaient une seule ligne : le site montrait pour les deux ce qui avait été enregistré en dernier. Après la
migration, la ligne est au nom qu'elle porte ; ouvrez l'autre menu, revenu à son état par défaut, et enregistrez-le de
nouveau.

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
