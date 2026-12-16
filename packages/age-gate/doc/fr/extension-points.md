<!-- phil-dev source-sha256=dd166beb054b95219655a29d361a8dece137c384b50f4ce18fb5a932d19c102b -->
<!-- phil-dev source-sha256=0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder le signal pour la visite | Implémentez `AgeSignalStore`, sur la session, avec `AgeSignal::toArray()` et `fromArray()` |
| Couper les tranches à d'autres âges | Passez vos seuils à `AgeBrackets`, chaque âge minimal de vos barrières parmi eux |
| Prendre la tranche d'une plateforme ou d'une preuve | Construisez un `AgeSignal` avec son `AssuranceMethod`, et passez-le à `AgeDeclarations::accept()` |
| Formuler les tranches et le refus | Écrivez-les dans vos propres gabarits et traductions, à partir des clés d'`AgeBracket` |
