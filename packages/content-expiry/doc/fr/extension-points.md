<!-- phil-dev source-sha256=4cbab8cee78c42b9e90e9b7c8d94153de3ef76f50c8200098196b91a2c9a8e8d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui vérifie et qui planifie | Implémentez `Contract\ExpiryAccess` ; l'application le fait toujours |
| Ajouter une action à la date d'expiration | Implémentez `Contract\ExpiryAction` et donnez-la à `ExpiryActions` |
| Planifier avec un autre horaire | Implémentez `Contract\ExpirySchedule`, et appelez `Expiration::expire()` à la date |
| Lire des contenus ailleurs | Implémentez `Contract\ContentInspector`, à la place de `Content\ContentManagerInspector` |
| Garder les fiches ailleurs | Implémentez `Contract\ExpiryStore` |
| Écrire à un responsable | Écoutez `Event\ReviewReminder` |
| Réagir à un changement | Écoutez les autres événements de `Event\` |
| Changer les gabarits | Remplacez-les dans `templates/`, sous l'espace de noms Twig `PhilContentExpiry` |
| Reformuler un texte | Traduisez sa clé dans le domaine `phil_content_expiry` |
