<!-- phil-dev source-sha256=2578b2b60e94fc0c96fae894fc6786520a32e4eb6a4e88e468232159b7fb1c75 -->
# Points d'extension

## `Application\Port\CodeLookup`

Dit ce qui répond à un code tapé, collé ou lu. `Infrastructure\Catalog\CatalogCodeLookup` répond pour les produits du
catalogue ; une application qui vend autre chose — des billets, des cartes-cadeaux — donne le sien et le nomme dans
`code_lookup`. Il ne rend aucune référence quand rien ne répond, plusieurs quand l'acheteur doit choisir. Il reçoit
aussi le panier, pour passer par-dessus un article réservé à d'autres avant d'essayer une autre lecture du code.

## `Application\Port\BuyerAdmission`

Dit si l'acheteur d'un panier peut savoir qu'un article existe ; celui qu'il n'admet pas reçoit la réponse d'un code
inconnu. `Infrastructure\Catalog\CatalogAdmission` interroge les ventes réservées du catalogue, et admet tout le monde
sans le catalogue. Une application qui a ses propres ventes réservées fait de son service l'alias du port ; il répond
alors aussi pour les produits du catalogue. `QuickOrder` l'interroge pour tout ce que rend un `CodeLookup`, et pour les
lignes des listes et des commandes passées ; `ShoppingLists` l'interroge pour les lignes copiées d'une liste à l'autre.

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
