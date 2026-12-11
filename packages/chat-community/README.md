# phil/chat-community

**Links a community to a chat service, Discord first: linked roles, mapped server roles, one-way mirrored events, announcements that ping no one by default.**

phil/chat-community is a plain PHP library.

A community site and its chat server stay in step without a bot that listens all day. The site is the source of
truth: it says who its members are and what they earned, it publishes its events and its announcements, and the chat
service shows them. Nothing written on the chat service comes back to the site.

Linked roles let the server's administrators make roles on what the site knows: a member for a year, a trust level,
an active membership, a number of badges, an organizer. The site declares these criteria, five at most, and pushes
each member's values when they link their account and whenever one changes; the values come from the application,
never from a dependency of this package on its trust levels or memberships.

Site roles map to server roles through a table the site declares. The site gives the server roles a member earns and
takes back those they no longer earn, among the roles the table names only: a role given by hand on the server is
never touched. Every change is logged with its member, its role and its reason, and can be undone.

A site event becomes an event on the service, at a place outside it, with the site's start and end. When the site
moves it, the service follows; when the site cancels it, the service cancels it, always as the site's explicit act.
The number of members interested comes back as an indication, never as a registration.

Announcements go through symfony/notifier. Mentions are never parsed from the text: an announcement quoting
"@everyone" notifies no one, and only the roles or members the organiser chose, or everyone when chosen explicitly,
are notified. An announcement can also be silent: visible in the channel, without a push notification.

A member joins the server from the site only once they have agreed to it, with the roles their site roles give. The
moderators' board lists the sanctions in force on a member: a timeout whose end has passed is expired even when the
service still reports it, and its end goes to the log for the people allowed to read it. The server's widget — its
name, who is present, its invitation — is read for the site to render itself, without a script of the service.

Everything is done over HTTP: no process stays connected to the service's gateway.

## Status

| Part | State |
|---|---|
| Linked roles: five criteria at most, values from the application, the member's connection | Implemented and tested |
| Site roles mapped to server roles, one way, logged and reversible | Implemented and tested |
| Site events mirrored one way, cancellation explicit, the interested count as an indication | Implemented and tested |
| Announcements through symfony/notifier, no mention parsed by default, silent ones | Implemented and tested |
| Joining the server after consent; the moderators' board; the server widget | Implemented and tested |
| The Discord adapter, over the HTTP API alone | Implemented and tested |
| Another adapter, such as Slack or Matrix | Not started |
| Pages, OAuth2 sign-in and the storage of tokens and mirrored events | The application's |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and what the Discord application needs. |
| [Usage](doc/usage.md) | Linked roles, server roles, events, announcements, joining, the moderators' board. |
| [Extension points](doc/extension-points.md) | The ports the application implements, and when they are stable. |
| [Testing](doc/testing.md) | The package's tests, its fuzz target and its mutation bar. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/chat-community symfony/http-client
```

```php
use Phil\ChatCommunity\Application\EventMirror;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAdapter;

$discord = new DiscordAdapter($httpClient, $applicationId, $guildId, $botToken);
$mirror = new EventMirror($discord, $mirroredEvents);

$mirror->mirror(new CommunityEvent('42', 'Game night', 'Public library', $startsAt, $endsAt));
```

## Requirements

PHP 8.5 or later, with mbstring; symfony/notifier 8.2 and its Discord bridge; an implementation of
symfony/http-client-contracts.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
