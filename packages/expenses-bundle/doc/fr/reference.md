<!-- phil-dev source-sha256=be1cf50f48484eadf10ffc477fabbb2c37b93f1706e79c6a250ed9fd4955c4c6 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ExpensesBundle\PhilExpensesBundle` | Le bundle : sa configuration `phil_expenses`, le mappage Doctrine et ses services. |
| `Phil\ExpensesBundle\Application\Expenses` | Ce qui arrive à une note : brouillon, lignes, reçus, vérification, soumission, approbation, refus, renvoi, retrait, paiement, répétition, registre public. |
| `Phil\ExpensesBundle\Application\ConfiguredPolicy` | Lit la politique configurée. |
| `Phil\ExpensesBundle\Domain\Policy\ExpensePolicy` | Le texte, son empreinte, les catégories, les seuils, les taxes et le taux de kilométrage. |
| `Phil\ExpensesBundle\Domain\Policy\Category` | Une sorte de dépense : libellé, compte, taxes récupérables, limite. |
| `Phil\ExpensesBundle\Domain\Policy\MileageRate` | Le taux publié par unité de distance. |
| `Phil\ExpensesBundle\Domain\Policy\Distance` | Une distance en dixièmes de l'unité. |
| `Phil\ExpensesBundle\Domain\Policy\PolicyViolation`, `ViolationKind` | Ce qu'une note enfreint de la politique. |
| `Phil\ExpensesBundle\Domain\Model\ExpenseClaim` | Une note de frais, mappée sur `phil_expense_claim`. |
| `Phil\ExpensesBundle\Domain\Model\ExpenseLine` | Une ligne d'une note, mappée sur `phil_expense_line`. |
| `Phil\ExpensesBundle\Domain\Model\Receipt` | Un reçu ou une facture en renvoi, mappé sur `phil_expense_receipt`. |
| `Phil\ExpensesBundle\Domain\Model\JournalEntry` | Une ligne du journal d'une note, mappée sur `phil_expense_journal`. |
| `Phil\ExpensesBundle\Domain\Claim\ClaimKind`, `ClaimStatus`, `JournalKind` | Remboursement ou facture, où en est une note, ce qu'une ligne du journal consigne. |
| `Phil\ExpensesBundle\Domain\Claim\ReceiptFile` | Un fichier du stockage de l'application, tel qu'une note y renvoie. |
| `Phil\ExpensesBundle\Domain\Claim\PublicExpense`, `Subtotal` | Ce que le public lit d'une note approuvée, et sa part par catégorie ou par compte. |
| `Phil\ExpensesBundle\Domain\Claim\ExpenseRepository` | Le port du stockage. |
| `Phil\ExpensesBundle\Domain\Event\ExpenseSubmitted`, `ApprovalRecorded`, `ExpenseApproved`, `ExpenseRejected`, `ExpenseReturned`, `ExpenseWithdrawn`, `ExpensePaid`, `RepeatDrafted` | Les événements de la vie d'une note, sur `ExpenseEvent`. |
| `Phil\ExpensesBundle\Domain\Exception\ExpenseRefused` | Ce que le Domain lance, avec les manquements d'une note que la politique a refusée. |
| `Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository` | Le stockage sur l'ORM Doctrine. |
| `Phil\ExpensesBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\ExpensesBundle\Infrastructure\Console\RepeatCommand` | `phil:expenses:repeat`. |
| `Phil\ExpensesBundle\Infrastructure\Privacy\ExpensePrivacy` | Les notes de frais d'une personne dans une demande d'accès. |
