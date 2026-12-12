<!-- phil-dev source-sha256=625cd8f7e4f56fa3d0fb097f9de5ee0576aaa0db5177d3caca3899e765a4a5de -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les pages dans une base de données | Implémentez `LandingPageStore`, par exemple sur une table de documents écrits par `LandingPageJson` |
| Montrer les formulaires du site | Implémentez `FormEmbedder` : il reçoit l'identifiant du formulaire et rend son HTML, échappé par lui |
| Habiller les sections des noms de classes du thème | Donnez à `LandingPageRenderer` un autre `classPrefix` |
| Borner les pages autrement | Donnez à `LandingPageJson` d'autres `Limits` |
| Ajouter une section à vous | Implémentez `Section` ; `LandingPageJson` et `LandingPageRenderer` la refusent par `UnsupportedSection` : écrivez et rendez les pages qui la portent avec votre propre code |
