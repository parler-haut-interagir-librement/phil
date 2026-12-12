<!-- phil-dev source-sha256=6fa1e848db99404c3f3cc6d5cdfe5e1329853752f860ae64e04893950022647b -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les comptes dans une base de données | Implémentez `HeatmapStore` : une ligne par clé et par cellule, et par clé et par bande de défilement, chacune avec son compte ; `add()` écrit un affichage d'un coup |
| Borner autrement la balise | Donnez à `ContributionJson` d'autres `maxBytes` et `maxClicks` |
| Cartographier plus fin ou plus grossier | Donnez à `HeatmapPlan` un autre `finestLevel`, de 1 à 8 |
| Réunir les comptes par semaine | Donnez à `HeatmapPlan` la granularité `PeriodGranularity::IsoWeek` |
| Dessiner autrement une carte | Lisez les `ClickHeatmap` et `ScrollHeatmap` de `HeatmapReader` : leurs cellules et leurs paliers se montrent tels quels |
