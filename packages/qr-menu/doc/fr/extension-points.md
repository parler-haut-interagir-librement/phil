<!-- phil-dev source-sha256=35fe3ac5458f001585518dfd9e42a9870db9ee2c4e406fc31055fa310c2b3a2e -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Ranger un menu | Garder `MenuJson::encode()`, ou `toArray()` dans une colonne JSON |
| Offrir le menu en plusieurs langues | Garder un menu par langue, aux mêmes identifiants, et le choisir selon la langue du client |
| Écrire la page dans une autre langue | Passer à `MenuHtml::render()` un `Wording` bâti à partir des traductions de l'application |
| Mettre la page en forme | Styler les classes qu'écrit `MenuHtml`, comme `qr-menu-item` et `isSoldOut` ; la page ne porte aucun style |
| Disposer la page autrement | L'écrire à partir de `Menu::listed()`, en gardant allergènes, régimes et articles épuisés en toutes lettres |
| Épuiser les articles depuis l'inventaire | Appeler `Menu::withAvailability()` quand le stock tombe à zéro, et ranger le nouveau menu |
| Retirer un code imprimé | Tirer un nouveau `Spot` pour la table, et ne plus trouver l'ancien jeton |
| Dessiner le code autrement | Passer à `MenuQr` un `SvgWriter` avec ses couleurs et sa taille, ou un autre niveau de correction d'erreurs |
