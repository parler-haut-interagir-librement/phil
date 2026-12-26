<!-- phil-dev source-sha256=cba78b15773d2863332bb5fa44f5537a26af2e6ab8ce21b478f44159d7b7636f -->
# Installation

```sh
composer require phil/editorial-calendar-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-sodium`, Symfony 8.2 ou une
version plus récente et Doctrine ORM 3.8 ou une version plus récente.

## Les tables

Les entités sont mappées quand DoctrineBundle est enregistré. Écrivez la migration, lisez-la, puis exécutez-la :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Elle crée `phil_editorial_item`, `phil_editorial_batch` et `phil_editorial_feed_token`.

## Les pages

```yaml
# config/routes/phil_editorial_calendar.yaml
phil_editorial_calendar:
    resource: '@PhilEditorialCalendarBundle/config/routes.php'
    prefix: /admin/calendar
```

| Route | Page |
|---|---|
| `phil_editorial_calendar` | Le calendrier, par jour, semaine ou mois. |
| `phil_editorial_move` | Déplace un élément à un autre jour. |
| `phil_editorial_unplaced` | Les éléments sans date. |
| `phil_editorial_item_new` | Le formulaire d'un nouvel élément. |
| `phil_editorial_item` | Un élément. |
| `phil_editorial_batches` | Les lots encore à publier. |
| `phil_editorial_batch` | Un lot. |
| `phil_editorial_feed` | L'adresse secrète du compte connecté. |
| `phil_editorial_feed_file` | Le flux iCalendar d'une adresse secrète. |

Les pages demandent Twig, le traducteur, les jetons CSRF du framework et `twig/intl-extra` :

```sh
composer require symfony/asset symfony/twig-bundle symfony/translation symfony/security-bundle symfony/ux-twig-component twig/extra-bundle twig/intl-extra
```

Elles étendent la mise en page de `phil/ux-kit-bundle`, sauf si `layout` nomme la vôtre. Cette mise en page appelle la
recette `SkipLink` du kit, que le Symfony UX Toolkit copie dans l'application :

```sh
php bin/console ux:install skip-link --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

Une mise en page à vous n'a besoin ni de la recette, ni de `symfony/ux-twig-component`.

Sans ces paquets, les routes existent et leurs pages échouent ; le flux iCalendar n'a besoin de rien de cela. Une
application de calendrier ne se connecte nulle part : laissez le chemin `/feed/{secret}.ics` hors du contrôle d'accès du
pare-feu, le secret étant sa clé.

## La feuille de style et le glissement

`symfony/asset-mapper` sert la feuille de style, que la mise en page par défaut charge avec `symfony/asset`. Elle place
les jours en grille et ne change aucune police. Ajoutez-la à une mise en page à vous :

```twig
<link rel="stylesheet" href="{{ asset('phil-editorial-calendar/editorial-calendar.css') }}">
```

Avec `symfony/stimulus-bundle`, activez le contrôleur dans `assets/controllers.json`, pour déplacer un élément en le
glissant :

```json
{
    "controllers": {
        "@phil/editorial-calendar-bundle": {
            "editorial-calendar": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

## La commande

Une fois un [service qui publie](publishing.md) configuré, publiez ce qui est dû, par exemple chaque minute :

```sh
* * * * * php /srv/app/bin/console phil:editorial-calendar:publish
```
