<!-- phil-dev source-sha256=3e5499738e88f598a752a04560fc54d585456844f851b6891f056a5b622765fc -->
# Défauts à ne pas reprendre

Ce que les kits de composants ratent souvent, ce que cela coûte à qui lit, et ce que fait le kit. Un composant d'une
application, ou une recette modifiée après son installation, suit les mêmes règles. Les numéros sont ceux des critères
des [WCAG 2.2](https://www.w3.org/TR/WCAG22/).

## Comportement

| Défaut | Pourquoi | La règle du kit |
|---|---|---|
| Un menu ou un panneau qui ne s'ouvre qu'au survol | Un clavier et un doigt ne survolent pas ; le panneau couvre ce qu'on lit (1.4.13, 2.1.1) | Un clic ou une touche l'ouvre ; le survol ne fait que s'y ajouter |
| Quelque chose qui s'ouvre parce qu'il a reçu le focus | Parcourir la page ne doit rien changer (3.2.1) | Le focus n'ouvre rien d'autre qu'une info-bulle |
| Une page qui change, ou un formulaire envoyé, au choix d'une option | Lire les choix avec les flèches les choisit (3.2.2) | Rien ne change sans une action explicite |
| Un diaporama ou un texte qui bouge tout seul | Il prend l'attention et ne laisse pas le temps de lire (2.2.2) | Jamais par défaut ; toujours un bouton Pause |
| Un message qui part après trois secondes | Bien des gens ne l'ont pas encore atteint (2.2.1) | Cinq secondes au moins, retenu sous le pointeur et le focus |
| Une action que seul un glissement permet | Toutes les mains ne tiennent pas un glissement (2.5.7) | Un bouton ou une touche fait la même chose |
| Un raccourci d'une seule lettre | La commande vocale écrit des lettres (2.1.4) | Désactivé par défaut, ou avec une touche de modification |
| Un masque de saisie | Il gêne le collage, la correction et le lecteur d'écran | Un champ simple, une indication, et une vérification à l'envoi |
| `window.confirm()`, ou une suppression sans question | Les mots ne disent pas ce qui se perd, ni ne nomment les boutons | `AlertDialog`, avec un bouton qui nomme l'action |
| L'élément qui a le focus masqué ou retiré | Le focus retombe en haut de la page (2.4.3) | Le focus va au message ou au voisin |
| Le défilement virtuel | La recherche du navigateur et les comptes des lecteurs d'écran ratent ce qui n'est pas dans la page | Des pages, ou un bouton pour la suite |

## Mots et structure

| Défaut | Pourquoi | La règle du kit |
|---|---|---|
| `role="alert"` sur chaque message | Il interrompt la lecture pour une réussite, et ne dit rien de celui rendu avec la page (4.1.3) | Le rôle suit l'usage : `status`, `alert` ou aucun |
| Une région live déjà pleine au chargement | Rien ne change, donc rien n'est lu | La région est là, vide, puis on l'écrit |
| La couleur seule, ou une classe seule, pour dire un état | Tout le monde ne la voit pas, et un lecteur d'écran n'a pas de mot pour elle (1.4.1) | Un mot, visible ou caché, dit l'état ; un champ en erreur porte `aria-invalid` |
| Des mots anglais laissés dans un gabarit ou un contrôleur | La page parle deux langues, dont une lue avec la mauvaise voix (3.1.2) | Chaque mot vient des catalogues `phil_ux_kit` ; un contrôleur reçoit les siens en valeurs |
| Un `aria-label` différent du texte visible | La commande vocale appelle ce qu'elle voit (2.5.3) | Le texte visible est le nom |
| Un `title` qui répète ou remplace le texte | Ni un doigt ni une touche ne l'affichent | Un texte visible, ou un texte caché pour une icône |
| Un `div` qu'on clique, un lien qui agit, un bouton qui mène ailleurs | Il n'a ni les touches ni le rôle (2.1.1, 4.1.2) | Un `button` agit, un `a` mène |
| Un ordre à l'écran qui n'est pas celui de la source | Le focus saute et la lecture s'embrouille (1.3.2, 2.4.3) | L'ordre de la source est celui de la page |
| La taille d'un titre qui choisit son niveau | Le plan de la page a des trous (1.3.1) | Le niveau est une prop, la taille une classe |
| Un libellé qui remplace l'indication, dans le champ | Il est petit quand on en a besoin, et cache l'indication | Le libellé reste au-dessus du champ |
| Un nombre seul | « 12 / 20 » ne dit ni ce qui est compté ni si c'est bien | Son libellé à côté, visible ou caché |

## Style

| Défaut | Pourquoi | La règle du kit |
|---|---|---|
| L'anneau de focus retiré | Un clavier est aussitôt perdu (2.4.7) | L'anneau reste, et s'affiche sans transition |
| Une hauteur en pixels, ce qui dépasse étant caché | Un texte agrandi est coupé (1.4.4, 1.4.12) | Une hauteur minimale |
| Une zone qui défile sans prendre le focus | Le clavier ne peut pas la faire défiler (2.1.1) | `tabindex="0"`, un rôle et un nom, comme `ScrollArea` |
| Un mouvement qui ignore les réglages de qui lit | Il rend des gens malades (2.3.3) | Tout ce qui décore s'arrête sous mouvement réduit |
| `<style>` ou `style="…"` dans une page | Une politique de sécurité du contenu stricte les refuse | Une classe, ou une propriété qu'écrit un contrôleur |
| Des icônes en police, ou en émoji dans un libellé | Elles sont lues à voix haute, ou remplacées par un carré vide | Un SVG, `aria-hidden`, à côté du texte |

## HTML non fiable

- Un noyau ne fabrique pas de HTML : il prend et rend des valeurs simples.
- Un contrôleur écrit un texte reçu, du serveur, d'un événement ou d'un champ, par `textContent`, jamais comme du HTML.
- Un message d'un catalogue ou d'une prop est du texte : un gabarit l'échappe, et `|raw` n'écrit que ce que Twig a rendu.
- Du HTML écrit par un usager passe par un assainisseur, sur le serveur, avant d'atteindre un composant.

Un test du kit lit les scripts des recettes et y refuse `innerHTML` et ses semblables. Seul `Playground` analyse du
HTML : une page de la même origine, dont le gabarit a échappé chaque choix.
