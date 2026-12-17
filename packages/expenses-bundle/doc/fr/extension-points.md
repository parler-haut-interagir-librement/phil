<!-- phil-dev source-sha256=42a01e2e7481379a18d75cec5bb75187c0f3efedddbbe7e801c6f64e2e9cc2b2 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Stocker les notes de frais ailleurs qu'avec Doctrine | Implémentez `Phil\ExpensesBundle\Domain\Claim\ExpenseRepository`, et déclarez `Expenses` avec lui |
| Aviser les réviseurs et le demandeur | Écoutez `ExpenseSubmitted`, `ApprovalRecorded`, `ExpenseRejected`, `ExpenseReturned` et `RepeatDrafted` |
| Inscrire et payer une note | Écoutez `ExpenseApproved`, dont `byAccount` et `recoverableTax` font l'écriture, et `ExpensePaid` |
| Publier le budget | Lisez `Expenses::publicLedger()` |
| Répondre aux demandes d'accès | Installez phil/privacy-bundle ; le bundle étiquette son exportateur `phil_privacy.exporter` |
