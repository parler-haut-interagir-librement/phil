<!-- phil-dev source-sha256=92d4cbf825963532314a99491abccdb48a5691bfc40a9cd526faa1e98bcb2287 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Choisir les types, le plafond, le plancher et le seuil | Passez `ReputationRules`, construit ou lu par `ReputationRules::fromArray()`. |
| Garder le registre ailleurs | Implémentez `Contract\ReputationStoreInterface` et passez-le à `Reputation`. |
| Évaluer la confiance après un changement, mettre une situation en cache | Écoutez `Event\ReputationChanged` sur le répartiteur PSR-14. |
| Avertir un votant en série | Écoutez `Event\SerialVotingDetected`. |
| Alimenter les niveaux de confiance | Passez la situation à `ReputationMetric::into()`, comme le montre [Niveaux de confiance](trust-levels.md). |
| Figer le temps | Passez une horloge PSR-20. |

## Implémenter le magasin

- `entriesOf()` donne les entrées du membre dans l'ordre où elles ont d'abord été enregistrées — par leur moment, puis
  dans l'ordre d'arrivée — ; `add()` remplace une entrée de même identifiant là où elle se trouve, de sorte qu'une
  reconnaissance annulée garde sa place.
- Un identifiant d'entrée compte 64 caractères au plus ; les autres colonnes sont celles de `Entry`. Indexez les
  entrées par membre, et par pair, membre et jour pour `recognitionsBetween()`.
- Les points se lisent dans toutes les entrées du membre. Pour les membres dont le registre est long, mettez la
  situation en cache à côté du registre et abandonnez-la sur `ReputationChanged`.
- Deux reconnaissances du même membre en même temps peuvent passer toutes deux la vérification du vote en série :
  sérialisez-les avec un verrou par membre là où c'est important.
