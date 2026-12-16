<!-- phil-dev source-sha256=71ec2116d611e672d1225600aa11dc5a05ee21b241392ff14e0ca847bdcf86e5 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ajouter un signal | Implémentez `Contract\SignalInterface` : un nom stable de lettres minuscules, chiffres, points et traits d'union, et `inspect()`, qui rend un `Finding` ou null. Un constat ne contient jamais de fait de la soumission, et son poids va de 1 à 100. |
| Partager les compteurs entre serveurs | Implémentez `Contract\CounterStoreInterface` sur Redis, un pool de cache ou une table, avec un incrément atomique et une expiration par clé. Il ne reçoit que des condensés à clé. |
| Essayer un signal sans retenir personne | Nommez-le dans `Policy::of(observing: [...])`, ou observez tout avec `observe: true`. |
| Employer une nouvelle liste | Téléchargez-la sous sa licence, gardez son texte et lisez-la avec `IpRangeList::fromText()` ou `DomainList::fromText()`. |
| Traduire les raisons | Traduisez chaque code `Finding::$reason` avec ses `parameters` ; le `message` anglais sert aux journaux. |
| Décider par des règles gardées | Lisez l'évaluation — son score, sa décision et les noms des signaux — comme faits de `phil/rules`, dans l'application. |
