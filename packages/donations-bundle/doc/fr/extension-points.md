<!-- phil-dev source-sha256=86b68fcabe2dfe883a18af8b7bd90007d326e93784d87185fb1dea2ecc3af2eb -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les fonds ailleurs, modifiés dans une administration | Faites de `FundRepository` un alias de votre propre service |
| Stocker les dons ou les engagements autrement | Faites de `DonationRepository` ou `PledgeRepository` un alias de votre propre service ; `InMemoryDonations` et `InMemoryPledges` servent aux tests |
| Dire qui sont les donateurs | Nommez votre `DonorDirectory` dans `phil_donations.donors` ; voir [La suite d'un don](follow-ups.md) |
| Faire autre chose à la réception d'un don | Écoutez `DonationReceived`, et lisez le don dans `DonationRepository` |
| Annuler un reçu fiscal après un remboursement | Écoutez `DonationRefunded`, qui porte le numéro du reçu |
| Prélever les engagements dus | Exécutez `Pledges::due()` selon un horaire, et ouvrez pour chacun une commande de `DonationLine::renewal()` payée par le moyen gardé du donateur |
| Prélever les engagements par un autre module | Faites de `PledgeBilling` un alias de votre propre service, et de `PledgeCharges` celui de ce qui reconnaît ses lignes de commande |
| Montrer un objectif | Appelez `Goals::standing()` ; rappelez-le dans un message avec `GoalStanding::forMessage()` |
| Annoncer ou récompenser un palier atteint | Faites avancer `FundingGoal::$milestones` et écoutez `MilestoneUnlocked` de `phil/milestones` |
| Traduire les lignes et leurs options | Ajoutez les clés à votre propre catalogue `phil_donations` ; voir [Configuration](configuration.md#mots) |
| Taxer un don ou un pourboire | Associez `phil_donations.tax_category` et `tip_tax_category` dans le résolveur de taux du commerce |
