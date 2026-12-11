<!-- phil-dev source-sha256=2d1b4d21d4a622112fd6c8cb57c6d79fd9d5b18a8f42e89bc00f230c36a6e602 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/chat-community` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-15

### Ajouté

- Rôles liés : `RoleConnectionSchema` de cinq critères au plus, avec `defaults()` (membre depuis, niveau de confiance,
  adhésion active, badges, organisation, nommés en anglais et en français) ; `RoleConnectionUpdater` les déclare et
  pousse les valeurs d'un membre tirées du `MemberMetadata` de l'application.
- Rôles du serveur : `RoleMapping` depuis les rôles du site, dans un seul sens, qui ne touche que les rôles qu'il
  nomme ; `RoleSynchronizer` applique les changements avec un motif d'audit et consigne chacun ;
  `RoleChanges::reversed()` les défait.
- Événements : `EventMirror` crée, met à jour et annule un événement prévu externe à partir d'un `CommunityEvent` ;
  l'annulation est explicite et un événement annulé puis reprogrammé est reflété de nouveau ; le nombre d'intéressés est
  lu comme une indication.
- Annonces : `AnnouncementPublisher` par symfony/notifier ; `AllowedMentions` ne notifie personne par défaut, les rôles
  et les membres nommés, ou tout le monde quand c'est choisi ; `DiscordAnnouncementOptions` envoie toujours
  `allowed_mentions`, et le drapeau silencieux.
- `ServerJoiner`, qui ajoute un membre qui a consenti (`JoinConsent`) avec ses rôles correspondants.
- `ModerationBoard` : une sanction dont l'échéance est passée est expirée même quand le service la signale encore, et
  son échéance est consignée.
- L'adaptateur Discord, `DiscordAdapter`, par la seule API HTTP ; identifiants vérifiés avant d'entrer dans un chemin ;
  réponses lues strictement par `DiscordPayloads` ; le widget du serveur, avec une invitation `https` seulement.
- La cible de fuzz `chat-community-discord`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
