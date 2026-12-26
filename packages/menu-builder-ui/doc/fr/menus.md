<!-- phil-dev source-sha256=627e0ab1976cccd156ff6663f707113b3b2cd512aeccd31214b1a0f18da192f8 -->
# Menus

## Déclarer un menu à modifier

Chaque menu est un service `StoredMenu`. L'autoconfiguration l'étiquette pour `phil/menu-bundle` et pour l'éditeur :

```yaml
# config/services.yaml
services:
    app.menu.main:
        class: Phil\MenuBuilderUi\Application\StoredMenu
        autowire: true
        autoconfigure: true
        arguments:
            $name: main
            $title: 'Main menu'
            $maxLevels: 2
            $default: '@App\Menu\DefaultMainMenu'
```

| Argument | Rôle |
|---|---|
| `$name` | Le nom donné à `menu()` dans les gabarits : au plus 100 lettres, chiffres, `_`, `-` et `.` |
| `$title` | Le nom que l'éditeur affiche |
| `$maxLevels` | 1 pour un menu plat, au plus 5. Par défaut, 2 |
| `$default` | Un `MenuBuilder` ou un `Menu`, affiché tant que rien n'est enregistré |

Sans autoconfiguration, donnez au service les étiquettes `phil_menu.builder` et `phil_menu_builder_ui.menu`.

## Le menu par défaut

Un site qui a déjà son menu dans le code le garde comme menu par défaut :

```php
namespace App\Menu;

use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;

final readonly class DefaultMainMenu implements MenuBuilder
{
    // Another name than the edited menu: phil/menu-bundle refuses two builders of the same one.
    public function name(): string
    {
        return 'main_default';
    }

    public function build(MenuContext $context): Menu
    {
        return Menu::of($this->name(), [
            MenuItem::of('home', 'menu.home')->withRoute('app_home'),
            MenuItem::of('games', 'menu.games')->withRoute('app_games'),
        ], 'messages');
    }
}
```

La première fois qu'on modifie le menu, ses éléments viennent du menu par défaut : leur ordre, leurs niveaux, et leurs
libellés traduits dans chaque langue. Un élément garde son lien quand une des 500 premières
[destinations](destinations.md) mène à la même route avec les mêmes paramètres, ou à la même adresse. Sinon il le perd,
et la page le dit. Les niveaux de trop sont ramenés au maximum. Un menu par défaut de plus de 200 éléments n'est pas
repris.

Les icônes, les descriptions, les comptes et les attributs ne se modifient pas ici. Ajoutez-les par un `MenuDecorator`
de `phil/menu-bundle`, qui s'applique aussi aux menus modifiés.

## Ce qui est affiché

- Le libellé dans la langue du visiteur ; sinon celui de la même langue ailleurs, `fr` pour `fr_CA` ; sinon celui de la
  première des langues configurées qui en a un.
- Un élément dont la destination n'existe plus perd son lien. Il reste comme titre tant qu'il contient d'autres éléments.
- Un élément qui ne mène nulle part et ne contient rien n'est pas affiché.
- Quand la ligne est illisible, ou qu'un fournisseur de destinations échoue, le menu par défaut est affiché et une
  erreur est journalisée. Le site reste en ligne.

Réduire `$maxLevels` ne change pas un menu enregistré : le public voit ses niveaux jusqu'à ce que quelqu'un l'ouvre et
l'enregistre. De même, les libellés d'une langue retirée de la configuration partent au prochain enregistrement.

Afficher un menu fait une requête, puis demande une fois ses destinations aux fournisseurs. `phil/menu-bundle` construit
un menu une seule fois par page.
