# phil/forum-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/forum-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/forum-bundle)

**Run community forums where threads stay findable: nested sections, link or text threads, Hot sort, slow mode,
timers, newcomer limits, merges and splits.**

phil/forum-bundle brings forums into a Symfony application. Forums form a **tree** of up to eight levels; the
moderators of a forum moderate the forums under it. A **thread** holds a link, a text or both, with tags its forum
offers; its **replies** keep the post they answer, so that a conversation can be shown nested or flat. Members vote
for threads and replies, never against; a forum lists its threads by latest activity, newest, most votes or **Hot** —
the votes decayed by age, through `phil/ranking` — and a thread's replies by date or by the lower bound of Wilson on
their votes.

Moderators pin, close and open, archive, move, hide and show threads, set a **slow mode** on a forum or a thread, and
set a **timer** that closes, opens, archives or unpins a thread later. They **merge** a thread into another and
**split** replies off into a new thread: every post keeps its identifier, its votes and the post it answers, so that
old addresses still lead to it. A forum archives its threads after the days without activity it sets.

**New accounts** start fewer threads and replies a day and post no links until the application says otherwise —
through `phil/trust-levels` or its own service. With `phil/user-blocks`, a member who blocks another takes no reply
from them. With `phil/moderation-bundle`, the reports on threads and replies go to its queue and its decisions hide,
show or delete them.

A **read mark** per member and thread tells what is new since the last visit, without tracking each post. Every change
is dispatched as a PSR-14 event carrying identifiers only. Every service holds no state between requests and runs in a
worker.

## Status

| Part | State |
|---|---|
| `PhilForumBundle` and its configuration `phil_forum` | Implemented and tested |
| The forum tree, its tags, slow mode and archiving delay | Implemented and tested |
| Threads holding a link, a text or both; replies keeping the post they answer | Implemented and tested |
| Votes, the sorts Latest, New, Top and Hot, replies sorted by date or by votes | Implemented and tested |
| Moderation: pin, close, open, archive, move, hide, show, slow mode, timers | Implemented and tested |
| Merges and splits that keep identifiers, votes and answers | Implemented and tested |
| Read marks: unread threads, unread count, first unread reply | Implemented and tested |
| Limits of new accounts, by trust level or by the application's service | Implemented and tested |
| Replies refused between members who block each other, through phil/user-blocks | Implemented and tested |
| The targets `forum.thread` and `forum.post` of phil/moderation-bundle | Implemented and tested |
| The Doctrine ORM store, and a memory store for tests | Implemented and tested |
| The command `phil:forum:maintain`: timers, archiving, Hot keys, merged threads | Implemented and tested |
| Forgetting an erased member | Implemented and tested |
| Threads mirrored to a chat channel | Not written |
| Drafts kept on the server through phil/forms-autosave-bundle | Not written |
| Twig templates of the threads of a forum and of a thread, in English and French | Implemented and tested |
| Controllers and forms | Not written: the application renders the templates from its own controllers |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the optional packages, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Using the forums](doc/forums.md) | Forums, threads, replies, votes, pages, read marks, moderation, merges and splits, timers, new accounts, events, erasure. |
| [Templates](doc/templates.md) | The Twig templates of the threads of a forum and of a thread, their variables and blocks. |
| [Extension points](doc/extension-points.md) | The services to replace, the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that uses the forums. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/forum-bundle
```

```php
// config/bundles.php
Phil\ForumBundle\PhilForumBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_forum.yaml
phil_forum:
    moderators: ['member-1']
    forum_moderators:
        course: ['tutor-7']
```

```php
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Enum\ThreadSort;

$forums->create('course', 'Course');
$forums->create('course/week-1', 'Week 1', parent: 'course');

$thread = $threads->start('member-9', 'course/week-1', 'Question on exercise 3', link: null, body: 'Why does…');
$reply = $replies->reply($thread->id(), 'tutor-7', 'Look at the second hint.');

$hot = $pages->threads('course/week-1', ThreadSort::Hot, viewer: 'member-9');
$page = $pages->page($thread->id(), viewer: 'member-9');
```

## Requirements

PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine ORM 3.8 or later. phil/trust-levels,
phil/user-blocks, phil/moderation-bundle and symfony/console are optional: each part is wired when it is named in the
configuration or its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
