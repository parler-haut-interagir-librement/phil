<!-- phil-dev source-sha256=1b46b531fea71c88649b7473a76918da889c968cb4cecc8145cfc1a65ee99ce5 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Choisir la forme d'un tirage | Passez un `CyclePolicy` à `Drawer::draw()` ou à `Repairer::withdraw()` |
| Tirer à partir d'une autre source d'aléa | Passez un `Random\Randomizer` sur n'importe quel moteur ; gardez `Random\Engine\Secure` en production |
| Tirer de façon vérifiable | Utilisez `DrawSeed` et `Drawer::drawWithSeed()` |
| Essayer plus de brassages avant l'appariement, ou chercher plus loin en joignant les boucles | Passez `shuffleAttempts` et `searchBudget` à `Drawer` |
| Ajouter vos propres règles — un âge, une distance, un budget | Transformez-les en appels à `forbid()` ou à `keepApart()` avant de tirer ; le tireur lit des règles, pas des personnes |
| Stocker les tirages et les règles | Utilisez `JsonCodec`, ou `Draw::pairs()` et `Draw::fromPairs()` pour une table |

## Ce qui est stable

- Les valeurs de `CyclePolicy` (`single`, `prefer-single`, `any`), adaptées à une colonne de base de données.
- La forme JSON de la version 1 de `JsonCodec` : une forme ultérieure prend une autre version.
- Le tirage qu'un germe donne, pour les mêmes participants, les mêmes règles et la même politique : le changer
  rendrait invérifiables les germes révélés ; il ne change donc qu'avec une version majeure, annoncée dans le CHANGELOG.

## Exceptions

Chaque exception implémente `Exception\SecretSantaException` :

- `Exception\InvalidInput` : un identifiant hors limites, un participant listé deux fois, moins de deux ou plus de
  1 000 participants, plus de règles que permis, des réglages hors limites, un tirage qui n'est pas un cadeau par
  participant ;
- `Exception\NoValidDraw` : aucun tirage ni aucune réparation ne respecte les règles, avec le participant à examiner
  quand il y en a un ;
- `Exception\InvalidEncoding` : un tirage ou un ensemble de règles stocké que le codec refuse.
