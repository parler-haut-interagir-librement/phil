<!-- phil-dev source-sha256=bda76fce73550c29f7dd797a19cd902a765356f0599c359cbb7a68a0367486c4 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les tableaux dans une base de données | Implémenter `WhiteboardStore` : `save()` ne garde un tableau que si la version enregistrée est encore la précédente, un tableau absent comptant pour la version 0, comme le fait un `UPDATE … WHERE version = ?` conditionnel |
| Envoyer les mises à jour autrement que par Mercure | Implémenter `WhiteboardUpdates` |
| Changer le sujet d'un tableau | Donner à `MercureWhiteboardUpdates` un sujet avec `{id}` |
| Borner les tableaux autrement | Donner les mêmes `Limits` à `Collaboration`, `Operations`, `WhiteboardFile::decode()`, `SvgExport` et `PngScene` |
| Dessiner les exports aux couleurs de votre thème | Donner une `Palette` à `SvgExport` |
| Garder des données à vous sur une carte | Employer un champ nommé avec un préfixe, comme l'explique `phil/json-canvas` ; il accompagne la carte |
