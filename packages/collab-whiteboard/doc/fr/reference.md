<!-- phil-dev source-sha256=e2b472a60a740e25b5438c37819f731e490aa7a1a861dde898384ca30cceb4c0 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Scene` | Les cartes et les arêtes d'un canevas et les traits par-dessus ; recherche, ajout, déplacement, effacement et réempilement. |
| `Stroke` | Un trait d'encre : son genre, ses points, la largeur de son crayon et sa couleur. |
| `StrokeKind` | Main levée, ligne, flèche, rectangle ou ellipse. |
| `Point` | Un point du tableau, en unités entières. |
| `Limits` | Les bornes d'un tableau, d'un fichier et d'une opération, et leurs vérifications. |
| `WhiteboardFile` | Lit et écrit un tableau en fichier `.canvas`. |
| `Operation\Operation` | Un changement que fait un participant, le rôle qu'il demande, et sa forme envoyée. |
| `Operation\Operations` | Lit les opérations qu'envoient les participants, en JSON, dans les limites. |
| `Operation\DrawStroke` | Ajoute un trait. |
| `Operation\PlaceNode` | Ajoute une carte. |
| `Operation\UpdateNode` | Remplace une carte. |
| `Operation\Connect` | Ajoute une arête. |
| `Operation\UpdateEdge` | Remplace une arête. |
| `Operation\Move` | Déplace des cartes et des traits. |
| `Operation\Erase` | Efface des cartes, des arêtes et des traits. |
| `Operation\Restack` | Amène un élément devant ou l'envoie au fond de sa couche. |
| `Operation\Clear` | Vide le tableau, pour un animateur. |
| `Operation\ReplaceScene` | Met une scène importée à la place de celle du tableau, pour un animateur. |
| `Collaboration\Collaboration` | Applique les opérations, le pointeur laser et la vue du présentateur, et prévient les participants. |
| `Collaboration\Participant` | Quelqu'un sur un tableau : un identifiant opaque et un rôle. |
| `Collaboration\Role` | Observateur, éditeur ou animateur. |
| `Collaboration\Whiteboard` | Un tableau tel qu'enregistré : son identifiant, sa scène et sa version. |
| `Collaboration\WhiteboardStore` | Où l'application garde ses tableaux, enregistrés en concurrence optimiste. |
| `Collaboration\InMemoryWhiteboardStore` | Des tableaux gardés le temps d'un processus. |
| `Collaboration\WhiteboardUpdates` | Comment les participants apprennent ce qui se passe sur un tableau. |
| `Collaboration\Change` | Une opération appliquée, avec la version où elle a amené le tableau. |
| `Collaboration\LaserPointer` | Où pointe un participant, jamais gardé. |
| `Collaboration\Viewport` | La zone du tableau que montre une vue. |
| `Collaboration\PresenterView` | La vue où un animateur mène les autres. |
| `Collaboration\FollowMode` | Une fois, en continu, ou arrêt. |
| `Mercure\MercureWhiteboardUpdates` | Envoie les mises à jour d'un tableau par un hub Mercure, en privé, sur son sujet. |
| `Export\SvgExport` | Dessine un tableau en image SVG assainie qui le porte, et relit le tableau. |
| `Export\PngScene` | Porte un tableau dans une image PNG de lui-même, et le relit. |
| `Export\Palette` | Les couleurs des exports : les six prédéfinies, l'encre, le contour, le papier et le texte. |
| `Exception\CollabWhiteboardException` | Chaque exception que lance la bibliothèque. |
| `Exception\InvalidWhiteboard` | Une scène, une opération ou un fichier qui enfreint le format ou dépasse une limite. |
| `Exception\AccessDenied` | Un participant a demandé ce que son rôle ne permet pas. |
| `Exception\WhiteboardBusy` | Le tableau a changé sans cesse pendant l'enregistrement d'une opération. |
