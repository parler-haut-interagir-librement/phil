<!-- phil-dev source-sha256=be7a26fbb2c964fa91b6e287d04cc6037a2d0012a07c236623640703865d6696 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Vérifier une clé avant qu'elle signe | Implémentez `Contract\KeyTesterInterface` et passez-le dans les `testers` du secret. Un testeur qui lève une exception retient la promotion comme un refus, mais son exception traverse `advance()` : refusez plutôt avec une raison. |
| Retirer une clé une fois ses valeurs rechiffrées | Implémentez `Contract\RewrapProgressInterface` et prenez `RetirementPolicy::afterRewrap()`. |
| Garder les anneaux ailleurs | Implémentez `Contract\KeyRingStoreInterface` : enregistrer de façon atomique, par-dessus la révision lue, sinon `StaleKeyRing`. |
| Apprendre les signatures sous une clé précédente | Implémentez `Contract\VerificationObserverInterface` et passez-le à `KeyRingHmac`. |
| Produire le matériau autrement | Implémentez `Generator\GeneratorInterface`, 16 à 1 024 octets d'une source sûre. |
| Agir sur une rotation | Écoutez `Event\KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired` et `SecretCompromised`. |
