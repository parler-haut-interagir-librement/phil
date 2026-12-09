# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\CouponsBundle\PhilCouponsBundle` | The bundle: its configuration `phil_coupons` and its services. |
| `Domain\Offer` | The discount: `percentage()`, `amount()`, `unlock()`; `covers()`, `discountOn()`, `toArray()`, `fromArray()`. |
| `Domain\OfferKind` | `Percentage`, `Amount`, `Unlock`. |
| `Domain\Code` | A code: `of()`, `tryFrom()` read what a person typed; `grouped()`, `equals()`. |
| `Domain\CodeFormat` | How generated codes look: prefix, length, alphabet; `capacity()`, `batchLimit()`, `generate()`. |
| `Domain\Coupon` | A code that gives an offer under its terms, with its uses and the discount it gave; `refusal()`, `budgetLeft()`, `archived()`. |
| `Domain\Terms` | The limits of a code: uses, customer, first purchase, dates, budget, label; `toArray()`, `fromArray()`. |
| `Domain\Purchase` | What a code is checked against: currency, items, customer, first purchase; `covered()`. |
| `Domain\Item` | One thing paid for, by the application's reference, and its amount. |
| `Domain\Reference` | Checks the reference of an item, a scope or an unlocked item. |
| `Domain\Redemption` | One use of a code by a placed order, with its discount. |
| `Domain\Refusal` | Why a code is refused; `translationKey()`. |
| `Domain\Values` | Reads and writes the values kept in JSON; internal. |
| `Domain\Contract\CouponStore` | Where the offers, coupons and uses are kept. |
| `Domain\Exception\CouponsException` | Every exception of the bundle. |
| `Domain\Exception\InvalidCoupon` | A value the coupons refuse, or a stored row that cannot be read back. |
| `Domain\Exception\CouponRefused` | A code that cannot be redeemed, with its `Refusal`. |
| `Application\Coupons` | `define()`, `create()`, `check()`, `redeem()`, `release()`, `archive()`, `find()`. |
| `Application\Accepted` | What an accepted code gives: the coupon, the offer, the discount, the unlocked items. |
| `Application\Batches` | Generates a batch of codes. |
| `Application\NextOrderCoupons` | Issues the coupon for the next order. |
| `Infrastructure\Doctrine\DbalCouponStore` | The store in three tables, through Doctrine DBAL. |
| `Infrastructure\Doctrine\CouponTables` | The tables `phil_coupons_offers`, `phil_coupons_codes`, `phil_coupons_redemptions`. |
| `Infrastructure\Doctrine\CouponSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryCouponStore` | The store in memory, for tests. |
| `Infrastructure\Http\CouponLinkListener` | Keeps the code of a link in the session. |
| `Infrastructure\Http\PendingCoupon` | The code a link brought: `get()`, `keep()`, `forget()`. |
| `Infrastructure\Console\GenerateCommand` | `phil:coupons:generate`. |

| Service | Role |
|---|---|
| `phil_coupons.next_order_format` | The `CodeFormat` of the next-order coupons, from `next_order.prefix` and `next_order.length`. |

| Translation domain | Keys |
|---|---|
| `phil_coupons` | `coupon.refused.<refusal>`, one for each `Refusal`, in English and French. |
