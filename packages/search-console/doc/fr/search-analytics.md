<!-- phil-dev source-sha256=399fc86d38ca944af4df6d70a64368222e0145cb27ba5d5daa2904126beb16ae -->
# Analyse de recherche

## Une propriété

`Property::of()` lit une propriété telle que Google la nomme, et refuse tout le reste avant toute requête :

| Propriété | Couvre |
|---|---|
| `sc-domain:example.com` | Chaque adresse du domaine et de ses sous-domaines, quel que soit le schéma |
| `https://example.com/blog/` | Les adresses sous le préfixe : mêmes schéma, hôte et port, et un chemin qui commence par lui |

Le domaine est lu par phil/url, en ASCII et en minuscules ; le préfixe aussi, sans requête ni fragment, terminé par une
barre oblique. `Property::domain('example.com')` donne la propriété de domaine d'un hôte. `sites()` liste les
propriétés du compte, avec ce qu'il peut faire sur chacune (`PermissionLevel`) ; une propriété d'adresse IP, que
phil/url refuse, est laissée de côté.

## Une requête

```php
use Phil\SearchConsole\Aggregation;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Filter;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchType;

$query = new SearchAnalyticsQuery(
    range: DateRange::of('2026-11-01', '2026-11-30'),
    dimensions: [Dimension::Page, Dimension::Country],
    type: SearchType::Web,
    filters: [Filter::contains(Dimension::Page, '/blog/'), Filter::equals(Dimension::Device, 'MOBILE')],
    aggregation: Aggregation::ByPage,
    dataState: DataState::Final,
    rowLimit: 25_000,
);
```

- **Les jours** : `DateRange` compte les jours comme Search Console, à l'heure de la côte du Pacifique, les deux bouts
  compris. `DateRange::lastDays(28, $now)` finit la veille de `$now`, là-bas. Google garde seize mois : un jour plus
  ancien ne donne aucune ligne.
- **Les dimensions** : les lignes sont regroupées par elles, chacune une fois, et les clés de chaque ligne viennent dans
  leur ordre. Sans dimension, le rapport a une ligne, les totaux. `Dimension::Hour` demande `DataState::HourlyAll`.
- **Le type de recherche** : le Web, l'onglet Images, Vidéos ou Actualités, Discover ou Google Actualités.
- **Les filtres** : tous doivent tenir, 20 au plus ; chacun compare une dimension — jamais la date ni l'heure, que la
  plage borne — à une expression de 4 096 octets au plus, par égalité, contenu ou une expression régulière en syntaxe
  RE2, que lit Google.
- **La façon de compter** : par propriété, chaque recherche une fois, ou par page, chaque page qu'elle a montrée ;
  `Auto` laisse Google choisir.
- **La page de lignes** : de 1 à 25 000 lignes, à partir de `startRow`.

Une requête qui enfreint l'une de ces règles lève `InvalidQuery` avant toute requête.

## Lire les lignes

`searchAnalytics()` lit une page. `rows()` lit page après page, à partir de la première ligne de la requête, jusqu'à
une page qui n'est pas pleine ou `$maxRows` lignes lues, 50 000 par défaut, à peu près ce que Google donne par jour pour
une propriété et un type de recherche. Chaque page est une requête, que compte le quota de Google.

```php
foreach ($client->rows($property, $query) as $row) {
    $row->key(Dimension::Page);   // as Google gives it
    $row->clicks;
    $row->impressions;
    $row->ctr;                    // from 0 to 1
    $row->position;               // average, from 1
    $row->provisional;
}
```

Chaque clé est gardée telle que Google la donne : une adresse de page n'est pas normalisée, une requête n'est pas
ramenée en minuscules. Une application qui fusionne deux adresses d'une même page garde les deux, et décide comment.
Les requêtes les plus rares sont laissées de côté par Google par respect de la vie privée : les totaux d'un rapport sans
la dimension de requête les comptent, les lignes par requête non, et le paquet ne cherche pas à les reconstituer.

## Journées provisoires

Avec `DataState::Final`, par défaut, un rapport ne compte que les jours que Google a fermés, deux ou trois jours en
arrière. Avec `DataState::All` ou `HourlyAll`, il compte aussi les derniers jours, et Google dit quel est le premier dont
les chiffres peuvent encore changer : `firstIncompleteDate`, ou `firstIncompleteHour`. Le paquet marque `provisional` :

- une ligne d'un jour, ou d'une heure, à partir de celui-là ;
- une ligne sans jour ni heure, quand la plage de la requête atteint ce jour : ses sommes comptent des chiffres
  provisoires.

## Copier les chiffres chaque jour

Puisque Google garde seize mois, une application qui en veut plus copie les lignes. Une copie quotidienne :

1. lit les jours depuis le dernier jour définitif qu'elle tient, avec `DataState::All`, regroupés au moins par
   `Dimension::Date` ;
2. écrit chaque ligne, par ses clés, par-dessus celle qu'elle tenait, provisoire ou non ;
3. retient le dernier jour dont aucune ligne n'est provisoire, d'où part la copie suivante.

Une ligne une fois définitive ne change plus ; une ligne provisoire est remplacée à la copie suivante.
