# Reference

Every public type of the module.

| Type | Kind | Role |
|---|---|---|
| `PhilCommercePromotionsBundle` | `final class`, `AbstractBundle` | Alias `phil_commerce_promotions`; refuses to load without `PhilCommerceBundle` and `PhilCommerceCatalogBundle` |
| `Domain\Model\Promotion` | `final class`, Doctrine entity, `Translatable` | What a promotion gives and when it applies |
| `Domain\Model\PromotionTranslation` | `final class`, Doctrine entity, `Translation` | A promotion's label in one locale |
| `Domain\Promotion\PromotionAction` | string-backed enum | Percent off, amount off, buy N pay X, bundle price, fixed unit price, buy X get Y, free shipping |
| `Domain\Promotion\MarginFloorAction` | string-backed enum | What the margin floor does: warn, or refuse the discounts below it |
| `Domain\ValueObject\MarginBreach` | `final readonly class` | A line the promotions take below the margin floor: what it comes to, its floor, its cost |
| `Domain\ValueObject\BundleGroup` | `final readonly class` | A group of a bundle, or a list of a buy X, get Y: its products and its units |
| `Domain\ValueObject\GiftOffer` | `final readonly class` | Units of a product a buy X, get Y still gives a cart: owed, and available in stock |
| `Domain\Model\PromotionCode` | `final class`, Doctrine entity | A code unlocking a promotion, its uses claimed up to its limit |
| `Domain\Model\PromotionRedemption` | `final class`, Doctrine entity | One promotion counted for one placed order, with its code and its customer |
| `Domain\Model\PromotionCustomerUse` | `final class`, Doctrine entity | The uses one customer made of one promotion |
| `Domain\Contract\PromotionRepository` | interface | Finds and stores promotions, codes, redemptions and uses per customer; claims a use atomically against the limits |
| `Domain\Exception\PromotionRefused` | `final class`, `DomainError` | A batch out of bounds, an order not placed, a use taken to its limit meanwhile |
| `Application\Contract\CustomerOwnership` | interface | Whether a customer owns one of some products, as the application keeps it |
| `Application\PromotionEvaluator` | `final readonly class` | Which promotions an order gets, and their discounts with their origins; `originOf()` reads one back; `owedGifts()` the units a buy X, get Y still gives |
| `Application\PromotionGifts` | `final readonly class`, public service | The gift lines a cart is still owed, each capped by the core's `SellableStock`s |
| `Application\PromotionOrder` | `final class` | The order promotions are tried in: by code, then by their `after` lists |
| `Application\PromotionProcessor` | `final readonly class`, the core's `OrderProcessor` | The promotion adjustments, before `TaxOrderProcessor`, held to the margin floor when there is one |
| `Application\MarginFloor` | `final readonly class` | The least margin a line keeps, from the catalogue's costs: `breaches()` names the lines below it, `enforce()` cuts the discounts back to it |
| `Application\FreeShippingProcessor` | `final readonly class`, the core's `OrderProcessor` | The waiver of the delivery charge, after the logistics module's `ShippingProcessor` |
| `Application\Promotions` | `final readonly class` | Batches of codes; uses counted once per placed order, from what it got |
| `Application\PromotionTexts` | `final readonly class` | Labels in a locale, from stored translations; writes a translation |
| `Application\PromotionTextSet` | `final readonly class` | The labels read for a list of promotions |
| `Infrastructure\Doctrine\BinaryKeysListener` | `final readonly class` | The customers and the order numbers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` |
| `Infrastructure\Doctrine\DoctrinePromotionRepository` | `final readonly class` | Promotions, codes, redemptions and uses per customer through the entity manager; uses claimed by an atomic `UPDATE` inside a transaction |
