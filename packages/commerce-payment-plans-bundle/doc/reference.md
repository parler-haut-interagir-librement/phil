# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle` | The bundle: its configuration `phil_commerce_payment_plans` and its services. |
| `Application\PaymentPlans` | The service: terms offered, preview, opening, payments, declines, plans due, lapse, cancellation. Public. |
| `Application\ConfiguredTerms` | The terms of the configuration, by name. |
| `Domain\PlanTerms` | Terms: count, interval, minimum, deadline, correction period; the schedule of a total. |
| `Domain\Instalment` | One instalment: position, amount, due date. |
| `Domain\PaymentPlan` | The plan of an order: its schedule, what was paid, its status. |
| `Domain\PlanStatus` | `active`, `completed`, `defaulted` or `cancelled`. |
| `Domain\Contract\PaymentPlanRepository` | Where the plans are kept; the plans due and past their correction period. |
| `Domain\Event\PaymentPlanEvent` | The order number and moment every event carries. |
| `Domain\Event\PaymentPlanOpened`, `InstalmentPaid`, `InstalmentDeclined`, `PaymentPlanCompleted`, `PaymentPlanDefaulted`, `PaymentPlanCancelled` | What happened to a plan, dispatched by `PaymentPlans`. |
| `Domain\Exception\PaymentPlanRefused` | Every refusal, with its reason. |
| `Domain\Exception\PaymentPlanChanged` | The plan changed since this copy was read: nothing is written, read it again. |
| `Infrastructure\Doctrine\DbalPaymentPlans` | The store of `store: doctrine`. |
| `Infrastructure\Doctrine\PaymentPlanTables` | The two tables, for a schema or a migration. |
| `Infrastructure\Doctrine\SchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\InMemory\InMemoryPaymentPlans` | The store of `store: memory` and of the tests. |

The namespaces of the table above are under `Phil\CommercePaymentPlansBundle`.
