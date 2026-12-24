# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store the plans another way | Alias `PaymentPlanRepository` to your own service, which refuses a copy older than the plan it keeps; `InMemoryPaymentPlans` serves the tests |
| Send the schedule, a receipt or the notice of a decline | Listen to `PaymentPlanOpened`, `InstalmentPaid` or `InstalmentDeclined`, and read the plan from `PaymentPlanRepository` |
| Refund a plan defaulted or cancelled | Listen to `PaymentPlanDefaulted` or `PaymentPlanCancelled`, and refund through `Payments` of commerce |
| Charge the instalments due | Run `PaymentPlans::due()` and `lapse()` on a schedule, as [Usage](usage.md) shows |
| Ship once paid | Ask `DeferredSales::mayFulfil()` of commerce, which stays false until the last instalment |
