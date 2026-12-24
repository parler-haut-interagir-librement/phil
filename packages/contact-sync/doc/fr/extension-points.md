<!-- phil-dev source-sha256=9c97e4c176ac4823e6415abcab3a3c50a87c565aa066955cb3cec053a0c48455 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Envoyer les requêtes par un autre client, un mandataire, une reprise ou un enregistreur | Passez tout `Symfony\Contracts\HttpClient\HttpClientInterface` à `CardDavClient` |
| Lire plus ou moins de pages de changements en un tirage | Passez `maxPages` à `CardDavClient` |
| Tirer un carnet plus gros, ou dont les fiches contiennent de grandes photos | Passez `maxCards` et `maxBytes` à `CardDavClient` |
| Ranger les fiches, le jeton et les étiquettes d'entité | Le rôle de l'application : le client ne garde aucun état |
| Trancher un conflit | Le rôle de l'application : `Conflict` donne les deux versions |
| Reprendre davantage d'une vCard | Lisez `VCardReading::kept`, les lignes que la fiche ne reprend pas |
