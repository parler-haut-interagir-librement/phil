<!-- phil-dev source-sha256=0aeeaf784f6ed8a35d0003851b4dd279e76a367d5ec386cc4c752e8d0e74b1cd -->
# Destinations

Dans l'éditeur, on choisit où mène un élément parmi les destinations que votre application offre. Le menu garde
l'identifiant de la destination, jamais une adresse. Quand une page change d'adresse, le menu suit.

## Dans la configuration

`FixedDestinations` contient les pages qui ont leur propre route et les comptes du site ailleurs :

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

Chacune a une `route` ou une `url`, pas les deux. Le `group` est le titre sous lequel elle est rangée. Avec un domaine
de traduction, les titres et les groupes sont traduits ; sans lui, ils s'affichent comme ils sont écrits.

`phil/menu-bundle` vérifie chaque adresse : sur le site, ou `https:`, `http:`, `mailto:` ou `tel:`. `localhost` est
refusé sauf si `$allowLocalhost` est vrai.

## Depuis vos propres pages

Implémentez `DestinationProvider` pour ce qui est dans une base de données. L'autoconfiguration le trouve :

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

`searchPublished()` et `findPublished()` représentent vos propres requêtes.

- `offer()` remplit les listes de l'éditeur. Donnez au plus `$limit` destinations.
- `find()` s'exécute à chaque page qui affiche le menu. Elle reçoit tous les identifiants du menu, ceux des autres
  fournisseurs aussi : ignorez ceux que vous ne connaissez pas, et lisez les vôtres en une requête.
- Ce qu'un fournisseur donne peut être publié. Laissez de côté les brouillons et les pages privées : leur titre
  apparaîtrait dans l'éditeur, et leur lien dans le menu.
- Une destination sans titre est refusée par une exception. Donnez un autre titre à une page qui n'est pas encore
  traduite, ou laissez-la de côté. Rien ne vérifie qu'une route existe avant l'affichage du menu.
- Quand un fournisseur lance une exception, les pages publiques montrent le menu par défaut et une erreur est
  journalisée. L'éditeur ne la cache pas : sa page échoue tant que le fournisseur ne répond pas.
- Commencez chaque identifiant par le nom de son fournisseur, `page:42`, pour que deux ne soient jamais pareils. Si cela
  arrive, le premier fournisseur l'emporte.

Un identifiant a au plus 190 lettres, chiffres et `_`, `.`, `:`, `/`, `@`, `-`. Gardez-le stable : un menu qui en nomme
un disparu perd ce lien, et doit être corrigé avant son prochain enregistrement.
