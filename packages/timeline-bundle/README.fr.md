<!-- phil-dev source-sha256=a714fa42b1b84e9e0f8e1bac00e5e061f027dbf3b7d087f26060ca887426edd3 -->
# phil/timeline-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/timeline-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/timeline-bundle)

**Raconter une histoire en dates : des lignes du temps d'ères et de fils parallèles, aux dates floues comme « 18XX ».**

phil/timeline-bundle met des entrées datées en ordre et les montre en ligne du temps : une carrière, l'histoire d'un
projet, une famille, un monde imaginaire. Une entrée peut être connue à la minute ou seulement au siècle : « 1820 »,
« printemps 1820 », « mai 1820 », « vers 1820 », « avant 1820 », « les années 1820 », « 19e siècle ». Le bundle trie ces
dates ensemble, selon des règles qu'il écrit noir sur blanc, et dit chacune comme un lecteur la dirait, en anglais ou en
français, avec les mois et l'ordre des parties venus d'ICU.

Une ligne du temps réunit ses entrées depuis des sources : les entrées saisies à la main, que le bundle garde dans sa
propre table, et tout service de l'application qui donne des entrées — les événements d'un calendrier, les articles
d'un site. Elle les regroupe par ère, une période avec un début et une fin ou pas encore de fin, et par fil, une ligne
qui court à côté des autres : une personne, un projet, un pays.

Les gabarits écrivent une ligne du temps en listes ordonnées, lisibles sans script et au lecteur d'écran, avec les
classes de la frise du kit PHIL UX. La vue chronique, en option, raconte la même ligne du temps par lieu : chaque lieu
et ce qui s'y est passé, ses coordonnées prêtes pour une carte.

C'est un bundle Symfony. Il ne garde aucun état sauf les entrées saisies à la main, et lit ses sources jusqu'à une
entrée de plus que ce qu'une ligne du temps montre.

## État

| Partie | État |
|---|---|
| `FuzzyDate` : dates à la minute, au jour, au mois, à la saison, à l'année, à la décennie ou au siècle ; vers, au plus tard, au plus tôt ; fuzzées | Implémenté et testé |
| `DateWriter` : dates et intervalles dits en anglais ou en français, avant l'ère commune compris | Implémenté et testé |
| `Chronology`, `TimelineView` : entrées de chaque source en ordre, par ère et par fil, coupées au maximum montré | Implémenté et testé |
| `ChronicleView` et `timeline_chronicle()` : la ligne du temps par lieu, avec les coordonnées pour une carte | Implémenté et testé |
| Les magasins des entrées saisies à la main : Doctrine DBAL, avec sa table dans le schéma de l'ORM, et mémoire | Implémenté et testé |
| Les gabarits : `timeline()`, par ère ou par fil, listes ordonnées avec les classes du kit | Implémenté et testé |
| Un formulaire et une page d'administration pour saisir des entrées à la main | Non prévu pour la 0.1 |
| La source des événements de `phil/calendar-bundle` | Non prévu pour la 0.1 |
| Une carte qui suit la chronique, par `phil/map-bundle` | Non prévu pour la 0.1 |
| Les calendriers des mondes imaginaires | Non prévu pour la 0.1 |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Dates](doc/fr/dates.md) | La notation des dates, leur ordre sur une ligne du temps, et la façon de les dire. |
| [Lignes du temps](doc/fr/timelines.md) | Sources, ères, fils, magasins, gabarits et vue chronique. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes où ajouter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\TimelineBundle\PhilTimelineBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_timeline.yaml
phil_timeline:
    store: doctrine
    timelines:
        career:
            title: 'Career'
            threads: { work: 'Work', talks: 'Talks' }
            eras:
                - { id: studies, title: 'Studies', start: '1994', end: '1999' }
```

```php
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;

$store->save('career', new Entry('thesis', 'A thesis on timelines', FuzzyDate::parse('1998-06'), thread: 'work'));
```

```twig
{{ timeline('career') }}
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-intl`, `ext-mbstring` et `ext-uri`, et Symfony 8.2 ou une version plus
récente. Twig 3.32.1 ou plus récent pour les gabarits ; Doctrine DBAL 4 pour le magasin `doctrine`, et Doctrine ORM 3
pour ajouter sa table au schéma que génère l'ORM.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
