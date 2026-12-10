<!-- phil-dev source-sha256=0fe99256653062ef380180aaa9d3faa04ea808629ec2edd032df6ce3bb8f4423 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les jetons ailleurs, actualisés par un autre service | Implémentez `Contract\AccessTokenProviderInterface` |
| Prouver autrement le droit de l'application à lire | Implémentez `Contract\TokenGrantInterface` et passez-le à `GoogleTokens` |
| Lire par un mandataire, une reprise ou un enregistreur des tests | Passez-le comme transport du `SafeHttpClient` : phil/safe-http le garde encore |
| Changer ce qu'une requête peut coûter | Passez d'autres `Limits` au `SafeHttpClient` |
| Lire l'heure à l'horloge de l'application | Passez une `Psr\Clock\ClockInterface` à `GoogleTokens` |
| Ranger les lignes et planifier les copies | Le propre de l'application : le client ne garde rien |

Ce qui reste fermé : le client, les valeurs et les exceptions sont finaux, et les adresses de l'API de Google sont
fixes.
