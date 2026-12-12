<!-- phil-dev source-sha256=5ab7673a999ee77da6592d93edc2fb01264f9cd9f7234761d76c2ddfe6c5a2a8 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Contribution` | Ce qu'envoie un affichage : son chemin, ses clics et sa profondeur de défilement. |
| `ContributionJson` | Lit la balise d'un affichage, dans ses limites. |
| `ContributionRecorder` | Change une contribution en comptes, un par cellule et par affichage. |
| `RecordOutcome` | Enregistrée, refusée par le visiteur, sous aucune route déclarée, ou rien à enregistrer. |
| `HeatmapPlan` | Les routes déclarées, le niveau le plus fin, la période, le seuil et les zones exclues d'un site. |
| `SmallNumberThreshold` | Le nombre d'affichages sous lequel aucun compte n'est montré seul, au moins 2. |
| `DeviceClass` | Ordinateur, tablette ou mobile. |
| `Point` | Où un clic est tombé, en deux fractions de la page. |
| `ExcludedArea` | Une partie d'une page où aucun clic ne compte. |
| `ScrollBand` | Jusqu'où un affichage a lu, par bandes de 5 %. |
| `Grid\GridCell` | Un carré de la grille hiérarchique, de la page entière jusqu'au niveau 8. |
| `Period\HeatmapPeriod` | La semaine ISO ou le mois, en UTC, où une contribution est comptée. |
| `Period\PeriodGranularity` | Semaine ISO ou mois. |
| `Store\HeatmapKey` | La carte à laquelle appartient un compte : site, route, classe d'appareil et période. |
| `Store\HeatmapStore` | Où les comptes sont gardés. |
| `Store\InMemoryHeatmapStore` | Des comptes gardés le temps d'un processus. |
| `Reading\HeatmapReader` | Lit une carte de clics ou de défilement sous le seuil de petit nombre. |
| `Reading\ClickHeatmap` | Les cellules d'une carte de clics qui peuvent être montrées, ou une carte retenue. |
| `Reading\ShownCell` | Une cellule montrée et les affichages qui l'ont atteinte. |
| `Reading\ScrollHeatmap` | Les paliers d'une carte de défilement qui peuvent être montrés, ou une carte retenue. |
| `Reading\ScrollStep` | Une profondeur et les affichages qui ont lu au moins jusque-là. |
| `Rendering\SvgHeatmapRenderer` | Dessine une carte de clics en SVG à poser sur une capture de la page. |
| `Exception\HeatmapsException` | Toute exception de la bibliothèque. |
| `Exception\InvalidContribution` | Une balise qui n'est pas une contribution, ou qui dépasse une limite. |
| `Exception\InvalidHeatmapValue` | Un réglage ou une valeur gardée avec lesquels la bibliothèque ne peut rien faire. |
