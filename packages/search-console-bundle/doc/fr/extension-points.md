<!-- phil-dev source-sha256=6847161b641f4e62934b8fc4207f029a83d87b06f302c31a1b736657d71a3bc8 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les chiffres ailleurs | Implémentez `Domain\Contract\FigureStoreInterface` et faites-en l'alias de votre service |
| Donner les jetons d'accès d'un consentement que l'application garde | Implémentez `Phil\SearchConsole\Contract\AccessTokenProviderInterface` et nommez le service dans `token_provider` |
| Envoyer les requêtes par un autre client HTTP | Nommez un service du client HTTP de Symfony dans `http_client` ; `phil/safe-http` vérifie encore chaque requête |
| Dire quel jour était hier dans les tests | Nommez un service d'horloge PSR-20 dans `clock` |
| Copier une propriété à un autre moment | Envoyez `Application\Message\CopySearchConsole` sur un bus, ou appelez `DailyCopy::copy()` |
| Lire les chiffres dans l'application | Appelez `FigureStoreInterface::days()` et `rows()` |
| Lire ce que la copie ne lit pas | Obtenez le client de la bibliothèque d'une propriété par `Properties::client()` : plans de site, inspection d'une adresse |

Un magasin remplace un jour en entier — ses totaux et ses lignes ensemble —, donne le dernier jour dont les totaux sont
définitifs, les totaux d'une plage dans l'ordre des jours, et les lignes d'un jour les plus cliquées d'abord, puis les
plus vues.
