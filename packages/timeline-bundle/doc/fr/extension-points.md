<!-- phil-dev source-sha256=26a270c563c15cd7493f8cd273f8316c01d835d9acf24a64013823d978040738 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner des entrées aux lignes du temps | Implémentez `EntrySourceInterface` ; l'autoconfiguration étiquette le service `phil_timeline.source` |
| Garder ailleurs les entrées saisies à la main | Faites pointer l'alias `EntryStoreInterface` vers votre propre service, avec `store` à `doctrine` ou `memory` |
| Changer les textes | Traduisez les clés du domaine `phil_timeline` dans les traductions de l'application |
| Changer le balisage | Surchargez `@PhilTimeline/timeline.html.twig`, `@PhilTimeline/chronicle.html.twig` ou `@PhilTimeline/_items.html.twig` dans `templates/bundles/PhilTimelineBundle/`, ou écrivez le vôtre à partir de `timeline_view()` |

## Les textes

| Clé | Anglais |
|---|---|
| `date.circa`, `date.before`, `date.after` | `c. %date%`, `before %date%`, `after %date%` |
| `date.decade`, `date.century`, `date.bce` | `%year%s`, `%ordinal% century`, `%date% BCE` |
| `date.spring`, `date.summer`, `date.autumn`, `date.winter` | `spring %year%`, `summer %year%`, `autumn %year%`, `winter %year%` |
| `date.spring.within` et les trois autres | La saison après d'autres mots, « avant le printemps 2001 » : `spring %year%`, avec son article en français |
| `date.span`, `date.since` | `%start% to %end%`, `since %start%` |
| `date.span.season` | `%start% to %end%`, quand la fin est une saison |
| `timeline.empty`, `timeline.truncated` | `Nothing on this timeline yet.`, `Only the first %count% entries are shown.` |
| `timeline.unthreaded`, `timeline.outside_eras` | `Other entries`, `Outside the periods` |
| `timeline.thread`, `timeline.place`, `chronicle.unplaced` | `Thread: %thread%`, `Place: %place%`, `Without a place` |
