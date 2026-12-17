# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ShareLinksBundle\PhilShareLinksBundle` | The bundle: its configuration `phil_share_links`, its services and the rate limiters of the password and subscription forms. |
| `Phil\ShareLinksBundle\Application\Port\SharedPages` | The application's read-only page of a shared resource. |
| `Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached` | Dispatched once when a link reaches its alert threshold. |
| `Phil\ShareLinksBundle\Application\Port\SubscriptionStore` | Where the subscriptions of the readers are kept. |
| `Phil\ShareLinksBundle\Application\Subscription\Subscription` | A reader's subscription to the changes of what a link shares. |
| `Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus` | Pending, confirmed or stopped. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinkTables` | The four tables, added to a schema. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalSubscriptionStore` | The subscriptions in Doctrine DBAL. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalShareLinkStore` | The links in Doctrine DBAL. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalVisitStore` | The openings in Doctrine DBAL, by link, day and fingerprint. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalDailySalts` | The salt of the day in Doctrine DBAL, the past ones deleted. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinksSchemaListener` | Adds the tables to the schema the ORM generates for their connection. |
| `Phil\ShareLinksBundle\Infrastructure\EventDispatcher\DispatchingThresholdListener` | Dispatches the alert of a link as an event. |
| `Phil\ShareLinksBundle\Infrastructure\Http\ShareController` | Opens a link, asks for its password, or says why it does not open. |
| `Phil\ShareLinksBundle\Infrastructure\Http\ManageController` | The page that lists, creates and revokes the links of a resource. |
| `Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress` | The path segment of a link: its readable prefix and its token. |
| `Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie` | Keeps the password of a link sealed in a cookie. |
| `Phil\ShareLinksBundle\Infrastructure\Http\SharedPageHeaders` | Sends the headers of a shared page on the bundle's routes. |
| `Phil\ShareLinksBundle\Infrastructure\Http\Pages` | Renders the bundle's templates with their layout. |
| `Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController` | The pages of a subscription: subscribing, confirming, stopping. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions` | Subscribes, confirms and stops; tells the readers of a change with `changed()`. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer` | The emails of a subscription: its confirmation and each change. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal` | Seals the token of a subscription with the address of its link. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\InMemorySubscriptionStore` | The subscriptions in memory, for tests. |
