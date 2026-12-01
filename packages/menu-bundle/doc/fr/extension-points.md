<!-- phil-dev source-sha256=8955ede6bc5c54f0176935a5afd7135459d94a5b931b30290f97a676130a0d76 -->
# Constructeurs et décorateurs

## `MenuBuilder`

```php
interface MenuBuilder
{
    public function name(): string;
    public function build(MenuContext $context): Menu;
}
```

Un constructeur fabrique un menu, nommé par `name()` ; deux constructeurs du même nom sont refusés. Il peut lire les
éléments dans du code, une table ou un fichier de configuration, et utiliser le `MenuContext` : la route, ses
paramètres, le chemin, la langue.

## `MenuDecorator`

```php
interface MenuDecorator
{
    public function supports(string $menu): bool;
    public function decorate(MenuItem $item, MenuContext $context): MenuItem;
}
```

Un décorateur modifie les éléments des menus qu'il prend en charge. Les décorateurs s'exécutent par ordre de priorité,
la plus élevée en premier (`#[AsTaggedItem(priority: 10)]` sur la classe), chacun sur chaque élément, les enfants avant
leur parent : un décorateur qui ajoute les compteurs des enfants à leur parent les lit déjà comptés.

Ce qu'une application met dans des décorateurs : le nombre d'entrées de chaque section et de ses nouvelles entrées, à
partir de ses propres tables et de son propre cache ; des classes qui trient ou filtrent les cartes dans le navigateur ;
un badge, une icône, un attribut ; des enfants qui viennent d'ailleurs.

## `Menus`

Le service qui les assemble : `get($name, $context)` construit le menu, exécute les décorateurs, puis marque l'élément
courant. Un nom inconnu lance `InvalidMenu`, qui liste les menus existants.

## Traductions

Les libellés des menus sont dans le domaine de traduction `phil_menu`. Les libellés qui suivent un nombre —
`menu.count`, `menu.new` — sont dans le catalogue `phil_menu+intl-icu`, en ICU MessageFormat : une application les
redéfinit dans son propre `translations/phil_menu+intl-icu.<locale>.*`, où `{count}` choisit la forme du pluriel et `#`
l'écrit.
