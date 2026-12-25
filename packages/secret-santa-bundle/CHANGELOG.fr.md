<!-- phil-dev source-sha256=3b4cd18755801753056b97bf363d4814bfe4f50406136843df717096e15d3ffa -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/secret-santa-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `GiftExchanges` : des échanges ouverts par un organisateur, en personne ou par la poste, tirés par phil/secret-santa
  selon des règles et une politique de boucle ; chaque donneur lit son propre receveur.
- La vue de l'organisateur : les participants, si l'échange est tiré et qui n'a pas encore donné d'adresse, jamais une
  paire ; le tirage ne rend rien.
- Les questions anonymes du donneur à son receveur, 20 au plus par défaut, avec une seule réponse ; le receveur ne lit
  jamais qui a demandé, une question inconnue est refusée comme celle d'un autre.
- L'adresse du receveur montrée à son seul donneur, par la poste seulement, à partir du moment choisi par
  l'organisateur.
- Le scellement au repos : le tirage, les adresses, les questions et les réponses scellés par XChaCha20-Poly1305 sous
  une clé dérivée du secret du bundle, chacun lié à sa place, une question et sa réponse à leur donneur
  aussi ; la table des questions nomme le seul donneur.
- Le magasin Doctrine DBAL, ses trois tables ajoutées au schéma que génère l'ORM, et un magasin en mémoire pour les
  tests.
- `withdrawAddress()`, et l'export et l'effacement de phil/privacy-bundle : l'adresse, les questions et les réponses d'une
  personne. Son identifiant reste dans l'échange et son tirage scellé jusqu'à la fermeture.
- `close()`, qui oublie un échange avec tout ce qui est gardé avec lui.
- La recette Flex, avec un secret de scellement lu dans `SECRET_SANTA_SECRET`, qu'elle ajoute à `.env`, vide : chaque
  site règle le sien.
- Le squelette du paquet, sa documentation dans `doc/`, et `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`,
  chacun avec son jumeau français à côté.
