<!-- phil-dev source-sha256=6870a60d6049af3a98193be257191fd98159a4c2d1b5291e83d2e378ad159723 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Announcement` | Un message de la barre : identifiant, texte, niveau, lien, période, public, et possibilité de la fermer. |
| `AnnouncementLink` | Le lien d'une annonce : un chemin du site ou une adresse `http` ou `https`, et son libellé. |
| `Level` | Info, avertissement ou urgent : l'ordre du choix et le rôle ARIA de la barre. |
| `Audience` | Qui voit une annonce : connexion, rôles, chemins et langues. |
| `Visitors` | Tout le monde, visiteurs connectés ou invités. |
| `Visitor` | Le visiteur d'une page : chemin, connexion, rôles, langue et fermetures. |
| `Board` | Les annonces dans l'ordre des éditeurs : placements, choix pour un visiteur, prochain changement. |
| `Dismissals` | Les annonces qu'un visiteur a fermées, et leur texte conservé. |
| `Exception\AnnouncementBarExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidAnnouncement` | Une valeur hors de ses bornes. |
| `Exception\InvalidPlacement` | Un changement que le tableau refuse. |

`Text`, ainsi que les méthodes statiques `Audience::path()` et `Audience::locale()`, sont marqués `@internal` : ils
vérifient les valeurs que prennent les types publics, et une application ne les appelle jamais.
