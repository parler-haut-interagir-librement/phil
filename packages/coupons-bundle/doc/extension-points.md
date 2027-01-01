# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the coupons elsewhere | Implement `Domain\Contract\CouponStore` and alias it to your service; its `claim()` must count a use in one atomic step, as `DbalCouponStore` does with one conditional `UPDATE` |
| Keep the codes sent elsewhere | Implement `Domain\Contract\CouponDeliveries` and alias it to your service |
| Issue the next-order coupon from your orders | Call `Application\NextOrderCoupons::issue()` from the listener of your confirmed orders; with `phil/commerce-bundle`, the bundle listens to `OrderPurchased` already |
| Send the codes your way | Implement `Application\Contract\CouponSender`, throwing `CouponNotSent` when it cannot, and name its service in `sender` |
| Word the notified code otherwise | Override the keys `phil_coupons.code.title` and `.body` of the `phil_notifications` domain |
| Word a refusal otherwise | Override the keys `coupon.refused.*` of the `phil_coupons` translation domain in the application's translations |
| Draw codes from another generator | Build `Application\Batches` with your own `Random\Randomizer`; keep a cryptographically secure engine outside tests |
