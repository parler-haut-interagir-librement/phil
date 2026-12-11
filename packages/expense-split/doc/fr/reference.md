<!-- phil-dev source-sha256=0fc089ca7c0bf1ab524195342a8e850a497b5db6dfbb23701aa8b82775f6fa26 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Group` | Un groupe valide : membres, dépenses et remboursements dans une devise ; ses changements, relevés, dépenses en litige, les dépenses que voit un membre et le plan de règlement. |
| `Member` | Une personne qui partage les dépenses : un identifiant et un nom. |
| `Expense` | Une dépense qu'un membre a payée pour une partie du groupe : son montant payé, son coût pour le groupe, ses parts, son jour, son taux, son justificatif et son litige. |
| `Split` | Qui partage une dépense, et selon quels poids ; répartit un montant à l'unité. |
| `SplitMethod` | À parts égales, par parts, par pourcentages ou par montants. |
| `Share` | Ce qu'un participant doit d'une dépense, dans la devise du groupe. |
| `ExchangeRate` | Le taux du jour auquel une dépense dans une autre devise a été convertie. |
| `Dispute` | La contestation d'une dépense par un membre, qui la tient hors des soldes. |
| `Settlement` | Un remboursement qu'un membre a noté envers un autre. |
| `Statement` | Où en est un membre : payé, dû, remboursé, reçu, en litige et le solde. |
| `SettlementPlan` | Propose les remboursements qui ramènent chaque solde à zéro. |
| `Transfer` | Un remboursement que propose le plan. |
| `SecretLink` | Le secret d'un lien qui ouvre un groupe, et son empreinte. |
| `Format\GroupJson` | La forme rangée d'un groupe, en JSON ou en tableau. |
| `Exception\ExpenseSplitException` | Chaque exception que lance la bibliothèque. |
| `Exception\InvalidGroup` | Un groupe, une de ses parties ou une forme rangée qui enfreint une règle, avec la place et la raison. |
| `Exception\UnknownEntry` | Un changement ou une recherche qui nomme un membre, une dépense ou un remboursement que le groupe n'a pas. |
