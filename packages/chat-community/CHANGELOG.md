# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/chat-community` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-15

### Added

- Linked roles: `RoleConnectionSchema` of five criteria at most, with `defaults()` (member since, trust level, active
  membership, badges, organizer, named in English and French); `RoleConnectionUpdater` registers them and pushes a
  member's values from the application's `MemberMetadata`.
- Server roles: `RoleMapping` from site roles, one way, touching only the roles it names; `RoleSynchronizer` applies
  the changes with an audit reason and logs each one; `RoleChanges::reversed()` undoes them.
- Events: `EventMirror` creates, updates and cancels an external scheduled event from a `CommunityEvent`; a
  cancellation is explicit and a cancelled event is mirrored anew if scheduled again; the interested count is read as
  an indication.
- Announcements: `AnnouncementPublisher` through symfony/notifier; `AllowedMentions` notifies no one by default, the
  roles and members named, or everyone when chosen; `DiscordAnnouncementOptions` always sends `allowed_mentions`, and
  the silent flag.
- `ServerJoiner`, which adds a member who agreed (`JoinConsent`) with their mapped roles.
- `ModerationBoard`: a sanction whose end has passed is expired even when the service still reports it, and its end is
  logged.
- The Discord adapter, `DiscordAdapter`, over the HTTP API alone; ids checked before they go into a path; answers read
  strictly by `DiscordPayloads`; the server widget, with an `https` invitation only.
- The fuzz target `chat-community-discord`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
