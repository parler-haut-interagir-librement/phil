<!-- phil-dev source-sha256=7beece08bc3118856083f0128e665f337792f88133f08bb7c41ab291560b78ab -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les protections ailleurs | Implémentez `Contract\ProtectionStoreInterface`, en lisant plusieurs sujets en une requête, et passez-le aux deux services. |
| Garder le journal ailleurs | Implémentez `Contract\JournalInterface`, par exemple sur un journal d'audit, et passez-le à `Protections`. |
| Laisser les protections cascader | Implémentez `Contract\InclusionsInterface` sur les inclusions de l'application et passez-le à `ProtectionDecider`. |
| Définir les niveaux | Construisez `Levels` à partir de `Level::of()`, ou de règles lues par le `RuleReader` de `phil/rules`. |
| Ajouter des conditions aux niveaux | Passez à `Level::of()` un registre `ConditionTypes` qui les tient. |
| Lire les faits de l'application | Passez-les en dernier argument de `decide()`, `protect()` et `lift()`. |
| Nommer qui protège | Passez un nom de niveau en dernier argument de `Protections` ; le plus strict sinon. |
| Entendre les changements | Passez un répartiteur PSR-14 à `Protections`. |
| Figer le temps | Passez une horloge PSR-20. |
