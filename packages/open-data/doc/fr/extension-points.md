<!-- phil-dev source-sha256=3a419f6049286f6dd371274bf323d3d42682c87ff093005c8cfd4e36f661357a -->
<!-- phil-dev source-sha256=0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les versions | Implémenter `Contract\VersionStore` sur la base de données ou les fichiers de l'application, une version par jeu et par jour ; `replace()` écrit la copie retirée, dont le CSV est `null` |
| Lire le registre des anonymisations | Implémenter `Contract\AnonymizationStatuses`, par exemple sur l'`AnonymizationRegister` de phil/privacy-bundle, comme le montre [Utilisation](usage.md) |
| Servir les fichiers et les pages | Implémenter `Contract\DatasetUrls` avec les routes de l'application ; chaque adresse est absolue |
