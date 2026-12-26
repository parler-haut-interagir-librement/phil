# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Choose who contributes to an open list | Set `contribution.service` to a service implementing `Phil\CuratedLists\Contract\ContributionPolicyInterface`; it replaces the policy |
| Show an item in the exports and on the pages | Set `item_presenter` to a service implementing `Phil\CuratedLists\Contract\ItemPresenterInterface` |
| Name the members on the pages | Set `pages.directory` to a `MemberDirectoryInterface`: see [the pages](pages.md) |
| Find a collaborator by name | Set `pages.member_finder` to a `MemberFinderInterface`: see [the pages](pages.md) |
| Name the signed-in member | Set `pages.current_member` to a `CurrentMemberInterface` |
| Change a page | Override its template in `templates/bundles/PhilCuratedListsBundle/` |
| Keep the lists elsewhere | Alias `Phil\CuratedLists\Contract\CuratedListsStoreInterface` to your own store, and set `privacy: false`: the bundle answers phil/privacy-bundle for the Doctrine tables only, answer it for yours |
| React to a change | Listen to the events of phil/curated-lists (`ListCreated`, `EntryAdded`, …) on Symfony's event dispatcher; they carry identifiers only |
