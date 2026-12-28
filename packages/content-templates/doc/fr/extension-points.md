<!-- phil-dev source-sha256=f6bb4613a4074fd7680ad6954a691b967f2b8871da34c08513ffa1febf4d6e60 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les gabarits ailleurs | Implémentez `Contract\TemplateStoreInterface`, en lisant les gabarits de plusieurs portées en une requête, et en effaçant les gabarits par défaut d'un gabarit retiré. `save()` oublie aussi les choix par défaut que le gabarit ne peut plus servir. |
| Offrir plus de variables | Déclarez-les par `Variables::with()` sur le gabarit, et donnez leurs valeurs par `Context::of()`. |
| Proposer des réponses types dans un service d'aide ou un outil de modération | Limitez les gabarits à la file ou à l'équipe, puis appelez `TemplateLibrary::offered()` et `use()` depuis un adaptateur. |
| Figer le temps | Passez une horloge PSR-20 à `TemplateRenderer`. |
