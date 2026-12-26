<!-- phil-dev source-sha256=ac73a578f6119090a9a2b076639f6920d299a0df71293c5bd9b5745214263d9e -->
# phil/editorial-calendar-bundle

**Un calendrier éditorial pour Symfony : de l'idée à la page publiée, par jour, semaine ou mois, des lots qui sortent en
entier ou pas du tout, et des flux iCalendar privés.**

phil/editorial-calendar-bundle est le bundle Symfony de `phil/editorial-calendar`. Une équipe voit ce qui s'en vient par
jour, semaine ou mois, prévoit une idée avant que son contenu existe, la mène à prête puis planifiée, et la déplace à un
autre jour depuis sa page ou en la glissant. Les jours vides, les contenus en double et ce qui n'est pas prêt
ressortent.

**Un lot sort en entier ou pas du tout** : les contenus et le calendrier changent dans une seule transaction, au moment
du lot ou à la main.

Le bundle ne sait pas ce que publier veut dire pour vos contenus : un service de votre application le fait, ou les
gestionnaires de `phil/scheduled-transitions-bundle`. Sans lui, le calendrier note seulement ce que les gens publient.

## État

| Partie | État |
|---|---|
| Le calendrier par jour, semaine et mois, ses filtres et sa revue, sans JavaScript | Implémenté et testé |
| Les éléments : d'une idée sans contenu à publié, déplacés par un formulaire ou en glissant | Implémenté et testé |
| Les lots publiés en entier ou pas du tout, à la main ou à leur moment | Implémenté et testé |
| La commande qui publie ce qui est dû, avec ses essais | Implémenté et testé |
| Les transitions de `phil/scheduled-transitions-bundle`, montrées et employées pour publier | Implémenté et testé |
| Les adresses iCalendar secrètes, une par compte | Implémenté et testé |
| Export et effacement avec `phil/privacy-bundle` | Implémenté et testé |
| Commentaires de l'équipe sur un élément | Pas écrit |
| Rappels aux auteurs et autrices | Pas écrit : écoutez les événements |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, les pages, la commande. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Planifier](doc/fr/planning.md) | Les pages, les droits, les éléments, les lots, les fuseaux horaires. |
| [Publier](doc/fr/publishing.md) | Le service qui publie, à la main et au moment prévu, les échecs. |
| [S'abonner](doc/fr/subscribing.md) | Les adresses iCalendar secrètes. |
| [Vie privée](doc/fr/privacy.md) | Ce qui est gardé, export et effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements, les gabarits. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les vôtres. |
| [Référence](doc/fr/reference.md) | Chaque classe publique et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_editorial_calendar.yaml
phil_editorial_calendar:
    time_zone: America/Toronto
```

```yaml
# config/routes/phil_editorial_calendar.yaml
phil_editorial_calendar:
    resource: '@PhilEditorialCalendarBundle/config/routes.php'
    prefix: /admin/calendar
```

```php
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\ItemInput;

// $planner is the service EditorialPlanner.
$item = $planner->plan(new ItemInput('Ten years of the library', 'en', (string) $user->id, 'article:42', new DateTimeImmutable('2027-03-01 09:00')));
```

Donnez ensuite `PHIL_EDITORIAL_VIEW`, `PHIL_EDITORIAL_PLAN` et `PHIL_EDITORIAL_PUBLISH` par un voter : sans lui,
personne ne voit le calendrier.

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-sodium`, Symfony 8.2 ou une version
plus récente, et Doctrine ORM 3.8 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
