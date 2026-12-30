# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/organizations-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.1-alpha.

### Security

- `UnitAccess::can()`, `hasRole()` and `permissions()` read again a `Unit` they are given: one kept in memory while it
  was moved or archived was judged by its former place, and could still grant the roles held above it there. An
  identifier was already read each time, and so was the subject of the voter.

### Fixed

- The documentation installs the recipes of the kit one at a time, and says that `symfony/http-client` is needed: its
  command named several at once, which `ux:install` refuses.

## 0.6.0-alpha - 2026-12-29

### Added

- `Members::removals()` lists those removed who may not come back on their own, and `Members::liftRemoval()` lets a
  member who manages members allow it again; `RemovalLifted` is dispatched. The export of personal data lists the
  removals of a person, and an erasure deletes them.

### Changed

- **Break.** Someone removed from an organization no longer comes back on their own: `Invitations::accept()` refuses every
  invitation, made before the removal or since, with the reason `removed` and a message of its own, and
  `DomainJoin::join()` refuses the domain of their address. Only `Members::liftRemoval()` or `Members::add()`, by someone
  who holds `members.manage`, lets them in. Someone who left by themselves is not concerned, nor a removal made before
  the upgrade, of which there is no trace.
- **Break.** The new table `phil_organization_removal` needs a migration before the new version runs: see
  [Upgrading](doc/upgrading.md#from-05-to-06).
- **Break.** `OrganizationStore` gains `removal()`, `removals()`, `removalsOf()`, `saveRemoval()` and `deleteRemoval()`,
  which a store of the application implements.
- The development requirements take `phil/access-bundle` 0.5, whose memberships by the month end differently, and no
  earlier version.

## 0.5.0-alpha - 2026-12-26

### Added

- `Units::findOrCreate()`: the active unit of a name under a parent, created when there is none. Two imports that name the
  same subcommittee at the same time get the same unit.
- `ActiveOrganization`: the organization a member acts in from one page to the next, and the role they chose for it, kept
  in the session. Their permissions are read again each time, and the choice is forgotten once they left the organization
  or lost the role. `is_granted('organization:billing.pay')`, without a subject, asks about it.
- `OrganizationAccess::permissions()` takes a role, to give the permissions of that role only.
- `phil:organizations:sync-access` brings the tuples of `phil/access-bundle` back to the memberships: it gives the rights
  that are missing and takes away those left after a departure. Run it once after the upgrade.
- The export of personal data gives the uses an invitation allows and when it was revoked: two invitations could not be
  told apart.

### Changed

- Accepts `phil/access-links` 0.3, the minor version its main branch opens, as well as 0.2.
- **Break.** `UnitStore` gains `activeChildNamed()`, which a store of the application implements.
- **Break.** `OrganizationStore` gains `addOrganization()`, which adds an organization and never writes over one.
- **Break.** The tuples of `phil/access-bundle` are written in the transaction of the change, by the port
  `AccessPublisher`, no longer by listeners: a change whose tuples cannot be written, made outside any tenant for one, is
  refused whole.
- `MemberErasure::erase()` runs one transaction for each organization, then one for the invitations.
- When a listener throws, the other events of the change are still dispatched, then the first error is thrown.
- The development requirements take `phil/access-bundle` 0.4 and `phil/resource-permissions` 0.3, the minor versions
  released with it, and no earlier ones.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- With `access.enabled` left to `null`, the memberships and roles are published to `phil/access-bundle` whatever the
  order the two bundles are registered in: nothing was, and the owner and the administrators of an organization held no
  relation on it. The organizations already there need the new command: see [Upgrading](doc/upgrading.md#from-04-to-05).
- `access.enabled: true` without `phil/access-bundle` stops the container with a message that names the option.

### Security

- On MySQL and MariaDB, a change of a team or a unit that waited for another one decided on the state before it: someone
  removed meanwhile joined the team or the unit all the same, two moves could make a cycle that broke the tree, and a unit
  archived meanwhile was renamed and restored. The organization is now locked before anything is read.
- With `phil/access-bundle`, a removal could be committed while the member's rights stayed in the access model for good:
  made outside any tenant, for a member of two tenants, for a role that left the configuration, or when a listener
  failed. The two now change together, and an erasure takes the rights away in every tenant. Run
  `phil:organizations:sync-access` to take away those already left behind.
- `Organizations::create()` refuses with `OrganizationExists` an identifier that is taken: it wrote over the organization
  and made the caller its owner. Only an application that gives the identifier itself was concerned.
- `Teams::permissions()` gives nothing in an archived organization, and neither it nor `UnitAccess::hasRole()`, nor
  `is_granted('unit_role:…')`, answers for someone who is no longer a member of the organization.
- An erasure also deletes the team and unit memberships left without a membership of the organization.
- Refuses `phil/reporting-bundle` before 0.4.5-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.4.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The buttons that remove a member and archive a unit take the variant `danger` of the new `Button` of
  `phil/ux-kit-bundle`, instead of `destructive`.

### Fixed

- An invitation expires, and an old one is erased, after the time set around a change of time, when the clock runs in a
  timezone that has one: it was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.4-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Refuses `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` before 8.2.2
  when installed: the package runs them when the application has them, and the security releases of Symfony of
  2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.

## 0.3.3-alpha - 2026-12-16

### Changed

- The development requirements take `phil/access-bundle` 0.3, the minor version published on 2026-12-15, and no earlier
  one.
- The development requirements take `phil/privacy-bundle` 0.6 and `phil/reporting-bundle` 0.4, the minor versions
  published on 2026-12-11, and no earlier ones.

### Security

- The unit pages no longer tell whether an organization or a unit exists. The organization or the unit was looked up
  before the user signed in was known, and a non-member was refused with a `403`: a guest received a `404` for an
  unknown identifier and a `403` for a real one, and a signed-in stranger a `404` or a `403` likewise. The member is now
  identified first, so a guest is refused the same way for any identifier, and an organization or a unit of which the
  user is not a member answers a `404` exactly as an unknown one, before the CSRF token of a form is read.
- Requires `phil/access-links` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

## 0.3.1-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/reporting-bundle` 0.3, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.

### Security

- Requires `phil/access-links` 0.2.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-11-26

The units in the access model of `phil/access-bundle`, their roles holding below them as they do in `UnitAccess`. A
minor version and not a patch: with that bundle, a kind `unit` joins the model, and a model that already holds one
names the units otherwise. See [Upgrading](doc/upgrading.md#from-02-to-03).

### Added

- The kind `unit` in the access model of `OrganizationRelations` — `organization` and `parent` relations, one relation
  per unit role given to members or held through the parent —, and the tuples `MembershipTuples` writes when a unit is
  created or moves and when its members join, change roles or leave it.
- The configuration `access.unit_kind`, `unit` by default, `null` to leave the units out of the access model, as a
  store that keeps no units does.
- `ReportingUnitDirectory`, the `UnitDirectory` of phil/reporting-bundle when it is installed: its training reports
  name each unit and place it under its parent, archived units included; left out with the units of a store that keeps
  none.

### Changed

- `OrganizationRelations` takes the unit roles and the kind of the units after the kind of the teams; a unit role
  named `organization` or `parent` stops the container when the units are in the access model.

- The development requirements accept `phil/privacy-bundle` 0.3, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `phil/access-links` 0.2,
  `symfony/service-contracts` 3.8), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.2.0-alpha - 2026-11-20

The units of an organization, in a tree whose roles hold below them. A minor version and
not a patch: two tables join the six of 0.1, `units.manage` joins the built-in permissions of owners and admins, and a
store of the application's own implements `UnitStore` to keep units. Run the migration the recipe copies, or one that
calls `OrganizationTables::upgrade()`. See [Upgrading](doc/upgrading.md#from-01-to-02).

### Added

- `Domain\Model\Unit`, `UnitMembership`, `Domain\ValueObject\UnitId` and `UnitPath`: units of an organization in a
  tree, sixteen levels deep at most, ten thousand per organization at most, their path the identifiers of their
  ancestors and their own, the bound of their descendants one range of an index; their members with unit roles.
- `Application\Units`: create, rename, move with every unit below — a move under the unit itself or below it refused
  by `UnitCycle` —, archive and restore with the units below — `UnitArchived` for an archived unit —; add members,
  change their unit roles, remove them, a member leaving; one unit per member of an organization with
  `units.single_membership`; each change locking its organization. `UnknownUnit`, and `AlreadyMember::ofUnit()`,
  `ofAnotherUnit()` and `NotAMember::ofUnit()`.
- `RoleCatalog::unit()`, the unit roles — `manager` and `member` built in, others from `unit_roles` —;
  `Permission::UNITS` (`units.manage`, held by owners and admins) and `Permission::UNIT_MANAGE` (`unit.manage`).
- `Application\UnitAccess`: the permissions and roles of a member in a unit, those granted above it included, every
  unit permission for `units.manage`, nothing in an archived unit or organization.
- `Application\UnitTree`: the questions of other modules — a unit, the roots, children, ancestors and descendants,
  whether a unit is below another, its members and the members below it, the units of a member and those above them.
- `Application\Contract\UnitStore`, implemented by `DbalOrganizationStore` and `InMemoryOrganizationStore`; the tables
  `phil_organization_unit` and `phil_organization_unit_member`; `OrganizationTables::upgrade()` and `downgrade()` for a
  migration; a member who leaves an organization leaves its units.
- The events `UnitCreated`, `UnitRenamed`, `UnitMoved`, `UnitArchived`, `UnitRestored`, `UnitMemberAdded`,
  `UnitMemberRolesChanged` and `UnitMemberRemoved`, identifiers and role names only; `UnitMemberRemoved` when a member
  leaves the organization or is erased.
- `unit:<permission>` and `unit_role:<role>` in `OrganizationVoter`.
- `Infrastructure\Http\UnitAdminController`, its routes `config/routes/units.php` and templates: the tree of an
  organization and the page of a unit, on the recipes `Badge`, `Button`, `Input`, `NativeSelect`, `Table` and `Tree` of
  the PHIL UX kit, with the stateless CSRF token `phil_organizations_units`; the translation domain
  `phil_organizations` in English and French; `KitComponents`, `OrganizationsExtension` and `KitSubdirectoryPass`;
  `UnitServicesPass`, which leaves the units out of a store that keeps none and the pages out of an application
  without Twig.
- The configuration `unit_roles` and `units` — `single_membership`, `layout`, `kit_subdirectory`.
- The unit memberships in the export and erasure of `OrganizationsPrivacy`.
- The Flex recipe `recipe/0.2`, with the routes of the pages and the migration of the tables of the units.
- The benchmark of the tree of units, and the comparison of materialized paths with a closure table on MySQL and
  PostgreSQL in `doc/units.md`; `doc/role-inheritance.md` and `doc/upgrading.md`.

## 0.1.0-alpha - 2026-11-18

### Added

- `Domain\ValueObject\Identifier`, `OrganizationId`, `TeamId`, `InvitationId` and `MemberId`: identifiers of 1 to 128
  ASCII letters, digits, `_`, `.` or `-`, never an email address, UUIDs version 7 when the bundle creates them; a member
  named by the opaque subject identifier of any user provider. `Roles`, one to sixteen role names sorted without
  repeats; `OrganizationName`; `EmailDomain`, a verified domain in lowercase ASCII; `Moment`, to the second in UTC;
  `InvalidOrganization` and `OrganizationsException`.
- `Domain\Model\Organization` — name, slug, active or archived, verified domain —, `Membership`, `Team`,
  `TeamMembership` and `Invitation` — roles, uses allowed and made, expiry, creator, revocation, its state at a
  moment —; the statuses `OrganizationStatus`, `JoinMethod`, `LeaveReason` and `InvitationState`.
- The events of `Domain\Event`, identifiers and role names only: organizations created, renamed, archived, restored,
  their domain changed, left without an owner; members joined, their roles changed, left; teams created and deleted,
  their members added, changed and removed; invitations created, accepted and revoked; `ActedOnBehalf`.
- `Application\RoleCatalog`: `owner`, `admin` and `member` built in, `maintainer` and `member` for teams, other roles and
  permissions from configuration, the owner holding every permission; `covers()`, the bound on what a member grants.
  `Application\Permission`, the built-in permissions. `Application\OrganizationAccess`: `can()`, `hasRole()`,
  `permissions()`, an archived organization read only.
- `Application\UnitOfWork` and `EventRecorder`: each change in one transaction of the store, its events dispatched
  through PSR-14 once committed and never after a rollback.
- `Application\Organizations`: create — its creator the first owner, the slug made by `phil/slug` and numbered when
  taken, or given and checked —, find by identifier or slug, list, rename, archive, restore, record a verified domain;
  `SlugText`.
- `Application\Members`: add, change roles, remove, leave, bounded by the actor's own permissions; the last owner never
  leaves, is removed or loses the owner role, each change locking its organization. `Application\OwnershipCheck`, the
  recommendation of at least two owners.
- `Application\Teams`: teams with their own roles, managed by the organization's team managers or the team's
  maintainers within their team roles; members of the organization only.
- `Application\Invitations`, `IssuedInvitation` and `InvitationPolicy`: invitations limited in time and uses carrying
  roles, their tokens those of `phil/access-links` kept only as an HMAC-SHA-256 under rotating keys, previewed,
  accepted with each use one conditional `UPDATE` whose row count is checked, refused with one message and a `reason`
  when unknown, expired, revoked, used up, of an archived organization or when their creator may no longer grant their
  roles; revoked, listed, purged.
- `Application\DomainJoin`: joining by an organization's verified email domain, off by default, with the configured
  roles and never `owner`; the address read for its domain only.
- `Application\OnBehalf` and `OnBehalfContext`: acting on behalf of an organization, the real author recorded by
  `ActedOnBehalf`, the context readable during the call and reset between requests.
- `Application\MemberErasure`: a member erased from every organization, the last owner too with
  `OrganizationLeftWithoutOwner`, their pending invitations revoked and their name forgotten on the others.
- `Application\Contract\OrganizationStore` and `MemberOfUser`; the exceptions of `Application\Exception`.
- `Infrastructure\Dbal\DbalOrganizationStore`, `OrganizationTables` and `DbalRows`: six tables on SQLite, MySQL,
  MariaDB and PostgreSQL, every identifier and key column in `ascii_bin` or the `C` collation, the organization read
  `FOR UPDATE` during a change, tested on MySQL 8.4 and PostgreSQL 17; `Infrastructure\Doctrine\OrganizationSchemaListener`
  for the schema of the ORM; `Infrastructure\Memory\InMemoryOrganizationStore`.
- `Infrastructure\Security\OrganizationVoter` — `organization:<permission>`, `organization_role:<role>` — and
  `UserIdentifierMember`.
- The commands `phil:organizations:list`, `show`, `check-owners` and `purge-invitations`.
- `Infrastructure\Privacy\OrganizationsPrivacy`, the exporter and eraser of `phil/privacy-bundle` when it is installed.
- `Infrastructure\Access\OrganizationRelations` and `MembershipTuples`: the kinds `organization` and `team` in the
  access model of `phil/access-bundle`, memberships and roles published as tuples in the partition of its scope.
- `PhilOrganizationsBundle` and its configuration `phil_organizations`; a Flex recipe.
- The benchmark of a permission check.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
