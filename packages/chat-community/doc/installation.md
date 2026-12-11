# Installation

```sh
composer require phil/chat-community symfony/http-client
```

The package needs PHP 8.5 or later with mbstring, symfony/notifier 8.2 and its Discord bridge, and an implementation
of symfony/http-client-contracts.

## The Discord application

The site is one Discord application, with a bot added to the server.

| Need | Why |
|---|---|
| The application id, the server id and the bot token | `DiscordAdapter` calls the API under the bot |
| Manage Roles, with the bot's role above the roles the site manages | Discord lets a bot give only the roles below its own |
| Manage Events | Mirroring events |
| The OAuth2 scope `role_connections.write`, and the linked-roles verification URL of the application | Pushing a member's linked-role values |
| The OAuth2 scope `guilds.join`, asked only of a member who agreed to join | Adding a member from the site |
| The server widget turned on | Reading the widget |
| A channel webhook, as the notifier DSN `discord://TOKEN@default?webhook_id=ID` | Announcements |

Never give the bot Administrator: it overrides every channel exception. The scope `connections`, which lists a member's
other accounts, is never needed.

```yaml
# config/packages/notifier.yaml
framework:
    notifier:
        chatter_transports:
            community: '%env(DISCORD_DSN)%'
```
