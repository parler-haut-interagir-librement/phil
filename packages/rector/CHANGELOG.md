# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/rector` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles. Until the package is launched
publicly, split to its public repository, this file keeps one "Added" section that describes the current state.

## 0.1.0-alpha - 2027-01-01

### Added

- `PhilSetList`: the sets of rules to pass to Rector. `COMPOSER_BASED` holds every package, and each rule runs only from the
  version it is for.
- The rules of `phil/ddd-bundle`: the names of the types moved to `phil/ddd`, and the attributes that replaced the
  interfaces of the handlers.
- The rules of `phil/commerce-consignment-bundle`, `phil/data-table-bundle`, `phil/doctrine-behaviours-bundle`,
  `phil/enums`, `phil/identity-provider-bundle`, `phil/paged-media` and `tilttek/exchange`.
- `MarkerInterfaceToAttributeRector`, configured with `MarkerInterface`, for the interfaces of an application too.
