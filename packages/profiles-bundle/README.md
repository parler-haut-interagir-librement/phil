# phil/profiles-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/profiles-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/profiles-bundle)

**Member profile pages in Symfony: each part shown to the audience its member picks, declared fields, an opt-in
directory, links verified by rel="me".**

phil/profiles-bundle is a Symfony bundle for a member's public page: the name they go by, their pronouns, a bio, their
links and the fields the application offers — a city, a website, a level. The member decides who sees each part; the
page shows a viewer only what admits them.

- **An audience per part**: the page, the pronouns, the bio, the links and each field have their own — `public`,
  `members` or `only_me`. A part is shown when both the page and the part admit the viewer, so a member hides the page
  from visitors who are not signed in by setting it to `members`.
- **Moderators see the page, not the private parts**: a moderator opens a page whatever its audience, and never reads a
  part its member keeps to themselves.
- **A profile kept from the members its owner blocks**: with `phil/user-blocks`, a block keeps the profile from the
  member blocked, who reads it as no profile at all; a mute or an ignore keeps nothing.
- **Fields the application declares**: a line, a text, a web address or a choice, each with its bound and the audience
  a value gets by default. An address is read by `phil/url` and kept in its canonical form.
- **A directory the member opts into**: off until they turn it on, sorted by name, filtered only on the fields the
  application makes filterable and only through values the viewer may see. Nothing in it sorts by last visit or by
  reputation.
- **Pronouns in a part of their own**, never mixed into the name.
- **Links verified by `rel="me"`**: a link is marked verified when its page links back to the profile's page, read as a
  browser parses HTML; the fetches go through Symfony's HTTP client kept off private networks.
- **schema.org `Person` for a public page only**: the name, the page's address, the public bio and the public links
  found to link back.
- **The names a member went by, for the moderators**: a rename keeps the name left, up to a bound, read by a moderator
  only.
- **Export and erasure**: `export()` gives the profile, its fields and its history of names, `erase()` removes them;
  both join the requests of `phil/privacy-bundle` when it is installed.
- **Events with identifiers only**, PSR-14, and services that keep nothing between requests.

## Status

| Part | State |
|---|---|
| Profiles, the parts and their audiences, the page audience | Implemented and tested |
| Fields declared by the application: line, text, address, choice | Implemented and tested |
| The page as a viewer sees it, the directory and its filters | Implemented and tested |
| Blocks of `phil/user-blocks`, or the application's own access rule | Implemented and tested |
| Link verification by `rel="me"`, schema.org `Person` | Implemented and tested |
| History of names for the moderators, export and erasure | Implemented and tested |
| Doctrine and memory stores, PSR-14 events | Implemented and tested |
| Twig templates of the page and the directory, in English and French | Implemented and tested |
| Avatars, a profile card on hover | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Profiles](doc/profiles.md) | Audiences, the parts, the fields, the page, the directory, the history of names, erasure. |
| [Link verification](doc/link-verification.md) | How a link is verified by `rel="me"`, its bounds and where to run it. |
| [Templates](doc/templates.md) | The Twig templates of the page and the directory, their variables and blocks. |
| [Extension points](doc/extension-points.md) | The services to replace and the events. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that uses profiles. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```php
// config/bundles.php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_profiles.yaml
phil_profiles:
    fields:
        city: { type: line, max_length: 80, filterable: true }
        website: { type: url, default_audience: public }
    user_blocks: Phil\UserBlocks\UserBlocks
```

```php
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

$profiles->create('member-17', 'Ana Lopes', Audience::Public);
$profiles->changePronouns('member-17', 'she/her', Audience::Public);
$profiles->changeField('member-17', 'city', 'Laval');            // members only, by default
$profiles->list('member-17', true);                              // in the directory

$view = $pages->view('member-17', Viewer::visitor());            // the name, the pronouns, no city
$found = $pages->directory(Viewer::member('member-42'), ['city' => 'laval']);
```

## Requirements

PHP 8.5 or later with `ext-dom` and `ext-mbstring`, Symfony 8.2.2 or later, and Doctrine ORM 3.8 or later for the
Doctrine store.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
