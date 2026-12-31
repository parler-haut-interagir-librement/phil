<!-- phil-dev source-sha256=7259c921574d838610e1c91b39491a1ab0cef8edbfd53bf14991534e5d9a24d9 -->
# Twig

| Fonction | Donne |
|---|---|
| `almanac_dates(from, until, tags)` | Les `ComputedDate` qui touchent la période, sa fin exclue, triées par début puis par titre ; `tags` garde celles qui portent l'une de ces étiquettes |
| `sun_times(place, day = 'today')` | Le `SolarDay` d'un lieu (un nom de `phil_almanac.places`, ou un `Place`) pour un jour |
| `almanac_eclipses(from, until, body = null)` | Les `SolarEclipse` et les `LunarEclipse` dont le maximum tombe dans la période, sa fin exclue, dans l'ordre ; `'solar'` ou `'lunar'` en garde un seul astre |
| `almanac_eclipse_view(eclipse)` | L'`EclipseView` de la région du site, `phil_almanac.eclipses.visible_from` : `kind`, `at`, `magnitude`, `place` ; null quand elle ne voit pas l'éclipse |
| `almanac_eclipse_mention(eclipse, locale = null)` | La phrase à écrire à côté d'une éclipse, traduite : « Partielle, visible depuis le Québec », « Non visible depuis le Québec » ; null sans région |

`from` et `until` sont des dates — tout `DateTimeInterface`, y compris un `DateTime` modifiable —, prises comme les
instants qu'elles sont, ou un texte que `DateTimeImmutable` lit dans le fuseau horaire de l'almanach : `'2026-10-01'`
correspond à minuit dans ce fuseau, quel que soit le fuseau horaire par défaut de PHP. Chaque date a sa `definition` —
`key`, `title`, `tags` — et son `span` — `start`, `end`, `allDay`, `days()`.

```twig
<ul>
    {% for date in almanac_dates('now', '+1 month', ['holiday']) %}
        <li>{{ date.definition.title }}, {{ date.span.start|date('j F') }}</li>
    {% endfor %}
</ul>
```

## Le Soleil d'un lieu

`sun_times()` lit un texte dans le fuseau horaire du lieu (`'today'` est le jour courant du lieu) et une date comme
l'instant qu'elle est. Son `SolarDay` a `noon`, `sunrise()`, `sunset()`, `dawn()` et `dusk()` (le crépuscule civil par
défaut, ou `Twilight::Nautical` et `Twilight::Astronomical`), et `dayLength()` en secondes. Sous le Soleil de minuit ou
dans la nuit polaire, `sunrise()` et `sunset()` sont null : un gabarit les vérifie. Chaque instant est dans le fuseau
horaire du lieu ; `date('H:i', false)` le conserve.

```twig
{% set day = sun_times('montreal') %}
{% if day.sunrise %}
    <p>Sunrise {{ day.sunrise|date('H:i', false) }}, sunset {{ day.sunset|date('H:i', false) }}.</p>
{% endif %}
```

Un lieu que la configuration n'a pas est une `InvalidArgumentException` qui énumère ceux qu'elle a.

## Éclipses

```twig
{% for eclipse in almanac_eclipses('now', '+2 years') %}
    <li>{{ eclipse.kind.value }} {{ eclipse.at|date('j F Y, H:i') }}</li>
{% endfor %}
```

Une `LunarEclipse` a aussi ses phases : `penumbral`, `partial` et `total`, chacune un début et une fin, ou null.
Déclarées avec `eclipses: true`, ce sont aussi des dates de l'almanach, parmi les autres de `almanac_dates()`.

### Vue de la région du site

`almanac_eclipse_view()` et `almanac_eclipse_mention()` prennent une éclipse d'`almanac_eclipses()` ou une date
d'`almanac_dates()` : une date qui n'est pas une éclipse donne null.

```twig
{% for date in almanac_dates('now', '+2 years', ['eclipse']) %}
    <li>
        {{ date.definition.title }}, {{ date.span.start|date('j F Y') }}
        {% set mention = almanac_eclipse_mention(date) %}
        {% if mention %}<small>{{ mention }}</small>{% endif %}
    </li>
{% endfor %}
```

La mention dit ce que la région voit, pas ce que l'éclipse est ailleurs : une éclipse totale est « Partielle » de la
plupart des lieux. `almanac_eclipse_view(date).at` est le maximum là-bas, dans le fuseau horaire du lieu. Les phrases
sont les clés `phil_almanac.eclipse.*` du domaine `phil_almanac`, qu'une application peut surcharger. `region` suit
« from » en anglais, `Quebec`, et « depuis » en français, `le Québec`. Un site en plusieurs langues donne une clé à lui
dans ce domaine.

`phil/calendar-bundle` affiche les mêmes dates parmi ses événements.
