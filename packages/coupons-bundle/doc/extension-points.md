# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the coupons elsewhere | Implement `Domain\Contract\CouponStore` and alias it to your service; its `claim()` must count a use in one atomic step, as `DbalCouponStore` does with one conditional `UPDATE` |
| Issue the next-order coupon from your orders | Call `Application\NextOrderCoupons::issue()` from the listener of your confirmed orders |
| Word a refusal otherwise | Override the keys `coupon.refused.*` of the `phil_coupons` translation domain in the application's translations |
| Draw codes from another generator | Build `Application\Batches` with your own `Random\Randomizer`; keep a cryptographically secure engine outside tests |
