<!-- phil-dev source-sha256=deb5f65f94d9e959205935dc0bf3b12743ae8c621454044fb6c95bbd83301ecb -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les gabarits ailleurs | Implémentez `Contract\TemplateStoreInterface`, en lisant les gabarits de plusieurs portées en une requête, et en effaçant les gabarits par défaut d'un gabarit retiré. |
| Offrir plus de variables | Déclarez-les par `Variables::with()` sur le gabarit, et donnez leurs valeurs par `Context::of()`. |
| Proposer des réponses types dans un service d'aide ou un outil de modération | Limitez les gabarits à la file ou à l'équipe, puis appelez `TemplateLibrary::offered()` et `use()` depuis un adaptateur. |
| Figer le temps | Passez une horloge PSR-20 à `TemplateRenderer`. |
