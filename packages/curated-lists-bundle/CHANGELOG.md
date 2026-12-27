# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/curated-lists-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- The page of a member's lists shows the invitations made to them, with the title, the description and the owner of each
  list, and takes their answer.
- The page of a list shows its owner the members who have not answered, and lets them withdraw an invitation.
- The export of personal data gives the lists the member is invited to, `invitations`.

### Changed

- **Break.** The member an owner names becomes a collaborator once they accept, no longer at once. The bundle requires
  `phil/curated-lists` 0.3, whose table of collaborators gains a column: a migration goes with the upgrade, which
  [UPGRADE.md](UPGRADE.md) describes.

## 0.1.0-alpha - 2026-12-26

### Added

- `PhilCuratedListsBundle` and its configuration `phil_curated_lists`: the store, the connection and the table, the
  contribution policy, the presenter of the exports, the export and the erasure of the privacy requests; a wrong value
  stops the build of the container.
- `CuratedLists` of `phil/curated-lists` as a public service, on the configured store, the Symfony clock and the event
  dispatcher; `CuratedListsStoreInterface` as a public alias, of the library's `DbalCuratedListsStore` or of
  `InMemoryCuratedListsStore`.
- `CuratedListsSchemaListener`: the four tables of the store join the schema the ORM generates for their connection,
  so that a migration creates them.
- Contribution policies of the open lists: `curators_only` by default, `any_member`, and `trust_privilege`
  (`TrustPrivilegePolicy`, the members whose trust level opens a privilege of `phil/trust-levels`);
  `RequirementsPass` stops the build when the trust levels are missing.
- `MarkdownExport` and `OpmlExport` as public services on the application's `ItemPresenterInterface`.
- `CuratedListsPrivacy`: the member's lists with their entries, their contributions to others' lists, without a note
  someone else wrote, and the lists they curate as a collaborator in the export; the erasure deletes the lists, the
  place among collaborators and every entry the member added, and empties the notes they wrote on the entries of others.
- The pages, off by default: the member's lists, a list with its entries and its collaborators, an entry with its note
  and its place, "Add to a list" and "In these lists" from an item, a list as a Markdown or OPML attachment; names and
  profiles through `MemberDirectoryInterface`, collaborators found through `MemberFinderInterface`; texts in English
  and in French.
- The Twig functions `curated_lists_containing()`, the lists that hold an item, and `curated_lists_public_of()`, the
  public lists of a member.
- The Flex recipe, the documentation (installation and tables, configuration, pages, extension points, testing, reference)
  and its French mirror.
