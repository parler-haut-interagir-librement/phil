<!-- phil-dev source-sha256=c2fb31ab0609bfc6ffb9bf37b4c0f5cce7038055f34ba03e69eb9ce1daa6eed3 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faire |
|---|---|
| Fournir les comptes | Implémenter `Contract\AccountSourceInterface` : trouver un compte, lister les inactifs par identifiant en ordre croissant des octets après un curseur, consigner l'activité. |
| Garder les états ailleurs | Implémenter `Contract\LifecycleStateStoreInterface` : enregistrer par-dessus la révision que porte l'état et le retirer à celle-ci, sinon `StaleLifecycleState` ; lister les états dus par identifiant après un curseur. |
| Envoyer les avertissements et les rappels | Implémenter `Contract\NoticeSenderInterface` ; lever une exception quand un avis échoue, pour que la tâche suivante le renvoie. |
| Effacer les comptes | Implémenter `Contract\EraserInterface`, où se branchent les effaceurs des renseignements personnels de l'application ; effacer un compte effacé ne fait rien. |
| Désactiver avant l'effacement | Implémenter `Contract\DeactivatorInterface` et fixer `deactivateBefore` ; les deux méthodes ne font rien sur un compte déjà dans cet état. |
| Tenir des comptes à l'écart | Implémenter `Contract\ExemptionRuleInterface`, ou employer `ExemptTags` sur les étiquettes de l'instantané, et `SharedGuardianActivity` pour les comptes d'enfants et ceux de leurs répondants. |
| Agir sur le cycle de vie | Écouter `Event\AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased` et `AccountReactivated`. |
