<!-- phil-dev source-sha256=0b42dec50e678423bd4963cb6769647f3501b072de0104a3019127c4b19a7e43 -->
# Utilisation

Chaque service reçoit ses ports par son constructeur : l'adaptateur Discord, `DiscordAdapter`, implémente toutes les
passerelles ; l'application implémente `MemberMetadata` et `MirroredEvents`.

```php
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAdapter;

$discord = new DiscordAdapter($httpClient, $applicationId, $guildId, $botToken);
```

L'adaptateur attend chaque réponse : un statut d'erreur, `429` compris, lève l'exception du client HTTP, et
l'appelant réessaie, par Messenger par exemple. Un corps illisible lève `UnexpectedResponse`.

## Rôles liés

`RoleConnectionSchema::defaults()` offre cinq critères, avec leurs noms en français : `member_since` (une date :
« membre depuis N jours »), `trust_level` et `badges` (des entiers : « au moins N »), `active_membership` et
`organizer` (des booléens). Un site peut déclarer les siens, cinq au plus, chacun avec une clé de `a-z`, `0-9` et `_`.

```php
use Phil\ChatCommunity\Application\RoleConnectionUpdater;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;

$updater = new RoleConnectionUpdater(RoleConnectionSchema::defaults(), $memberMetadata, $discord, 'Our community');

$updater->registerSchema();                              // once, and again after the criteria change
$updater->update($memberId, $memberAccessToken, 'ada');  // when the member links, and when a value changes
```

`MemberMetadata::valuesFor()` donne chaque valeur par clé ; une valeur laissée à `null` n'est pas envoyée, et le membre
n'atteint alors aucun seuil sur elle. Une valeur du mauvais type pour son critère est refusée.

## Rôles du serveur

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

Seuls les rôles que la table nomme sont gérés. Chaque changement est envoyé avec son motif, gardé au journal d'audit du
serveur, et consigné comme `Chat role added` ou `Chat role removed` avec `member_id`, `role_id` et `reason`.

## Événements

```php
use Phil\ChatCommunity\Application\EventMirror;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;

$mirror = new EventMirror($discord, $mirroredEvents);

$mirror->mirror(new CommunityEvent('42', 'Game night', 'Public library', $startsAt, $endsAt, 'Bring a game'));
$mirror->mirror(new CommunityEvent('42', 'Game night', 'Public library', $startsAt, $endsAt, cancelled: true), 'Venue closed');
$mirror->interestedCount('42'); // null once cancelled, or never mirrored
```

Le premier appel crée l'événement, les suivants le mettent à jour, et un événement annulé est annulé sur le service
puis oublié : un événement annulé ne peut plus y changer, alors celui qui est reprogrammé est créé de nouveau. Un
événement récurrent est reflété une occurrence à la fois, chacune sous son propre identifiant du site. Les noms et les
lieux font de 1 à 100 caractères, une description de 1 à 1 000, et un événement finit après son début.

## Annonces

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

`allowed_mentions` est toujours envoyé : sans choix, Discord ne notifie personne, quoi que contienne le texte. Au plus
100 rôles et 100 membres sont nommés.

## Rejoindre le serveur

```php
use Phil\ChatCommunity\Application\ServerJoiner;
use Phil\ChatCommunity\Domain\Server\JoinConsent;

new ServerJoiner($discord, $mapping)->join(new JoinConsent($memberId, $consentGivenAt), $memberAccessToken, ['member']);
```

`JoinConsent` est la trace du consentement du membre, que l'application garde ; le membre arrive avec les rôles du
serveur que ses rôles du site donnent.

## Le tableau de modération

```php
use Phil\ChatCommunity\Application\ModerationBoard;

$sanctions = new ModerationBoard($discord, $clock, $logger)->activeSanctions($memberId);
```

Une sanction dont l'échéance est passée est écartée même quand le service la signale encore, et consignée comme
`Chat sanction expired` avec `member_id`, `kind` et `ended_at`. Dirigez ce journal vers un canal que seule la
modération lit.

## Le widget du serveur

```php
$widget = $discord->widget(); // name, presenceCount, inviteUrl
```

Le site le rend lui-même ; une invitation qui n'est pas une adresse `https` est refusée.
