# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/access-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.1-alpha.

### Changed

- The development requirements accept `phil/tenancy-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Fixed

- `SubjectErasure` deletes what a person was given in every partition, or in none when a statement fails. A failure
  midway left the rights of the partitions that followed.

## 0.5.0-alpha - 2026-12-29

### Added

- `AccessGroup::endsAt()`: when a membership that starts at a given moment ends.

### Changed

- **Break.** The membership of a group whose `duration` counts months or years ends at the end of a shorter month, as the
  subscriptions of `phil/commerce-subscription-bundle` do: `P1M` from January 31 ends on February 28, or 29, no longer
  on March 3. `P1Y` from February 29 ends on February 28. The memberships already given keep their end.

## 0.4.0-alpha - 2026-12-26

### Added

- `Application\Contract\SubjectErasure` deletes what a person was given on some kinds of objects in every partition,
  without entering a tenant. `phil/organizations-bundle` 0.5 calls it when a member is erased.
- `Application\Contract\UserMember` says which member a user is, for `isGrantedForUser()`. The bundle's own current member
  implements it; the service of `phil_access.current_member` does so to answer for another user.

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_access.kit_subdirectory`, the class `KitComponents` and the method `kit()` of
  the two components are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and `phil_ux_kit()`
  in place of `this.kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.
- `AccessGroups::leave()`, `AccessGroups::members()` and `Sharing::unshare()` accept a group the configuration no longer
  declares, and so no longer refuse a misspelt one. `join()` and `share()` still do.
- The documentation says how a duration of a month ends after the 31st.

### Security

- Two simultaneous changes of the visibility, the owner or the space of an item no longer add up: a page set to
  `Everyone` and to `Admins` at once stayed public under a visibility that read `Admins`, and two transfers left a hidden
  second owner. The last change alone remains. A visibility also clears what one wrote in a space the item has left.
- `isGrantedForUser()` answers for the user it names, or for a visitor without one, instead of the signed-in member. A
  site with its own `CurrentMember` implements `UserMember` on it; every user named is refused until then.
- Requires `phil/resource-permissions` 0.3, its latest security release; earlier versions are no longer accepted.
- Refuses `phil/tenancy-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.3.3-alpha - 2026-12-22

### Changed

- The development requirements take `phil/tenancy-bundle` 0.3, the minor version published on 2026-12-18, and no earlier
  one.
- The banner of "view as this member" takes the new `Alert` of `phil/ux-kit-bundle` without a role: rendered with
  the page, it is read in its flow instead of being announced as `status`.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-15

### Added

- `Application\AuthZenEvaluation` answers an OpenID AuthZEN Authorization API 1.0 access evaluation request — subject,
  action, resource, context — with its `decision`, from the tuples; the `doc/checking.md` page maps the AuthZEN names to
  the bundle's own. Nothing that existed is renamed.

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).
- Requires `phil/resource-permissions` 0.2.1-alpha, released beside this version with its security fix (identifiers
  compared byte for byte); earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.2.2-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `symfony/ux-twig-component`
  3.8), and of each development requirement (`doctrine/orm` 3.8, `easycorp/easyadmin-bundle` 5.10, `phil/ux-kit` 0.5,
  `symfony/dom-crawler` 8.2).
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-rrpv-c5fp-ppxr, an autocomplete that used fields and pages the user may not see, and GHSA-jqfc-9phg-ghr7, crafted
  links that changed the target of the delete buttons and boolean toggles. EasyAdmin then checks the entity permission
  of an autocomplete with a `null` subject on the `new` page, which `AccessVoter` does not grant:
  [EasyAdmin](doc/easyadmin.md) shows the expression that keeps those fields.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-rrpv-c5fp-ppxr and
  GHSA-jqfc-9phg-ghr7: an application cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.2.1-alpha - 2026-11-18

Every tenant can be purged in one run.

### Added

- `phil:access:purge --all-tenants`: each tenant whose partition holds tuples entered in turn through the tenant
  context, purged and left, even when its purge fails; a report per tenant, and exit `1` when one failed. Refused
  when the tuples are not partitioned by tenant, with `--tenant`, or without a list of partitions.
  `Application\Contract\TuplePartitions`, the partitions that hold tuples, and `Infrastructure\Dbal\DbalTuplePartitions`,
  its default with the DBAL store.
- The documentation of purging every tenant.

### Changed

- The README says that organizations and their roles come from `phil/organizations-bundle`, now published.

## 0.2.0-alpha - 2026-11-17

"View as this member" stays within the admin's space and is read-only for the whole
application, and the tuples are partitioned by tenant. See [Upgrading from 0.1](doc/tenants.md#upgrading-from-01).

### Added

- The option `partition` — `auto`, `tenant` or `single` — and `Infrastructure\Tenancy\TenancyTupleScope`, the active
  tenant of `phil/tenancy-bundle` as the partition of the tuples, failing closed outside a tenant.
- `Infrastructure\Http\ViewAsGuard`, on `kernel.controller`: during a view, a request whose method is not safe is
  answered with 403 and logged; the attributes `#[AllowedDuringViewAs]` and `#[RefusedDuringViewAs]`; the option
  `view_as.read_only`, true by default.
- `ViewAs::refuseWhileViewing()`, for a change outside a controller.
- `ViewAsRefused::notAMemberOfTheSpace()` and `ViewAsRefused::readOnly()`.
- `Domain\Status\ViewAsEnd`, and `ViewAsStopped::$reason`.
- The documentation of tenants, of the boundary of "view as this member" and of the upgrade from 0.1.

### Changed

- `ViewAs::start()` refuses a member who is not a member of the space the admin administers, and logs the refusal by
  identifiers.
- `ViewAs::member()` ends a view whose admin is no longer an admin of the space or no longer signed in, or whose member
  left the space: it removes the member from the session, logs the end and dispatches `ViewAsStopped` with its reason.
- `phil:access:purge` purges the tuples of the command's tenant, and fails without one when the tuples are partitioned.
- The bundle requires `phil/resource-permissions` `^0.2@dev`.

### Security

- An admin of one space, or of one tenant, can no longer view the site as a member of another.
- A view masked after the admin lost the right is no longer brought back when the right comes back.
- During a view, the admin's own roles and the voters of the application no longer let a change through unnoticed:
  the guard refuses it.

## 0.1.0-alpha - 2026-11-13

### Added

- The access model on `phil/resource-permissions`: spaces with admins and members, access groups, and per item kind an
  owner, a space, a visibility marker and one relation per sharing level, each including the next; extended by
  services tagged `phil_access.model_contributor`.
- `MemberId`: a member by a stable identifier, refusing an email address; `TokenCurrentMember` reads it from the
  security token, `NoCurrentMember` without SecurityBundle, `CurrentMember` for the application's own.
- `Items`: owner, space and visibility — everyone, members, admins, owner, private by default —, transfer and forget;
  `Visibility::linking()` for the narrowest of two.
- `Sharing`: shares with members and access groups at a sharing level, ending on their own at a given second; the list
  of an item's shares.
- `AccessGroups`: declared groups, their entry points — purchase, invitation, bulk, automation, default —, memberships
  that end on their own after the group's duration, `MemberJoinedGroup` and `MemberLeftGroup`.
- `Spaces`: the members and admins of the site's space or of another, members or groups.
- `ViewAs`: "view as this member" for admins, read-only, kept in the session, logged and dispatched as `ViewAsStarted`
  and `ViewAsStopped`; `ViewAsController` and its routes, behind a stateless CSRF token, going back to a configured path.
- `ItemAccess`: checks, explanations and listings for the request's subject, refusing and logging past the budget.
- `AccessVoter` for `access.<level>` and `access.view_as`; `EasyAdminAccessVoter` for `EA_ACCESS_ENTITY` and
  `EA_EXECUTE_ACTION`, with the levels of EasyAdmin's actions configurable.
- The Twig functions `access_can`, `access_visibility` and `access_viewing_as`; the components
  `PhilAccess:ViewAsBanner` and `PhilAccess:AccessSummary`, drawn with the recipes of the PHIL UX kit, in English and
  French.
- The configuration `phil_access`: store, connection, table, space, item kinds, sharing levels, default visibility,
  groups, budget, current member, redirect of "view as", EasyAdmin actions, kit subdirectory.
- The command `phil:access:purge`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
