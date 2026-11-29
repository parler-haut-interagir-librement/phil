<!-- phil-dev source-sha256=30a37f0ac0f5688d0ae5be347c7473994df47a10254a0b2663d173f2b70fd28b -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Conserver les annonces dans vos propres lignes | Construisez des valeurs `Announcement` à partir de vos lignes, dans votre ordre, et passez-les à `Board` |
| Garder l'ordre des éditeurs | Utilisez `add()` et `move()` avec `before` ou `after`, puis conservez l'ordre de `all()` |
| Afficher la barre | Appelez `select()` avec un `Visitor` construit à partir de la requête, et produisez le rendu comme le montre [Rendu](rendering.md) |
| Lister tous les avis | Appelez `shown()` |
| Garder les fermetures dans un témoin, le stockage du navigateur ou les paramètres du membre | Conservez `Dismissals::toString()` et relisez-le avec `fromString()` |
| Faire expirer une page ou un tableau en cache | Utilisez `nextChange()` |
| Formuler l'étiquette et le bouton de la barre | Traduisez-les dans l'application |
| Cibler selon autre chose, comme un forfait ou un pays | Filtrez les annonces avant de construire le tableau, ou construisez un tableau par segment |

## Ce qui est stable

- Les valeurs de `Level` et de `Visitors`, propres aux colonnes de base de données et aux clés de traduction.
- L'empreinte : SHA-256 du niveau, du message, de la cible et du libellé du lien, réunis par des octets NUL, coupée à
  seize chiffres hexadécimaux. La changer réafficherait toutes les annonces fermées et exige une version mineure.
- Le texte conservé de `Dismissals` : des clés `<id>.<fingerprint>` réunies par `~`.
- Le choix de `select()` : le niveau le plus pressant d'abord, puis l'ordre du tableau.

## Exceptions

Chaque exception implémente `Exception\AnnouncementBarExceptionInterface` :

- `Exception\InvalidAnnouncement` : un identifiant, un message, un lien, une période, un public ou un visiteur hors de
  ses bornes ; quand `phil/url` a refusé l'adresse d'un lien, son exception est la précédente ;
- `Exception\InvalidPlacement` : un identifiant que le tableau contient déjà ou ne connaît pas, une annonce placée à la
  fois avant et après une autre ou par rapport à elle-même, un tableau au-delà de sa limite.
