# phil/wiki-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/wiki-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/wiki-bundle)

**Let a community write together: revisions compared word by word, [[ ]] links, backlinks, categories, a free tree, page
protection, Twig pages.**

phil/wiki-bundle gives a Symfony application a wiki. Members create pages in a wiki the application names — a course,
a group, a space — and every save keeps the whole page as a new revision. Two revisions compare block by block, then
word by word, through `phil/text-diff`. An edit names the revision it was made on: when someone saved in between, the
edit is refused instead of overwriting their work. Pages link to each other with `[[Title]]`, `[[Title|label]]` or
`[[Title#anchor]]`; the links are indexed at each save, so a page lists the pages that link to it, and the wiki lists
the titles linked to that no page holds yet and the pages nobody links to. Renaming a page leaves its former address
redirecting to it. Pages are filed under categories, sit in a free tree with optional level names (a book, a chapter, a
page), and can be protected. The titles of the other pages can be linked in a page's text on demand, proposal by
proposal or all at once.

It is for any Symfony application where people keep shared knowledge: course notes written by a class, the handbook
of a team, the lore of a game, the documentation of a club. The application says who reads, writes, moves and
protects, through one policy; the bundle keeps the pages, checks every value, and dispatches events that carry
identifiers only.

It is a Symfony bundle on Doctrine ORM, `phil/ujo` for the content — UJO (Universal JSON Output) documents — and
`phil/text-diff` for the comparisons. With `phil/edit-lock-bundle`, several people edit one page at once, one writer
per block, and each block saved under its lease is written into the page. Every listing is bounded, every input is
checked where it enters, and the services hold no state between requests.

## Status

| Part | State |
|---|---|
| `Pages`: create, edit on a named revision, autosave, restore, erase one older revision (Law 25), rename with redirect, move with the subtree, protect, categorize, delete | Implemented and tested |
| `WikiPages`: open by slug, title or former slug, ancestors, children, backlinks, recent changes, categories, orphans, wanted pages, suggestions for a mistyped title | Implemented and tested |
| `Revisions`: history and comparisons by `phil/text-diff`, as changes or HTML | Implemented and tested |
| `TitleLinker`, `WikiLinkRenderer`: titles linked on demand, `[[ ]]` links rendered as anchors | Implemented and tested, fuzzed |
| `DoctrineWikiRepository`, `InMemoryWikiRepository` | Implemented and tested, on SQLite |
| `WikiBlockStore`: the block store of `phil/edit-lock-bundle` | Implemented and tested |
| `ProtectedWikiPolicy`: the protections of `phil/page-protection` by gesture, level, reason and end, before the policy | Implemented and tested |
| Twig templates of a page, its history and a comparison, in English and French | Implemented and tested |
| Controllers, the block of inclusion of one page in another, the drag-and-drop screen of the tree | Not part of the bundle yet: the application renders the templates from its own controllers |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, enabling the bundle, the tables. |
| [Upgrade](UPGRADE.md) | What changes from one minor version to the next, and what to do. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Pages and revisions](doc/pages-and-revisions.md) | Creating, editing, conflicts, autosaves, restoring, renaming, the tree, protection, categories, deletion. |
| [Links](doc/links.md) | The `[[ ]]` syntax, backlinks, wanted pages, orphans, suggestions, linking titles, rendering. |
| [Collaborative editing](doc/collaborative-editing.md) | The block store of `phil/edit-lock-bundle`. |
| [Page protection](doc/page-protection.md) | The protections of `phil/page-protection` before the policy: gestures, subjects, members. |
| [Templates](doc/templates.md) | The Twig templates of a page, its history and a comparison, their variables and blocks. |
| [Extension points](doc/extension-points.md) | The policy, the addresses, the events, and what the application replaces. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target and its benchmark. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\WikiBundle\PhilWikiBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    policy: App\Wiki\CoursePolicy
    routes:
        page: app_wiki_page
        create: app_wiki_create
```

```php
$page = $pages->create('course-12', $memberId, 'Linear algebra', $document);
$revision = $pages->edit($page->id(), $memberId, $newDocument, baseRevision: 1, baseFingerprint: $fingerprint, summary: 'Added an example');
$html = $renderer->render($ujo->toHtml($revision->content()), 'course-12');
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
