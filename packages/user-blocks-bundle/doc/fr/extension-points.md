<!-- phil-dev source-sha256=a8da114f74e20e43283ccd46422734c6c18ee90b3e7be1c9fe58e2d233b41432 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les mesures et les filtres ailleurs | Faites pointer l'alias `Phil\UserBlocks\Contract\UserBlocksStoreInterface` vers votre propre service ; `UserBlocks`, l'export et l'effacement suivent l'alias. Le rapport d'effacement nomme encore les tables du bundle : pour nommer les vôtres, répondez autrement aux demandes de vie privée, plus bas |
| Réagir à une mesure prise ou levée | Écoutez `Phil\UserBlocks\Event\RestrictionAdded` et `RestrictionLifted`, envoyés avec des identifiants seulement : le moment de défaire un abonnement au blocage ou de vider un fil en cache |
| Purger depuis votre code | Envoyez `Application\Message\PurgeExpiredRestrictions`, ou appelez `UserBlocks::purgeExpired()` |
| Purger selon votre propre horaire | Laissez `purge.schedule` éteint et lancez `phil:user-blocks:purge`, ou ajoutez `PurgeExpiredRestrictions` à un horaire à vous |
| Répondre autrement aux demandes de vie privée | Mettez `privacy.enabled: false` et étiquetez vos propres `PersonalDataExporter` et `PersonalDataEraser` |
| Défaire un suivi, une invitation, un abonnement quand un membre en bloque un autre | Implémentez `Application\Contract\SeversOnBlockInterface` ; l'autoconfiguration l'étiquette `phil_user_blocks.severs_on_block`, et `SeverOnBlock` l'appelle après chaque blocage d'un membre, dans la même requête |
| Garder ailleurs les mesures de l'instance | Faites pointer l'alias `Application\Contract\InstanceBlocksStoreInterface` vers votre propre service |
| Changer la page de réglages | Remplacez `@PhilUserBlocks/settings.html.twig` ou le domaine `phil_user_blocks`, ou laissez `settings` éteint et écrivez votre page sur `UserBlocks` et `InstanceBlocks`, les mesures propres du membre lues dans `UserBlocksStoreInterface` |
| Nommer le membre de la page de réglages | Implémentez `Application\Contract\CurrentMemberInterface` et nommez le service dans `settings.current_member` |
| Nommer les tables | Réglez `table_prefix`, et `connection` pour une autre base |

Ne montrez jamais `RestrictionAdded` à la cible de la mesure : rien dans la librairie ni dans le bundle n'apprend à un
membre que quelqu'un le restreint.
