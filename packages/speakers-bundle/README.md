# phil/speakers-bundle

**Speakers of your events in Symfony, without an account: one profile for every event, availability,
a personal space, slides, feedback and messages.**

phil/speakers-bundle is a Symfony bundle for the people who speak at an event. The organisers manage them, with or
without an account: a speaker is one profile, kept from one event to the next, with a biography that may differ at one
event only.

Each speaker gets a **personal link** to their own space, without a password. There they change their profile, say when
they are available, edit the title and the description of their talks, add their slides, read what the attendees
thought and write to them. The bundle finds the times **every speaker of a talk** is available, their other talks taken
out, and lists the talks placed at a time that does not suit someone.

The pages work without JavaScript, in English and in French, on the layout and the recipes of `phil/ux-kit-bundle`.
Everything a speaker or an attendee writes is plain text, escaped by Twig: no template of the bundle uses `|raw`.

## Status

| Part | State |
|---|---|
| Speakers without an account, one profile for every event, a biography for one event | Implemented and tested |
| Availability in the time zone of the event, common times, schedule conflicts | Implemented and tested |
| Personal links on `phil/access-links`, sent by mail | Implemented and tested |
| The speaker's space: profile, availability, talks, slides, feedback, attendees, note of the room | Implemented and tested |
| Slides by address or by file: PDF, PowerPoint, OpenDocument | Implemented and tested |
| A lost link asked for again by the speaker, without telling whether the address is known | Implemented and tested |
| Rate limits of the public forms, always on and adjustable | Implemented and tested |
| The Flex recipe: the bundle, its configuration for one server, its routes, its keys | Implemented and tested |
| Feedback from 1 to 5 with a comment, anonymous unless signed | Implemented and tested |
| Messages of a speaker to the attendees, one mail each | Implemented and tested |
| Public page of a speaker with their talks at every event | Implemented and tested |
| Export and erasure with `phil/privacy-bundle` | Implemented and tested |
| The public profile of a member, from `phil/profiles-bundle` | Implemented and tested |
| A photo of the speaker | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables and the routes. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Speakers](doc/speakers.md) | Profiles, events, talks, availability, the public page. |
| [The speaker's space](doc/space.md) | Links, what a speaker changes and until when, slides, messages. |
| [Feedback](doc/feedback.md) | Who gives it, when, and what stays anonymous. |
| [Extension points](doc/extension-points.md) | The ports, the events, the templates. |
| [Testing](doc/testing.md) | What the tests cover, and the servers they read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\SpeakersBundle\PhilSpeakersBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    links:
        keys: ['%env(SPEAKERS_LINK_KEY)%']
        page: 'https://example.org/speakers/space'
    feedback:
        key: '%env(SPEAKERS_FEEDBACK_KEY)%'
```

```php
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

$zone = new DateTimeZone('America/Toronto');
$events->save('spring-2027', 'Spring Days 2027', 'America/Toronto', new DateTimeImmutable('2027-04-10 09:00', $zone), new DateTimeImmutable('2027-04-11 18:00', $zone));

$ana = $speakers->reuseOrCreate(new SpeakerProfile('Ana Lopes', 'she/her'), 'ana@example.org');
$events->invite('spring-2027', $ana->id);
$talk = $talks->create('spring-2027', 'Maps drawn by hand', speakers: [$ana->id]);

$links->send('spring-2027', $ana->id); // a mail with her personal link
```

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-zip`, Symfony 8.2 or later, and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
