<!-- phil-dev source-sha256=b114c060308f407ae362c1ca9ce70a7bad8b02f96ac716ddea2eb40c7b58638a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Domain\Announcement\Announcement` | Un message posté dans un seul sens vers le service ; silencieux ou non |
| `Domain\Announcement\AllowedMentions` | Qui une annonce peut notifier : personne par défaut, les rôles et les membres nommés, ou tout le monde quand c'est choisi |
| `Domain\LinkedRoles\MetadataType` | Comment le serveur compare la valeur d'un membre au seuil d'un rôle lié |
| `Domain\LinkedRoles\RoleMetadata` | Un critère offert aux rôles liés : clé, nom, description, type, traductions |
| `Domain\LinkedRoles\RoleConnectionSchema` | Les critères d'un site, cinq au plus ; `defaults()` ; `connection()` vérifie les valeurs d'un membre |
| `Domain\LinkedRoles\RoleConnection` | Ce que le site dit d'un membre aux rôles liés |
| `Domain\Roles\RoleMapping` | Les rôles du site et les rôles du serveur que chacun donne ; les rôles gérés ; les changements qu'il faut à un membre |
| `Domain\Roles\RoleChanges` | Les rôles du serveur à donner et à reprendre ; `reversed()` les défait |
| `Domain\Events\CommunityEvent` | Une occurrence d'un événement du site, dans un lieu extérieur au service |
| `Domain\Moderation\Sanction` | Une restriction que le service signale, active jusqu'à son échéance |
| `Domain\Moderation\SanctionKind` | `Timeout` |
| `Domain\Server\JoinConsent` | Le consentement consigné d'un membre à rejoindre le serveur |
| `Domain\Server\ServerWidget` | Le nom du serveur, les membres présents et l'invitation |
| `Application\RoleConnectionUpdater` | Déclare les critères et pousse les valeurs d'un membre |
| `Application\RoleSynchronizer` | Donne et reprend les rôles gérés du serveur, en consignant chaque changement |
| `Application\EventMirror` | Crée, met à jour et annule les événements reflétés ; lit le nombre d'intéressés |
| `Application\AnnouncementPublisher` | Poste les annonces par symfony/notifier |
| `Application\ServerJoiner` | Ajoute un membre qui consent, avec ses rôles correspondants |
| `Application\ModerationBoard` | Les sanctions en vigueur ; consigne l'échéance des sanctions expirées |
| `Application\Port\MemberMetadata` | La source des valeurs des rôles liés, dans l'application |
| `Application\Port\MirroredEvents` | Le registre des événements reflétés, dans l'application |
| `Application\Port\LinkedRolesGateway` | Les rôles liés d'un service |
| `Application\Port\ServerRolesGateway` | Les rôles du serveur d'un service |
| `Application\Port\ScheduledEventsGateway` | Les événements prévus d'un service |
| `Application\Port\ServerMembersGateway` | L'arrivée, les sanctions et le widget d'un service |
| `Application\Port\AnnouncementOptions` | Les options d'un transport du notifier pour une annonce |
| `Application\Exception\UnexpectedResponse` | Un corps du service qui ne peut être lu |
| `Infrastructure\Discord\DiscordAdapter` | Toutes les passerelles, pour un serveur Discord, par l'API HTTP |
| `Infrastructure\Discord\DiscordAnnouncementOptions` | `allowed_mentions` et le drapeau silencieux du transport webhook de Discord |
| `Infrastructure\Discord\DiscordPayloads` | Les lecteurs stricts des réponses de Discord |
| `Infrastructure\Discord\Snowflake` | Vérifie un identifiant Discord avant qu'il entre dans un chemin |
| `Infrastructure\InMemory\InMemoryMirroredEvents` | `MirroredEvents` en mémoire, pour les tests |

Chaque type est sous l'espace de noms `Phil\ChatCommunity`.
