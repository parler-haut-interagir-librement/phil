<!-- phil-dev source-sha256=bd612fd2a7e678ec78f54c18bf8d46dbe6fd2e2ccd7b69119f0cc5ecd8288d07 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Choisir les niveaux et les privilèges | Passez une `TrustLadder`, construite ou lue par `TrustLadder::fromArray()`. |
| Garder les niveaux ailleurs | Implémentez `Contract\TrustStoreInterface` et passez-la à `TrustLevels`. |
| Garder les pseudonymes ailleurs | Implémentez `Contract\PseudonymStoreInterface`, sans jamais remplacer un enregistrement, et passez-la à `Pseudonyms`. |
| Annoncer un changement de niveau | Écoutez `Event\TrustLevelChanged` sur le répartiteur PSR-14. |
| Journaliser les pseudonymes | Écoutez `Event\PseudonymAssumed` et `Event\PseudonymUnmasked`. |
| Ouvrir les pseudonymes par un autre privilège | Passez son nom comme dernier argument de `Pseudonyms`. |
| Laisser les membres de confiance masquer un contenu | Implémentez `TrustedHiders` de `phil/moderation-bundle` sur `TrustLevels::allows()`, comme le montre [Privilèges](privileges.md). |
| Figer le temps | Passez une horloge PSR-20. |
