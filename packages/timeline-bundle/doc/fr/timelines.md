<!-- phil-dev source-sha256=c036d72f933dd02da31c31e0905ec57ccc3efd0fda15e03ad84709a1c8970828 -->
# Lignes du temps

Une ligne du temps se déclare dans la configuration : son nom, son titre, ses sources, ses fils et ses ères.
`Chronology` met ses entrées en ordre ; les gabarits les montrent.

## Les entrées

Une `Entry` dit ce qui s'est passé, quand, jusqu'à quand, sur quel fil, où, et la page qui en dit plus :

```php
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Place;

new Entry(
    'conference-2024',
    'A talk on timelines',
    FuzzyDate::parse('2024-05-14'),
    end: FuzzyDate::parse('2024-05-16'),
    thread: 'talks',
    summary: 'Three days in Montreal.',
    url: '/talks/2024',
    place: new Place('montreal', 'Montreal', 45.50, -73.57),
);
```

| Partie | Règle |
|---|---|
| Identifiant | Une lettre ou un chiffre, puis jusqu'à 63 lettres, chiffres, `.`, `_`, `:` ou `-` ; unique dans sa source |
| Titre | De 1 à 200 caractères, sans espaces autour |
| Fin | Pas avant le début |
| Fil | Un identifiant ; un fil que la ligne du temps ne déclare pas range l'entrée avec celles sans fil |
| Résumé | De 1 à 1 000 caractères, sans espaces autour |
| Adresse | Un chemin du site, qui commence par un seul `/`, ou une adresse `http` ou `https` ; jamais `javascript:`, `//hôte` ni une barre oblique inversée |
| Lieu | Un identifiant, un libellé, et une latitude et une longitude ensemble ou aucune |

## Les sources

Une source donne les entrées d'une ligne du temps. Tout service qui implémente `EntrySourceInterface` en est une, sous
le nom qu'il donne : le bundle l'étiquette `phil_timeline.source` par l'autoconfiguration.

```php
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;

final readonly class TalkSource implements EntrySourceInterface
{
    public function __construct(private TalkRepository $talks)
    {
    }

    public function name(): string
    {
        return 'talks';
    }

    public function entries(string $timeline, int $limit): iterable
    {
        foreach ($this->talks->latest($limit) as $talk) {
            yield new Entry('talk-'.$talk->id, $talk->title, FuzzyDate::fromDateTime($talk->givenAt), thread: 'talks');
        }
    }
}
```

`Chronology` demande à chaque source d'une ligne du temps une entrée de plus que le maximum montré, et n'en lit pas
davantage, même quand une source en donne plus. Il trie par date les entrées de toutes les sources, garde les plus
anciennes, et signale dans `TimelineView::$truncated` qu'il y en avait d'autres. Deux entrées de même date gardent
l'ordre des sources de la ligne du temps, puis l'ordre donné par leur source. Une source qui donne deux fois un
identifiant garde le premier.

Une ligne du temps qui nomme une source qu'aucun service ne donne échoue au moment d'être montrée, avec
`InvalidTimeline` ; deux sources du même nom échouent aussi.

## Les ères et les fils

Une ère est une période avec un début et une fin, ou sans fin tant qu'elle dure. Une ère d'un fil ne contient que les
entrées de ce fil ; une ère sans fil contient les entrées de tous les fils. Une entrée tombe dans la première ère, par
début, dont l'étendue contient la minute où sa date se range : une page la montre une seule fois même là où des ères se
chevauchent. Les autres sont les entrées hors de toute ère.

Un fil est une ligne qui court à côté des autres. `TimelineView::$lanes` donne un couloir par fil déclaré, dans leur
ordre, puis, s'il y en a, les entrées sans fil ou d'un fil que la ligne du temps ne déclare pas.

## Les entrées saisies à la main

Le magasin garde les entrées saisies dans une ligne du temps, sous le nom de source `entered`. Avec `store: doctrine`,
ce sont des lignes de la table `phil_timeline_entry`, ordonnées par un index sur la minute où leur date se range ; avec
`store: memory`, elles vivent aussi longtemps que le processus.

```php
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;

$store->save('career', $entry);       // in place of the entry of the same identifier
$store->find('career', 'thesis');
$store->remove('career', 'thesis');   // whether it was there
$store->clear('career');              // how many there were
```

Une ligne relue est vérifiée de nouveau selon les règles d'une entrée : une ligne modifiée à la main en une valeur que
le bundle n'écrit pas, comme une adresse `javascript:`, est refusée avec `StoredEntryUnreadable`.

## Les gabarits

`timeline()` écrit une ligne du temps en listes ordonnées, lisibles sans script et au lecteur d'écran :

```twig
{{ timeline('career') }}
{{ timeline('career', {by: 'thread', level: 3, title: 'My path'}) }}
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `by` | `era` | `era` : chaque ère, un intertitre et ses entrées, puis les entrées hors de toute ère ; `thread` : chaque fil, un intertitre et ses entrées |
| `level` | `2` | Le niveau de l'intertitre de la ligne du temps, de 1 à 6 ; les ères et les fils sont un niveau plus bas, 6 au plus |
| `title` | celui de la ligne du temps | L'intertitre |

Chaque entrée est un `li` de `data-slot` `timeline-item` avec son identifiant, `timeline-<timeline>-<source>-<entry>`,
et son fil et son lieu dans `data-thread` et `data-place`. Sa date est un `time` dont HTML lit le `datetime`, ou un
`span` quand HTML ne sait pas la dire : une saison, une décennie, un siècle, une année avant l'an 1, ou un intervalle.
Son titre mène à sa page quand elle en a une. Chaque valeur est échappée.

Une application qui écrit son propre balisage prend les entrées de `timeline_view()`, et les mots de `timeline_date`,
`timeline_span()` et `timeline_text()` :

```twig
{% set view = timeline_view('career') %}
{% for item in view.items %}
    {{ item.entry.title }}, {{ timeline_span(item.entry.date, item.entry.end) }}
{% endfor %}
{{ '1820~'|timeline_date('fr') }}
```

## La vue chronique

Avec `chronicle: true`, `timeline_chronicle()` raconte une ligne du temps par lieu : chaque lieu, un intertitre et la
liste ordonnée de ses entrées, les lieux dans l'ordre de leur première entrée, puis les entrées sans lieu.

```twig
{{ timeline_chronicle('campaign', {level: 2}) }}
```

Deux entrées sont au même lieu quand leurs lieux ont le même identifiant ; la première entrée donne au lieu son libellé
et ses coordonnées. Un lieu qui a des coordonnées les porte dans `data-latitude` et `data-longitude`, pour qu'une carte
les lise et s'y centre, et les entrées du lieu portent `data-place`, pour qu'une carte éclaire le lieu d'une entrée. Le
bundle ne fournit aucun script : une carte de l'application lit ces attributs. `timeline_chronicle_view()` donne la
`ChronicleView` à un gabarit de l'application.
