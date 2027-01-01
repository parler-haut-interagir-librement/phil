<!-- phil-dev source-sha256=a172be30bd17571bf0c7521925b4da25495aae7e3403de1a36092642c7b95306 -->
<!-- phil-dev source-sha256=0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les versions | Implémenter `Contract\VersionStore` sur la base de données ou les fichiers de l'application, une version par jeu et par jour ; `replace()` écrit la copie retirée, dont le CSV est `null` ; `add()` écrit dans une seule transaction une version et les copies retirées qu'il reçoit ; gardez `Version::$withdrew` avec la version |
| Lire le registre des anonymisations | Implémenter `Contract\AnonymizationStatuses`, par exemple sur l'`AnonymizationRegister` de phil/privacy-bundle, comme le montre [Utilisation](usage.md) |
| Servir les fichiers et les pages | Implémenter `Contract\DatasetUrls` avec les routes de l'application ; chaque adresse est absolue |
