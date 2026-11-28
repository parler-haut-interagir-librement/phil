<!-- phil-dev source-sha256=7fe8415a3995d7c44594197bba0da937dd722b71127f703b5164b7abb9926b55 -->
# Stockage

## Le codec JSON

`JsonCodec` transforme les tirages et les règles en petit JSON versionné, pour une colonne, un cache ou une
exportation :

```json
{"v":1,"pairs":[["ana","ben"],["ben","chloe"],["chloe","ana"]]}
{"v":1,"forbidden":[["ana","felix"]],"apart":[["chloe","david","emma"]]}
```

Les paires viennent par ordre d'octets des donneurs ; les groupes gardent leurs membres par ordre d'octets et dans
l'ordre où on les a ajoutés. Le décodage vérifie chaque champ et refuse, avec `Exception\InvalidEncoding`, ce qu'il ne
connaît pas : ce qui n'est pas du JSON, une imbrication plus profonde que celle d'un tirage, une autre version, un champ
manquant ou inconnu, une paire qui n'est pas deux identifiants, un tirage qui n'est pas un cadeau par participant, plus
de règles que permis. Il lit au plus `maxBytes` octets — 1 Mio par défaut, ce qui contient un tirage complet de 1 000
participants avec des identifiants de 255 octets ; la limite va de 256 octets à 16 Mio.

## Colonnes

Un stockage relationnel peut garder une ligne par cadeau — échange, donneur, receveur — et reconstruire le tirage avec
`Draw::fromPairs()`, qui le vérifie de nouveau. Un index unique sur (échange, donneur) et un autre sur (échange,
receveur) gardent la table cohérente.

## Garder un tirage privé

Un tirage stocké dit qui offre à qui. La bibliothèque ne le journalise jamais et ne le montre jamais en entier ; le
garder privé est la part de l'application :

- montrez à chaque donneur seulement `receiverOf()` son propre identifiant ;
- gardez le tirage là où seules les personnes autorisées à le voir le lisent, chiffré au repos quand le stockage est
  partagé ;
- ne montrez pas le tirage entier à l'organisateur par défaut : un organisateur qui participe apprendrait qui lui
  offre ;
- gardez le germe d'un [tirage vérifiable](verifiable-draws.md) aussi secret que le tirage jusqu'à sa révélation.
