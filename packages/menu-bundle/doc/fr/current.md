<!-- phil-dev source-sha256=ea24046ea58eddefa916d07d6d50e108e726d401068d0c10c04e85b0a1b2dd27 -->
# L'élément courant

Après les décorateurs, `Menus` marque l'élément où se trouve le visiteur (`current`) et les éléments qui y mènent
(`currentAncestor`).

Un élément correspond à la page du visiteur quand :

- il a une route, la route du visiteur est la même, et chacun de ses paramètres figure parmi ceux du visiteur avec la
  même valeur sous forme de texte (le visiteur peut avoir plus de paramètres) ; ou
- il a une adresse sur le site, qui commence par une seule `/`, dont le chemin est celui du visiteur tel qu'un
  navigateur le demande (les segments `.` et `..` résolus, échappés ou non, une lettre hors ASCII encodée en
  pourcentage, comme phil/url lit les deux) ; la chaîne de requête n'est pas comparée.

Une adresse sur un autre site n'est jamais courante.

## Le lien le plus précis

Parmi plusieurs éléments de la route du visiteur, seuls ceux qui ont le plus de paramètres sont courants : dans la liste
des jeux du type *dés*, le lien vers la route `games` avec `type: dice` est courant, et le lien vers `games` seul ne
l'est pas. Un paramètre qui commence par `_`, comme `_locale`, doit correspondre, mais ne rend pas un lien plus précis.
Quand le lien large est le parent du lien précis, il devient son ancêtre, et le fil d'Ariane mène au lien précis. Deux
liens aussi précis l'un que l'autre sont tous deux courants : le même lien peut être à deux endroits d'un menu.

Un élément trouvé par son adresse est courant quelles que soient les routes des autres : un menu qui donne une page par
son adresse, et une autre par une route large, peut marquer les deux.

## Dans un fragment

Twig lit la route, ses paramètres, le chemin et la langue dans la requête principale, celle de la page : un menu montré
par un fragment rendu en ligne (`render(controller(…))`) marque la page où est le visiteur, et un menu montré par une
page d'erreur aussi, quand la route était trouvée. Un fragment demandé à part, par un ESI par exemple, est une requête à
lui et ne connaît pas la page.
