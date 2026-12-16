# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep a profile from some viewers | Implement `Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface` — `hides($owner, $viewer)` — and name the service in `access`. The owner and the moderators are never asked about. |
| Keep profiles from the members their owners block | Name a `Phil\UserBlocks\UserBlocks` service in `user_blocks`. |
| Check the links another way | Implement `Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface` and name the service in `link_verification.checker`. |
| Keep profiles elsewhere than Doctrine | Alias `Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface` to your own service; its `markVerified()` reads and writes the profile in one atomic step. |
| React to a change | Listen to `ProfileCreated`, `ProfileUpdated`, `DisplayNameChanged` or `ProfileErased`; each carries the member's identifier only, so a listener reads the rest from the services. |
| Render the page and the directory | Render `@PhilProfiles/profile.html.twig` and `directory.html.twig` from your controllers, see [Templates](templates.md), or read `ProfilePages::view()`, `directory()` and `personJsonLd()` in your own templates. |

The names of the audiences and of the field types are part of the behaviour the CHANGELOG reports.
