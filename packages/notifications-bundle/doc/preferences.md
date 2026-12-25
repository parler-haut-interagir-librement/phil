# Preferences

`RecipientSettings` is what a recipient chose:

| Setting | Effect |
|---|---|
| `digest` | `never` — email as each notification comes —, `daily` or `weekly` |
| `quietHours` | `QuietHours::of('22:00', '07:00', 'America/Toronto')`, or none |
| `optOuts` | `type:channel` or `*:channel`; with `email`, the digest leaves them out too |
| `locale` | The locale their notifications are written in; the current one when null |

## Where they are kept

| `preferences` | Source |
|---|---|
| `config` | The `defaults` of the configuration, for everyone |
| `dbal` | One row per recipient in `phil_notification_preferences`, the defaults for the others |
| a service id | The application's own `NotificationPreferences` |

With `dbal`, the application saves a recipient's choice from its own settings page:

```php
$preferences->save($member->id, new RecipientSettings(DigestFrequency::Weekly, optOuts: ['*:web_push'], locale: 'fr'));
$preferences->forget($member->id);
```

`save()` replaces every setting. Read `chosenBy()`, or `settingsFor()`, right before it and change only what the form
shows: settings read when the form was displayed would turn back on a digest its link stopped meanwhile.

```php
$current = $preferences->settingsFor($member->id);
$preferences->save($member->id, new RecipientSettings($current->digest, $current->quietHours, $optOuts, $current->locale));
```

`forget()` erases everything the recipient chose: their digest, but also the channels they turned off, their quiet hours
and their locale. The defaults apply again.

## The port

`NotificationPreferences::settingsFor(string $recipient): RecipientSettings` is read as each notification is
delivered and as each digest is sent. An application that keeps its members' settings elsewhere — a settings package,
a profile table — implements it and names it under `preferences`; an implementation answers fast, from a cache if it
must.
