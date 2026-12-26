<!-- phil-dev source-sha256=f4d92e959ac56d44bdf7d0dd96176317aaf6cfdd44526b97fa930320c475f482 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Vérifier des paires à soi | Passer `new ContrastRule([new Pair($foreground, $background, $minimum), ...])` de phil/ux-css en second argument de `ThemeBuilder`. |
| Vérifier sur les surcharges d'un site | Donner la feuille de jetons du site après celles de phil-ux, à `fromFiles()` ou au constructeur. |
| Peindre un rôle à soi | Déclarer sa grille dans une feuille — `--phil-color-<role>-fill-quiet` et le reste —, donner cette feuille au constructeur de thème, et nommer le rôle dans `brand()`. |
| Montrer les recettes du site dans l'aperçu | Mettre son propre `_preview.html.twig` dans un dossier donné à l'espace de noms Twig `PhilThemeBuilder` avant celui du paquet : voir [Page des thèmes](page.md). |
| Garder un thème | Garder `$theme->declarations`, et les rendre à `ThemeBuilder::theme()` : voir [Fichiers](files.md). |
| Traduire les violations | Lire chaque `Violation` de phil/ux-css — ses propriétés, son mode, son rapport et son minimum — ; sa chaîne est en anglais, pour les journaux. |
