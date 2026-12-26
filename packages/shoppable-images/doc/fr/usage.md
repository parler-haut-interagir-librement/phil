<!-- phil-dev source-sha256=de711e3001afd0ebefc482e78e09888119dbae49aedc3c5232ce0001876a4e4d -->
# Utilisation

## Décrire une image

Une `ShoppableImage` garde l'adresse du fichier, son texte de remplacement, sa largeur et sa hauteur en pixels, et ses
points chauds dans l'ordre de lecture. Le texte de remplacement est exigé : l'image montre des produits, elle n'est
donc jamais décorative.

Un `Hotspot` place un SKU à une `Position`, en centièmes de pour cent de l'image depuis son coin supérieur gauche :
`new Position(1250, 4000)` et `Position::percent(12.5, 40)` sont le même point. Un point hors de l'image est refusé.
Le même SKU peut paraître à plusieurs points ; la liste des produits le nomme une fois.

Une image a de 1 à 50 points, et un SKU au plus 64 caractères, sans caractère de contrôle.

## Donner les cartes des produits

Le moteur de rendu demande à un `ProductCards` les cartes des SKU de l'image, en un seul appel. Une carte garde le nom
du produit, l'adresse de sa page — une adresse `http(s)` ou un chemin du site, jamais `javascript:` ni `data:` — et son
prix tel que l'application le met en forme. Un `AddToCart`, quand le produit peut être commandé depuis l'image, donne un
formulaire à sa carte.

Avec `phil/commerce-catalog-bundle`, l'application ne donne aucune carte pour un `ListedProduct` dont l'offre n'est pas
atteignable, et aucun prix quand son offre ne le montre pas. Un SKU sans carte est retiré : ses points et sa ligne de
la liste ne sont pas écrits. Le paquet, une bibliothèque, ne dépend d'aucun bundle : l'application écrit la carte d'un
produit, comme celle-ci, dont elle connaît déjà la page, le prix, l'adresse du panier et le jeton CSRF.

```php
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\ShoppableImages\{AddToCart, ProductCard};

function card(ListedProduct $product, string $page, string $price, string $cart, string $token): ?ProductCard
{
    if (!$product->offer->isReachable()) {
        return null;
    }

    return new ProductCard(
        $product->sku,
        $product->name,
        $page,
        $product->offer->priceShown ? $price : null,
        $product->offer->orderable && !$product->isFamily()
            ? new AddToCart($cart, ['sku' => $product->sku, 'quantity' => '1', '_token' => $token])
            : null,
    );
}
```

Une famille n'a pas de formulaire : on choisit une variante sur sa page.

## Ajouter au panier

`AddToCart` garde l'adresse où le formulaire est envoyé et ses champs cachés, au plus 20, nommés comme les lit le panier
de l'application. L'adresse est un chemin du site, jamais un autre site : les champs portent son jeton CSRF. Le
formulaire est un simple `POST`, qui marche sans JavaScript ; l'application vérifie le jeton, le produit et la quantité
comme pour tout autre formulaire de son panier. Une page qui porte un jeton CSRF de la session, ou un produit
réservé à un public, n'est pas gardée dans un cache partagé.

`InMemoryProductCards` garde des cartes données une fois, pour les tests et pour les pages dont les produits sont
connus d'avance.

## Le HTML

`ShoppableImageRenderer::render($image, $id)` écrit une `figure`. L'identifiant, une lettre suivie de lettres, de
chiffres, de `-` ou de `_`, est unique dans la page ; les cartes sont numérotées à partir de lui dans l'ordre des
points montrés, donc aucun autre identifiant de la page ne commence par lui et un tiret : `salon` et `salon-1` se
heurteraient.

- Chaque point est un `button` dont le texte est le nom du produit et dont l'attribut `popovertarget` ouvre sa carte,
  un `div` qui porte l'attribut `popover` et le rôle `dialog` : le navigateur l'ouvre et la ferme, donne la tabulation
  suivante à son premier lien, et la ferme sur Échap.
- La liste des produits, sous l'image, est lue dans l'ordre par les lecteurs d'écran et reste là où les fenêtres
  surgissantes ne sont pas prises en charge. Elle a le même formulaire d'ajout au panier que les cartes.
- Chaque texte et chaque adresse sont échappés ; l'UTF-8 invalide est remplacé par U+FFFD plutôt que retiré.

## Les mots de la page

Le paquet ajoute deux textes : le nom de la liste des produits et le bouton d'ajout au panier.
`ShoppableImageLabels::english()` est la valeur par défaut, `ShoppableImageLabels::french()` est prêt, et
`new ShoppableImageLabels(...)` reçoit les traductions de l'application. Ils sont donnés au moteur de rendu, ou à
`render()` pour une seule image.

```php
$renderer = new ShoppableImageRenderer($cards, ShoppableImageLabels::french());

echo $renderer->render($image, 'salon');
echo $renderer->render($image, 'living-room', ShoppableImageLabels::english());
```

## Le contrôleur et le CSS

La position d'un point est écrite dans `data-x` et `data-y`, jamais dans un attribut `style` : la page tient sous une
Content-Security-Policy sans `unsafe-inline`. Le contrôleur `hotspots` la pose en `--x` et `--y` sur le bouton, marque
la figure de `data-placed`, et place chaque carte à côté de son bouton quand elle s'ouvre, dans la fenêtre, pendant que
la page défile.

Sans JavaScript, les boutons restent sous l'image, leur nom visible, et ouvrent quand même leur carte, que le
navigateur centre.

`shoppable-image.css` contient le minimum qu'il faut à l'image : les boutons par-dessus l'image une fois la figure
marquée `data-placed`, aux 24 pixels que les WCAG 2.2 demandent d'une cible (2.5.8), comme les liens et les boutons des
cartes et de la liste, et le nom des points caché à l'œil seulement. Une application met en forme par-dessus les classes
`shoppable-image__hotspot`, `shoppable-image__card`, `shoppable-image__price` et `shoppable-image__products`.

## Placer les points

`HotspotEditorRenderer` écrit les champs des points d'une image, un `fieldset` que l'application met dans un formulaire
de son administration, avec son propre jeton CSRF et son bouton d'envoi. `SubmittedHotspots` lit ce que le formulaire
envoie.

```php
use Phil\ShoppableImages\Editor\{EditedImage, EditorLabels, HotspotEditorRenderer, SubmittedHotspots};

$editor = new HotspotEditorRenderer(EditorLabels::english());
$edited = new EditedImage('/images/salon.jpg', 'A living room with a lamp and a sofa', 1200, 800);

// Shown the first time, or EditedImage::of($image) for an image that already has hotspots.
echo $editor->render($edited, 'salon-hotspots', 'hotspots', ['LAMP-01' => 'Brass lamp', 'SOFA-02' => 'Velvet sofa']);

// Once the user's right and the CSRF token are checked.
$submitted = SubmittedHotspots::read($request->request->all()['hotspots'] ?? null);

if ($submitted->isValid()) {
    $hotspots = $submitted->hotspots();
} else {
    echo $editor->render($edited->with($submitted), 'salon-hotspots');
}
```

- Chaque point est une rangée : son SKU, sa distance depuis la gauche et depuis le haut en pourcentage, et une case qui
  le retire. Sans JavaScript, trois rangées vides permettent d'en ajouter ; une rangée laissée vide est ignorée.
- Le contrôleur `editor` montre un repère sur l'image pour chaque rangée. Un clic sur l'image place la rangée dont le
  SKU attend une position, ou remplit une rangée vide ; un repère se glisse au pointeur ou se déplace avec les flèches —
  un pour cent, ou un dixième avec Maj —, et des boutons ajoutent une rangée ou changent l'ordre de lecture. Les champs
  d'une rangée à retirer sont désactivés, donc aucun ne bloque l'envoi. L'indication au-dessus de l'image, qui parle des
  repères, ne paraît qu'avec lui. Les champs restent la voie qui ne demande aucun glissement (WCAG 2.2, 2.5.7).
- Le quatrième argument suggère des produits pendant la saisie d'un SKU. C'est à l'application de vérifier qu'un SKU
  existe : le paquet refuse seulement celui qu'aucun produit ne pourrait avoir.
- `isValid()` est faux avec une rangée à corriger, avec plus de 50 points, ou sans les champs de l'éditeur ; chaque
  problème est alors montré à côté de son champ. `hotspots()` est vide quand tous les points ont été retirés :
  l'application décide si l'image est alors montrée sans points, puisqu'une `ShoppableImage` en a au moins un.

L'application enregistre les points comme elle veut : deux entiers et un SKU chacun, `position->x`, `position->y` et
`sku`.
