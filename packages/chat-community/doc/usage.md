# Usage

Every service takes its ports in its constructor: the Discord adapter, `DiscordAdapter`, implements all the gateways;
the application implements `MemberMetadata` and `MirroredEvents`.

```php
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAdapter;

$discord = new DiscordAdapter($httpClient, $applicationId, $guildId, $botToken);
```

The adapter waits for each answer: an error status, a `429` included, throws the HTTP client's exception, and the
caller retries, through Messenger for one. A body it cannot read throws `UnexpectedResponse`.

## Linked roles

`RoleConnectionSchema::defaults()` offers five criteria, with French names: `member_since` (a date: "member for N
days"), `trust_level` and `badges` (integers: "at least N"), `active_membership` and `organizer` (booleans). A site
may declare its own, five at most, each with a key of `a-z`, `0-9` and `_`.

```php
use Phil\ChatCommunity\Application\RoleConnectionUpdater;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;

$updater = new RoleConnectionUpdater(RoleConnectionSchema::defaults(), $memberMetadata, $discord, 'Our community');

$updater->registerSchema();                              // once, and again after the criteria change
$updater->update($memberId, $memberAccessToken, 'ada');  // when the member links, and when a value changes
```

`MemberMetadata::valuesFor()` answers each value by key; a value left `null` is not sent, so the member meets no
threshold on it. A value of the wrong type for its criterion is refused.

## Server roles

```php
use Phil\ChatCommunity\Application\RoleSynchronizer;
use Phil\ChatCommunity\Domain\Roles\RoleMapping;

$mapping = new RoleMapping([
    'member' => ['1180000000000000001'],
    'organizer' => ['1180000000000000002', '1180000000000000003'],
]);
$synchronizer = new RoleSynchronizer($mapping, $discord, $logger);

$changes = $synchronizer->synchronize($memberId, ['member']);
$synchronizer->apply($memberId, $changes->reversed(), 'Undone by a moderator');
```

Only the roles the mapping names are managed. Each change is sent with its reason, kept in the server's audit log,
and logged as `Chat role added` or `Chat role removed` with `member_id`, `role_id` and `reason`.

## Events

```php
use Phil\ChatCommunity\Application\EventMirror;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;

$mirror = new EventMirror($discord, $mirroredEvents);

$mirror->mirror(new CommunityEvent('42', 'Game night', 'Public library', $startsAt, $endsAt, 'Bring a game'));
$mirror->mirror(new CommunityEvent('42', 'Game night', 'Public library', $startsAt, $endsAt, cancelled: true), 'Venue closed');
$mirror->interestedCount('42'); // null once cancelled, or never mirrored
```

The first call creates the event, the next ones update it, and a cancelled one is cancelled on the service and
forgotten: a cancelled event cannot change there any more, so one scheduled again is created anew. A recurring event
is mirrored one occurrence at a time, each under its own site id. Names and places are 1 to 100 characters, a
description 1 to 1,000, and an event ends after it starts.

## Announcements

```php
use Phil\ChatCommunity\Application\AnnouncementPublisher;
use Phil\ChatCommunity\Domain\Announcement\AllowedMentions;
use Phil\ChatCommunity\Domain\Announcement\Announcement;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAnnouncementOptions;

$publisher = new AnnouncementPublisher($chatter, new DiscordAnnouncementOptions(), 'community');

$publisher->publish(new Announcement('Registration is open'));
$publisher->publish(new Announcement('<@&1180000000000000002> tables are set', AllowedMentions::only(roles: ['1180000000000000002'])));
$publisher->publish(new Announcement('Doors open in an hour', AllowedMentions::everyone(), silent: true));
```

`allowed_mentions` is always sent: with no choice, Discord notifies no one, whatever the text holds. At most 100 roles
and 100 members are named.

## Joining the server

```php
use Phil\ChatCommunity\Application\ServerJoiner;
use Phil\ChatCommunity\Domain\Server\JoinConsent;

new ServerJoiner($discord, $mapping)->join(new JoinConsent($memberId, $consentGivenAt), $memberAccessToken, ['member']);
```

`JoinConsent` is the record of the member's agreement, which the application keeps; the member arrives with the server
roles their site roles give.

## The moderators' board

```php
use Phil\ChatCommunity\Application\ModerationBoard;

$sanctions = new ModerationBoard($discord, $clock, $logger)->activeSanctions($memberId);
```

A sanction whose end has passed is left out even when the service still reports it, and logged as
`Chat sanction expired` with `member_id`, `kind` and `ended_at`. Route that log to a channel only the moderators read.

## The server widget

```php
$widget = $discord->widget(); // name, presenceCount, inviteUrl
```

The site renders it itself; an invitation that is not an `https` address is refused.
