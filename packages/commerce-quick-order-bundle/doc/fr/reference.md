<!-- phil-dev source-sha256=6a6ef10c685e9fa3fc4cd80fb88361b1a71a38a7809cda8a81b6811063db8441 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilCommerceQuickOrderBundle` | Le bundle : sa configuration `phil_commerce_quick_order` et ses services. |
| `Application\QuickOrder` | Fait l'aperçu et l'application d'un collage, d'une lecture, d'une commande passée ou d'une liste d'achat sur un panier. |
| `Application\ShoppingLists` | Fait, change, copie et retire les listes d'achat d'un propriétaire. |
| `Application\Port\CodeLookup` | Ce qui répond à un code ; implémenté par `CatalogCodeLookup`. |
| `Application\Port\BuyerAdmission` | Si l'acheteur d'un panier peut savoir qu'un article existe ; implémenté par `CatalogAdmission`. |
| `Application\Port\GtinIndex` | Les SKU imprimés avec un GTIN ; implémenté par `InMemoryGtinIndex`, par le `DbalGtinIndex` du catalogue, ou par l'application. |
| `Application\Port\QuickOrderThrottle` | Tient les collages et les lectures au débit de l'acheteur ; implémenté par `RateLimitThrottle`. |
| `Domain\PasteMode` | `SetTo` ou `Add` : ce qu'une quantité fait à la ligne du panier. |
| `Domain\LineStatus` | Le sort d'une ligne une fois vérifiée : résolue, ambiguë, inconnue, indisponible, quantité refusée, illisible, options requises. |
| `Domain\ThrottledAction` | Ce que le limiteur compte : un collage ou une lecture. |
| `Domain\LineOutcome` | Ce qu'appliquer une ligne a fait : ajoutée, changée, inchangée, refusée. |
| `Domain\QuickOrderPreview` | Les lignes d'un aperçu, avec `resolved()` et `problems()`. |
| `Domain\QuickOrderLine` | Une ligne d'un aperçu : numéro, code, quantité, statut, candidats, description, unités contenues et à contenir, minimum, maximum, pas. |
| `Domain\AppliedLine` | Une ligne appliquée : numéro, code, résultat, statut, article, unités contenues maintenant, unités demandées, minimum, maximum, pas, messages de la règle. |
| `Domain\Paste\PastedText` | Lit un collage en lignes, dans ses limites. |
| `Domain\Paste\PastedLine` | Une ligne d'un collage telle que lue : numéro, code, quantité, ou pourquoi non. |
| `Domain\Quantity` | Les unités qu'une ligne contient : de 1 à 9 999. |
| `Domain\ShoppingList` | Une liste nommée d'un propriétaire : jusqu'à 500 lignes, versionnée. |
| `Domain\ShoppingListLine` | Une ligne d'une liste : un article et ses unités. |
| `Domain\CreatedList` | Une liste faite d'un panier, d'une commande ou d'un aperçu, avec ce qu'elle a laissé de côté. |
| `Domain\CopiedLine` | Une ligne copiée entre listes, avec son `CopyOutcome`. |
| `Domain\CopyOutcome` | Ajoutée, déjà présente, introuvable, liste pleine. |
| `Domain\Contract\ShoppingListRepository` | Garde les listes d'achat. |
| `Domain\Exception\QuickOrderRefused` | Un collage, une liste ou une commande refusés en entier. |
| `Domain\Exception\QuickOrderExceptionInterface` | Chaque exception du paquet. |
| `Infrastructure\Catalog\CatalogCodeLookup` | Cherche un code dans le catalogue : SKU, puis GTIN ou ISBN. |
| `Infrastructure\Catalog\CatalogAdmission` | Admet les acheteurs que les ventes réservées du catalogue admettent. |
| `Infrastructure\Memory\InMemoryGtinIndex` | Les GTIN gardés en mémoire. |
| `Infrastructure\RateLimit\RateLimitThrottle` | Les collages et les lectures comptés par les limiteurs de `phil/rate-limit-bundle`. |
| `Infrastructure\DependencyInjection\QuickOrderRateLimitPass` | Arrête la construction quand `rate_limits` nomme un limiteur non déclaré. |
| `Infrastructure\Memory\InMemoryShoppingLists` | Les listes d'achat gardées en mémoire, pour les tests. |
| `Infrastructure\Doctrine\DbalShoppingLists` | Les listes d'achat par Doctrine DBAL. |
| `Infrastructure\Doctrine\QuickOrderTables` | La table `phil_quick_order_lists`, pour les migrations. |
| `Infrastructure\Doctrine\QuickOrderSchemaListener` | Ajoute la table au schéma que génère l'ORM. |

`Domain\WantedLine` est interne : ce que `QuickOrder` lit d'un collage, d'une liste ou d'une commande.
