<!-- phil-dev source-sha256=2b92ef13a3e4993a05aee746c064d35d8bb020914c5803c8b84cec3457790a31 -->
<!-- phil-dev source-sha256=0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Lire une autre langue | Implémenter `Language` : son code, ses mots comme des valeurs `Word`, et sa façon de redire une lecture ; la passer à `DateReader` |
| Lire le français ou l'anglais autrement | N'étendre aucune des deux classes : implémenter `Language`, et reprendre leurs mots avec `French::words()` ou `English::words()` |
| Pencher vers le passé | Passer `Preference::Past` dans le `ReadingContext` |

Les expressions d'une langue sont des mots en minuscules, séparés par une seule espace, un trait d'union ou une
apostrophe ; les accents sont comparés sans leurs signes. `DateReader` refuse avec `InvalidLanguage` une langue dont
les expressions enfreignent cette règle, ou qui nomme deux fois la même expression.
