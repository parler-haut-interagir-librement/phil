# Reference

Every public type of the module.

| Type | Kind | Role |
|---|---|---|
| `PhilCommerceSubscriptionBundle` | `final class`, `AbstractBundle` | Alias `phil_commerce_subscription`; `payment_attempts`, `abandon_pending_after_days`, `unpaid_after_days`, `end_past_due_after_days`, `immediate_downgrades`, `gift_redeem_within_days`, `price_increases`, `delivery_addresses`; refuses to load without `PhilCommerceBundle` |
| `Domain\Model\Offer` | `final class`, Doctrine entity | A tier of a family: price, period, trial, tax category, features, seats |
| `Domain\Model\Subscription` | `final class`, Doctrine entity | A subscriber's subscription: state, periods, awaited order, immediate change, credit carried over, payer, price kept through an increase |
| `Domain\Model\Gift` | `final class`, Doctrine entity | A subscription offered to someone else, redeemed by a code |
| `Domain\Model\Seat` | `final class`, Doctrine entity | A member holding a seat of an organization's subscription |
| `Domain\Model\OrderAddress` | `final class`, Doctrine entity | The delivery address an order was placed with, frozen, and when its shipment left |
| `Domain\ValueObject\DeliveryAddress` | `final readonly class` | A `phil/address` address, the delivery method, a telephone number in E.164 or none |
| `Domain\ValueObject\BillingPeriod` | `final readonly class` | A count of a unit; period ends counted from an anchor |
| `Domain\ValueObject\ImmediateChange` | `final readonly class` | A change at once awaiting its order: the tier, the time left, the credit; what the new tier is charged |
| `Domain\ValueObject\DunningStage` | `final readonly class` | From so many days past due, every feature, some or none |
| `Domain\Dunning\DunningAccess` | string-backed enum | Full, reduced, none |
| `Domain\ValueObject\StableIdentifier` | `final readonly class` | The identifier of a person or an organization that never changes; refuses an email address |
| `Domain\Gift\GiftRenewal` | string-backed enum | The buyer pays the renewals, or it ends at its term |
| `Domain\Gift\GiftState` | string-backed enum | Pending, paid, redeemed, cancelled |
| `Domain\Offer\BillingUnit` | string-backed enum | Day, week, month, year |
| `Domain\Subscription\SubscriptionState` | string-backed enum | Pending, trialing, active, past due, ended |
| `Domain\Subscription\SubscriptionEnding` | string-backed enum | Why a subscription ended: cancelled, payment failed, abandoned |
| `Domain\Event\SubscriptionEvent` | `abstract readonly class`, ddd-bundle's `DomainEvent` | A fact of a subscription: its id, the subscriber, the tier, the moment |
| `Domain\Event\SubscriptionStarted` | `final readonly class` | A subscription taken out or a gift redeemed, and the state it starts in |
| `Domain\Event\SubscriptionRenewed` | `final readonly class` | A period added, the periods paid, the new end, the order that paid it |
| `Domain\Event\SubscriptionPaymentFailed` | `final readonly class` | A period's payment failed, and how many since the last payment |
| `Domain\Event\SubscriptionEnded` | `final readonly class` | A subscription over, and why |
| `Domain\Exception\SubscriptionRefused` | `final class`, `DomainError` | A subscription that cannot start, renew, change or end as asked, a seat refused, or a delivery address without the telephone number its carrier asks for |
| `Domain\Exception\GiftRefused` | `final class`, `DomainError` | A gift that cannot be bought, paid, redeemed or cancelled as asked |
| `Domain\Repository\OfferRepository` | interface | Finds and stores offers |
| `Domain\Repository\SubscriptionRepository` | interface | Finds and stores subscriptions; those of many subscribers at once, those over their period, the pending ones to order, the pending ones to abandon, the unpaid ones to give up |
| `Domain\Repository\GiftRepository` | interface | Finds gifts, by id or by the SHA-256 of their code, and stores them |
| `Domain\Repository\SeatRepository` | interface | Finds, counts, stores and removes seats; whether a member holds one of the first |
| `Application\Contract\OrganizationMembership` | interface | The organizations a member belongs to, implemented by the application |
| `Application\Contract\PhoneRequirement` | interface | Whether the carrier of a delivery method asks for a telephone number |
| `Application\Contract\DeliveryAddressRepository` | interface | Finds and stores the copies in the orders; erases a subscriber's addresses; purges those past a cutoff |
| `Application\Contract\PriceIncreaseRepository` | interface | The subscriptions renewing at an offer, and those owed the notice of a price increase |
| `Application\DeliveryAddresses` | `final readonly class` | Keeps, removes, freezes, records shipments, erases and purges delivery addresses |
| `Application\ConfiguredPhoneRequirement` | `final readonly class` | The delivery methods configured as asking for a telephone number |
| `Application\Message\PurgeDeliveryAddresses` | `final readonly class` | The message of the scheduled purge, carrying nothing |
| `Application\Handler\PurgeDeliveryAddressesHandler` | `final readonly class` | Purges at the clock's time |
| `Application\OfferSellables` | `final readonly class`, the core's `SellableResolver` | Offers on sale under the type `offer`; a subscription's next period under `subscription`; a gift's periods under `gift` |
| `Application\ProrationOrderProcessor` | `final readonly class`, the core's `OrderProcessor` | The `Proration` adjustments of the lines `subscription:<id>` |
| `Application\OrderedLine` | `final class` | What a line of the module is worth on an order, and the origins of its proration |
| `Application\Subscriptions` | `final readonly class` | Subscribes, orders, records payments, cancels, changes tier at renewal or at once, sweeps |
| `Application\Gifts` | `final readonly class` | Buys, orders, pays, cancels and redeems gifts |
| `Application\Seats` | `final readonly class` | Assigns and releases seats |
| `Application\PriceIncreases` | `final readonly class` | Announces a price increase or spares current subscribers, draws up and records the notices, takes the refusals |
| `Application\PriceNotice` | `final readonly class` | What the notice of an increase tells one subscriber: both prices, when the new one applies, until when to refuse it |
| `Application\FeatureAccess` | `final class`, tagged `kernel.reset` | The features a subscriber or a member may use, read once until `forget()` or `reset()` |
| `Infrastructure\Doctrine\BinaryKeysListener` | `final readonly class` | The identifiers of people and the order numbers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` |
| `Infrastructure\Doctrine\OfferJsonDefaultListener` | `final readonly class` | No database default for the dunning stages on MySQL, which refuses one on a JSON column |
| `Infrastructure\Doctrine\DoctrineOfferRepository` | `final readonly class` | Offers through the entity manager |
| `Infrastructure\Doctrine\DoctrineSubscriptionRepository` | `final readonly class` | Subscriptions through the entity manager |
| `Infrastructure\Doctrine\DoctrineGiftRepository` | `final readonly class` | Gifts through the entity manager |
| `Infrastructure\Doctrine\DoctrineSeatRepository` | `final readonly class` | Seats through the entity manager |
| `Infrastructure\Doctrine\DoctrineDeliveryAddressRepository` | `final readonly class` | Copies through the entity manager; erasure and purge by DQL statements |
| `Infrastructure\Doctrine\DoctrinePriceIncreaseRepository` | `final readonly class` | The subscriptions of a price increase through the entity manager |
| `Infrastructure\Console\PurgeDeliveryAddressesCommand` | `final readonly class` | `phil:commerce-subscription:purge-addresses`, under a lock |
| `Infrastructure\Scheduler\DeliveryAddressSchedule` | `final class` | The schedule `phil_commerce_subscription_addresses`, under a lock |
| `Infrastructure\Privacy\DeliveryAddressPrivacy` | `final readonly class`, privacy-bundle's exporter and eraser | The delivery addresses in a subscriber's access and erasure requests |
| `Infrastructure\BenefitDeliverables\SubscriberAddresses` | `final readonly class`, benefit-deliverables' `DeliveryAddressProvider` | The address each subscriber's subscription ships to now, for the shipping exports |

See [scope.md](scope.md) for what the module leaves to other packages.
