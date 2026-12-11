<!-- phil-dev source-sha256=417411d12b16e6d27244bb7ba58bd0b9cd9be3b1d431579bb4fa8539a35e3ce9 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Fournir les valeurs des rôles liés d'un membre | Implémenter `MemberMetadata`, à partir des niveaux de confiance, des adhésions ou des badges de l'application |
| Garder quel événement du service reflète quel événement du site | Implémenter `MirroredEvents`, dans la base de l'application ; `InMemoryMirroredEvents` sert aux tests |
| Ajouter un service de clavardage | Implémenter `LinkedRolesGateway`, `ServerRolesGateway`, `ScheduledEventsGateway` et `ServerMembersGateway`, comme le fait `DiscordAdapter` |
| Envoyer les annonces par un autre transport du notifier | Implémenter `AnnouncementOptions`, qui traduit les mentions et le silence d'une annonce en options de ce transport |

Une passerelle peut n'implémenter que les ports que son service prend en charge : un service sans rôles liés laisse
`RoleConnectionUpdater` inutilisé.
