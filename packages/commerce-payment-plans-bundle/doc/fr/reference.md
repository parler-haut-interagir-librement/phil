<!-- phil-dev source-sha256=d27e7cfe5480793cd354b6cde108eda2de17af58c5dad542fee2b00eb2261b06 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle` | Le bundle : sa configuration `phil_commerce_payment_plans` et ses services. |
| `Application\PaymentPlans` | Le service : conditions offertes, aperçu, ouverture, paiements, refus, plans dus, caducité, annulation. Public. |
| `Application\ConfiguredTerms` | Les conditions de la configuration, par nom. |
| `Domain\PlanTerms` | Des conditions : nombre, intervalle, minimum, date butoir, délai de correction ; l'échéancier d'un total. |
| `Domain\Instalment` | Un versement : position, montant, échéance. |
| `Domain\PaymentPlan` | Le plan d'une commande : son échéancier, ce qui a été payé, son statut. |
| `Domain\PlanStatus` | `active`, `completed`, `defaulted` ou `cancelled`. |
| `Domain\Contract\PaymentPlanRepository` | Où les plans sont gardés ; les plans dus et ceux passé leur délai de correction. |
| `Domain\Event\PaymentPlanEvent` | Le numéro de commande et le moment que porte chaque événement. |
| `Domain\Event\PaymentPlanOpened`, `InstalmentPaid`, `InstalmentDeclined`, `PaymentPlanCompleted`, `PaymentPlanDefaulted`, `PaymentPlanCancelled` | Ce qui est arrivé à un plan, diffusé par `PaymentPlans`. |
| `Domain\Exception\PaymentPlanRefused` | Chaque refus, avec sa raison. |
| `Domain\Exception\PaymentPlanChanged` | Le plan a changé depuis la lecture de cette copie : rien n'est écrit, relisez-le. |
| `Infrastructure\Doctrine\DbalPaymentPlans` | Le stockage de `store: doctrine`. |
| `Infrastructure\Doctrine\PaymentPlanTables` | Les deux tables, pour un schéma ou une migration. |
| `Infrastructure\Doctrine\SchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\InMemory\InMemoryPaymentPlans` | Le stockage de `store: memory` et des tests. |

Les espaces de noms du tableau ci-dessus sont sous `Phil\CommercePaymentPlansBundle`.
