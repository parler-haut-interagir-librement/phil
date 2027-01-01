# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/spaces-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles. Until the package is launched
publicly, split to its public repository, this file keeps one "Added" section that describes the current state.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- The development requirements accept `phil/groups-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.1.0-alpha - 2026-12-29

### Added

- `phil/spaces` wired in Symfony: `Spaces` and the registry of the modules, declared in the configuration or as tagged
  `ModuleDefinition` services.
- What each space chose in Doctrine, in the table `phil_spaces_space`; of two concurrent changes, the second is refused.
  A space is read once per request.
- `SpaceKindInterface`, by which the application says which spaces exist and who holds which role there.
- The permissions of the modules with `is_granted('forum.post', space)`, and `SpaceAccess` for another person than the
  one signed in.
- Pages that work without a script, for those who manage a space: turn modules on and off, set them, choose the roles
  that hold their permissions, order the tabs. The change of someone who saw an older state is refused. They extend the
  layout of `phil/ux-kit-bundle`.
- The Twig functions `space_ref()` and `space_view()`, and the template of the tabs.
- The Flex recipe, the pages in English and French, the documentation in `doc/` and its French mirror.
