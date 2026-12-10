<!-- phil-dev source-sha256=eeecdbb93c592ebf7c1ac139a3a0af89b1475007e78602d4bc37a69708e040fa -->
# Points d'extension

## `Application\Port\CodeLookup`

Dit ce qui répond à un code tapé, collé ou lu. `Infrastructure\Catalog\CatalogCodeLookup` répond pour les produits du
catalogue ; une application qui vend autre chose — des billets, des cartes-cadeaux — donne le sien et le nomme dans
`code_lookup`. Il ne rend aucune référence quand rien ne répond, plusieurs quand l'acheteur doit choisir.

## `Application\Port\GtinIndex`

Trouve les SKU des produits imprimés avec un GTIN, pour `CatalogCodeLookup`. `phil/commerce-catalog-bundle` déclare son
`DbalGtinIndex` quand ce bundle est enregistré ; une application qui garde les codes ailleurs nomme le sien dans
`gtin_index` ; `Infrastructure\Memory\InMemoryGtinIndex` les garde en mémoire. Un GTIN se compare par ses quatorze chiffres : un EAN-13, son UPC-A et l'ISBN imprimé comme lui
trouvent les mêmes produits.

## `Application\Port\QuickOrderThrottle`

Tient l'acheteur à un débit avant que `QuickOrder` cherche un collage ou une lecture :
`hold(ThrottledAction $action, int $amount = 1)` compte une action et lève une exception au-delà du débit, avant toute
recherche. `$amount` est ce que pèse l'action : un collage, ses lignes non vides, une au moins ; une lecture, un.
`Infrastructure\RateLimit\RateLimitThrottle` consomme les limiteurs de `phil/rate-limit-bundle` que nomme
`rate_limits` ; une application qui limite à sa façon passe le sien à `QuickOrder`.

## `Domain\Contract\ShoppingListRepository`

Garde les listes d'achat. `Infrastructure\Doctrine\DbalShoppingLists` et `Infrastructure\Memory\InMemoryShoppingLists`
répondent aux mêmes tests de contrat : une liste se relit telle qu'enregistrée, chaque enregistrement fait avancer sa
version, et un enregistrement par-dessus une version plus récente est refusé avec `QuickOrderRefused`.

## Les résolveurs du noyau

`QuickOrder` et `ShoppingLists` demandent aux services étiquetés `phil_commerce.sellable_resolver` ce qu'une référence
vend, et `QuickOrder` demande à `SellableOffers` si le canal du panier le vend : ce que le noyau sait déjà, jamais une
liste propre au bundle.

## Stabilité

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.
