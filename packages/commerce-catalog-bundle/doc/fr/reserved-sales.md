<!-- phil-dev source-sha256=db8afebef945d16ab5087026c360138a2895c013cd889363b646e6e7599fa908 -->
# Ventes réservées et produits retirés

Une vente réservée à certaines personnes — une prévente pour les abonnés d'une infolettre, un prix pour un club, un
motif pour ceux qu'un lien d'invitation a joints —, et la page d'un produit retiré pour de bon, renvoyée vers ce qui le
remplace ou répondant `410 Gone`.

## Une audience

La vente d'un produit est réservée à une `Audience` : des groupes de clients, nommés comme l'application les nomme, et
des clients nommés un à un, par l'identifiant stable que garde une commande (`Order::customer()`).

```php
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;

$dice->reserveFor(Audience::of(groups: ['newsletter']));                       // hidden from the others
$mug->reserveFor(Audience::of(groups: ['club'], customers: ['c-42'], announced: true)); // shown to the others, not sold to them
$dice->reserveFor(null);                                                       // open to all again
```

| Règle | Pourquoi |
|---|---|
| Une audience nomme un groupe ou un client au moins | Une vente réservée à personne ne vend rien : elle est refusée plutôt que gardée comme un produit que personne ne peut acheter |
| 50 groupes et 500 clients au plus | Au-delà, un groupe le dit mieux |
| Un groupe tient en 1 à 64 caractères ASCII visibles, comme le groupe de clients du noyau | Le groupe de la commande est comparé tel quel |
| Un client est un identifiant stable, jamais une adresse courriel | La règle d'`Identifier` du noyau |
| Une variante est réservée par sa propre audience, par celle de sa famille et par celle de sa sous-famille | Un acheteur ne l'achète que si toutes l'admettent |

Une audience gardée qu'on ne sait plus lire garde la vente réservée à personne plutôt que de l'ouvrir.

## Ce qui est offert à un acheteur

Un `Shopper` est celui qui regarde : le client, `null` pour un invité, et ses groupes de clients.

| Acheteur | Non réservée | Réservée, l'acheteur admis | Réservée, non admis | Réservée et annoncée, non admis |
|---|---|---|---|---|
| Sa page | L'offre du canal | L'offre du canal | 404 | Montrée, sans le bouton d'achat |
| Les listes | Listé | Listé | Absent | Listé, non commandable |
| La revue du panier et sa passation | Vendu | Vendu | Un `CartIssue` de type `Unavailable` | Un `CartIssue` de type `Unavailable` |
| Les flux de produits | Publié | Absent | Absent | Absent |

```php
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;

$shopper = Shopper::of($user?->id(), $user?->groups() ?? []);
$offer = $access->offerTo($product, 'web', $shopper);

if (!$offer->isReachable()) {
    throw $this->createNotFoundException();
}

$response = $this->render('product.html.twig', ['product' => $product, 'offer' => $offer]);

if ($access->isReserved($product)) {
    $response->setPrivate(); // never kept by a shared cache, nor shown to the next visitor
}
```

Les listes d'un acheteur viennent de `ShopperListing::pageFor()`, qui prend les mêmes arguments que
`ProductListing::page()` après l'acheteur ; `page()` liste ce que voit un invité. Une telle page varie selon
l'acheteur : gardez-la aussi hors d'un cache partagé.

Le port de sélection du noyau, `SellableAvailability`, connaît le canal, pas l'acheteur. Le panier est vérifié par
`ReservedSales`, un `SellableStock` du noyau : `OrderModifier::review()`, et `place()` qui fait d'abord la revue,
gardent un problème `Unavailable` sur une ligne réservée dont l'audience n'admet ni le client de la commande ni son
groupe de clients, jusqu'à ce qu'elle soit retirée. Une page qui ne montre le bouton que si `$offer->orderable` évite
d'abord à l'acheteur de l'ajouter.

## Un lien d'invitation

Un groupe s'ouvre par un lien d'invitation de `phil/invitations` : un lien partagé dont l'octroi nomme le groupe de
l'audience. Une fois l'invitation acceptée, l'application donne le groupe à la personne — sur son compte, ou pour la
visite — et le même groupe à la commande, avec `OrderModifier::changeAudience()`, qui met aussi le panier au prix de ce
groupe : un livre de prix de ce groupe donne le prix du club.

```php
$link = $invitations->share('shop', $owner->id(), new Grant(groups: ['club']), maxUses: 200);

// On the page the link opens, once the person accepts:
$accepted = $invitations->accept($token, $acceptor);
$shopper = $shopper->joining($accepted->grant()->groups);
$modifier->changeAudience($cart, 'web', 'club', PricingContext::of(1, $clock->now()));
```

## Un produit retiré pour de bon

Un produit est retiré plutôt que supprimé. Retiré pour de bon, il nomme son `Successor`, vers où renvoie son ancienne
page :

```php
use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;

$old->withdraw(Successor::product('DICE-2'));        // 301 to the page of the product that replaces it
$box->withdraw(Successor::path('/categories/dice')); // 301 to another page of the site: a category
$retired->withdraw(Successor::gone());               // 410 Gone
$paused->withdraw();                                 // 404, as for a product withdrawn for a while
$old->restore();                                     // its page its own again, its successor forgotten
```

Un produit ne se remplace jamais lui-même. Un chemin est un chemin du site : un seul `/` d'abord, sans hôte, espaces,
caractères de contrôle ni `\`, 255 caractères au plus.

Avec `phil/redirects-bundle` enregistré, `WithdrawnProductRedirects` donne à sa table la redirection de chaque produit
retiré pour de bon, à partir du chemin de sa page :

```yaml
phil_commerce_catalog:
    redirects:
        product_path: '/products/{sku}'

phil_redirects:
    providers:
        - phil_redirects.provider.stored
        - Phil\CommerceCatalogBundle\Infrastructure\Redirects\WithdrawnProductRedirects
```

| Successeur | Réponse |
|---|---|
| Un produit encore vendu | `301` vers sa page |
| Un produit retiré à son tour | Son propre successeur, suivi dix fois au plus, pour qu'un visiteur soit renvoyé une seule fois |
| Un chemin | `301` vers lui |
| Aucun (`Successor::gone()`) | `410 Gone` |
| Un produit retiré sans successeur, inconnu, ou une boucle | Aucune redirection : la page répond 404 |

Le bundle des redirections n'essaie sa table que quand aucune page n'a répondu : la page de produit répond 404 pour un
produit retiré, comme pour un produit caché. Ses redirections enregistrées, listées d'abord, l'emportent sur celles du
catalogue. `WithdrawalListener` jette la table chaque fois que l'ORM retire, rétablit ou supprime un produit, ou change
un successeur, de sorte que la requête suivante la relise.

## Stockage

Deux colonnes de `phil_commerce_catalog_product`, nulles pour les rangées existantes : générez la migration
avec `doctrine:migrations:diff`.

| Colonne | Type | Contient |
|---|---|---|
| `audience` | JSON, nullable | `{"groups": […], "customers": […], "announced": bool}` ; `null` pour une vente ouverte à tous |
| `successor` | `VARCHAR(300)`, nullable | `product:<sku>`, `path:/<path>` ou `gone` ; `null` tant qu'il est vendu, ou retiré sans successeur |
