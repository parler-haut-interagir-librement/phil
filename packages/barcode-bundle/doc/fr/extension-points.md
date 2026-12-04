<!-- phil-dev source-sha256=7af093d9f39010c640e32ef8111bb1bea0c83a6375e986c564f5252a80f6e8b8 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Dessiner des codes ou lire des saisies dans un service | Injectez `Phil\BarcodeBundle\Application\Barcodes`, l'alias de `phil_barcode.barcodes` |
| Remplacer la façon de dessiner les codes ou de lire les saisies | Décorez ou remplacez le service `phil_barcode.barcodes` |
| Produire le rendu du champ de lecture autrement | Surchargez le gabarit `@PhilBarcode/scanner.html.twig` dans `templates/bundles/PhilBarcodeBundle/scanner.html.twig`, en gardant les cibles et les valeurs du contrôleur |
| Réagir à un code lu dans le navigateur | Écoutez `phil--barcode-bundle--scanner:scanned` et `phil--barcode-bundle--scanner:failed` |
| Vérifier un code dans un formulaire | Employez les contraintes `Gtin`, `Upc`, `Code128` et `Gs1`, et la contrainte `Isbn` de Symfony |

Les services sont sans état : ils ne contiennent que la configuration, la même pour chaque requête d'un *worker* à
longue durée de vie.
