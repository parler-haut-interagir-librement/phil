# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Show a shared resource | Implement `Application\Port\SharedPages` and name the service in `pages.renderer` |
| Share a subtree | Implement `Phil\ShareLinks\Contract\Hierarchy` and name the service in `hierarchy` |
| Turn sharing off for a container | Implement `Phil\ShareLinks\Contract\SharingPolicy` and name the service in `policy` |
| Decide who manages the links of a resource | Write a voter for the attribute `PHIL_SHARE_LINKS_MANAGE` on a `SharedResource` |
| Tell the owner of an alert | Listen to `Application\Event\ShareLinkThresholdReached` |
| Limit the password tries otherwise | Define a rate limiter and name its service in `pages.password_limiter` |
| Tell the readers of a change | Call `Infrastructure\Subscription\Subscriptions::changed()` with the resource and a summary |
| Limit the subscription requests otherwise | Define a rate limiter and name its service in `subscriptions.limiter` |
| Change a page | Override its template in `templates/bundles/PhilShareLinksBundle/`, or give your `layout` |
| Keep the links elsewhere | Alias `Phil\ShareLinks\Contract\ShareLinkStore`, `VisitStore` or `DailySalts` to your own service |
| Keep the subscriptions elsewhere | Alias `Application\Port\SubscriptionStore` to your own service |
