<!-- phil-dev source-sha256=1a41c63b5e4e3ccdf033d403ee35f1b4a2e325f47cecac19373979bbcf9f992c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\CouponsBundle\PhilCouponsBundle` | Le bundle : sa configuration `phil_coupons` et ses services. |
| `Domain\Offer` | Le rabais : `percentage()`, `amount()`, `unlock()` ; `covers()`, `discountOn()`, `toArray()`, `fromArray()`. |
| `Domain\OfferKind` | `Percentage`, `Amount`, `Unlock`. |
| `Domain\Code` | Un code : `of()` et `tryFrom()` lisent ce qu'une personne a tapé ; `grouped()`, `equals()`. |
| `Domain\CodeFormat` | L'allure des codes générés : préfixe, longueur, alphabet ; `capacity()`, `batchLimit()`, `generate()`. |
| `Domain\Coupon` | Un code qui donne une offre selon ses conditions, avec ses usages et le rabais qu'il a donné ; `refusal()`, `budgetLeft()`, `archived()`. |
| `Domain\Terms` | Les limites d'un code : usages, client, premier achat, dates, budget, étiquette ; `toArray()`, `fromArray()`. |
| `Domain\Purchase` | Ce contre quoi un code est vérifié : devise, articles, client, premier achat ; `covered()`. |
| `Domain\Item` | Une chose payée, par la référence de l'application, et son montant. |
| `Domain\Reference` | Vérifie la référence d'un article, d'une portée ou d'un article débloqué. |
| `Domain\Redemption` | Un usage d'un code par une commande passée, avec son rabais. |
| `Domain\Refusal` | Pourquoi un code est refusé ; `translationKey()`. |
| `Domain\Values` | Lit et écrit les valeurs gardées en JSON ; interne. |
| `Domain\Contract\CouponStore` | Où sont gardés les offres, les coupons et leurs usages. |
| `Domain\Exception\CouponsException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InvalidCoupon` | Une valeur que les coupons refusent, ou une ligne gardée qu'on ne peut pas relire. |
| `Domain\Exception\CouponRefused` | Un code qu'on ne peut pas utiliser, avec son `Refusal`. |
| `Application\Coupons` | `define()`, `create()`, `check()`, `redeem()`, `release()`, `archive()`, `find()`. |
| `Application\Accepted` | Ce que donne un code accepté : le coupon, l'offre, le rabais, les articles débloqués. |
| `Application\Batches` | Génère un lot de codes. |
| `Application\NextOrderCoupons` | Émet le coupon de la prochaine commande. |
| `Infrastructure\Doctrine\DbalCouponStore` | Le magasin dans trois tables, par Doctrine DBAL. |
| `Infrastructure\Doctrine\CouponTables` | Les tables `phil_coupons_offers`, `phil_coupons_codes`, `phil_coupons_redemptions`. |
| `Infrastructure\Doctrine\CouponSchemaListener` | Ajoute les tables au schéma que l'ORM génère. |
| `Infrastructure\Memory\InMemoryCouponStore` | Le magasin en mémoire, pour les tests. |
| `Infrastructure\Http\CouponLinkListener` | Garde le code d'un lien dans la session. |
| `Infrastructure\Http\PendingCoupon` | Le code qu'un lien a apporté : `get()`, `keep()`, `forget()`. |
| `Infrastructure\Console\GenerateCommand` | `phil:coupons:generate`. |

| Service | Rôle |
|---|---|
| `phil_coupons.next_order_format` | Le `CodeFormat` des coupons de prochaine commande, d'après `next_order.prefix` et `next_order.length`. |

| Domaine de traduction | Clés |
|---|---|
| `phil_coupons` | `coupon.refused.<refusal>`, une par `Refusal`, en anglais et en français. |
