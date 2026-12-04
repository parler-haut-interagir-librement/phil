<!-- phil-dev source-sha256=8ccd1b58f7e2b09d0e4548e04d134196b6b0e38d7157680e7a62587491b1b0bc -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire le prix, le poids ou le rabais des codes propres à un magasin | Décrivez les dispositions du magasin avec `VariableMeasure\Layout` et passez-les à `VariableMeasureReader`, dans l'ordre où elles sont essayées |
| Dessiner un code autrement | Lisez `Barcode::$modules`, `$guards` et `$legend`, placés en modules, et mettez-les à l'échelle ; `RenderOptions` donne les zones de silence et les hauteurs qu'exigent les normes |
| Vérifier une étiquette avant l'impression | Appelez `Render\LabelFit::check()` avec la taille de l'étiquette |
| Lire un lecteur doté d'un préfixe, d'un suffixe ou d'un substitut du séparateur de groupe | Construisez un `Scanner\ScannerInput` avec eux, une seule fois, et partagez-le |

Les classes sont finales : on les compose, on ne les étend pas. Chaque exception implémente `Exception\BarcodeException`.
