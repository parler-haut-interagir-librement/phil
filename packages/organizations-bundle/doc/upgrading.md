# Upgrading

## From 0.5 to 0.6

Someone a member removes no longer comes back on their own, by any invitation or by the verified domain: see
[Someone who comes back](members-and-roles.md#someone-who-comes-back).

- **A table.** `phil_organization_removal` keeps the removals. Create it before the new version runs: without it,
  removing a member, accepting an invitation, joining by the domain and erasing a member fail.
  `doctrine:migrations:diff` writes the migration with the ORM; without it, a migration calls
  `OrganizationTables::upgrade()`, which adds that table alone on a database of 0.5: see
  [Installation](installation.md#the-tables). The way back is `DROP TABLE phil_organization_removal`.
- **The removals of before.** They left no trace: those people can still come back, unless the open invitations are
  revoked.
- **A reason and a refusal more.** `InvitationNotUsable::$reason` may be `removed`, and `DomainJoinRefused` is thrown to
  someone removed.
- **Inviting someone removed.** A new invitation no longer lets them back in: someone who holds `members.manage` first
  calls `Members::liftRemoval()`, or adds them with `Members::add()`. Offer it where the application removes members.
- **Erasing personal data** deletes the trace of the removal too: close the account, or keep the refusal in the
  application.
- **A store of the application** adds `removal()`, `removals()`, `removalsOf()`, `saveRemoval()` and `deleteRemoval()`
  to its `OrganizationStore`.

## From 0.4 to 0.5

A store of the application adds two methods:

- **`OrganizationStore::addOrganization()`** inserts a new organization and never writes over one: `OrganizationExists`
  when its identifier is taken, `SlugTaken` when its slug is. The transaction it runs in stays usable after either.
- **`UnitStore::activeChildNamed()`**, which `Units::findOrCreate()` calls once the organization is locked: the first
  active unit by path that bears exactly the name directly under the parent.

A few answers change:

- `Organizations::create()` throws `OrganizationExists` when the identifier given is already an organization's; it wrote
  over that organization and made the caller its owner.
- `Teams::permissions()` gives none in an archived organization, nor to someone who is no longer a member of it.
- `MemberErasure::erase()` runs one transaction for each organization, then one for the invitations, instead of a single
  one. An erasure cut short is run again.
- When a listener throws, the other events of the change are still dispatched, then the first error is thrown.

With `phil/access-bundle` registered and `access.enabled` left to `null`, the organizations, teams and units now join its
model, and their memberships and roles are written as tuples: before, only `access.enabled: true` did it. So, unless the
option was already set:

- **The tuples of what is already there.** They are written as things change; the memberships from before the upgrade
  have none. `bin/console phil:organizations:sync-access --all` writes them; with the tuples partitioned by tenant, name
  the organizations of each tenant: see [Console](console.md#philorganizationssync-access). Until it has run, the owners
  and administrators of those organizations hold no relation on them.
- **The kinds.** An application that declared `organization`, `team` or `unit` in its own model contributor removes them,
  or names those of the bundle otherwise with `access.organization_kind`, `access.team_kind` and `access.unit_kind`;
  otherwise the container stops.
- **To change nothing**, set `access.enabled: false`.

With the option already set, run the command too: a removal whose tuples failed to be written left the member's rights in
place, and nothing took them away since. The tuples are now written in the transaction of the change, no longer by
listeners of its events: a change made outside any tenant is refused whole.

## From 0.2 to 0.3

0.3 publishes the units in the access model of `phil/access-bundle`, as the organizations and teams are. Nothing
changes without that bundle. With it:

- **A kind.** `unit` joins `organization` and `team` in the model. An application whose model already holds a kind
  named `unit` names the units otherwise with `access.unit_kind`, or leaves them out with `access.unit_kind: null`;
  otherwise the container stops. A unit role named `organization` or `parent` stops it too.
- **The tuples of the units already there.** The tuples are written as units and unit memberships change; the units
  created before the upgrade have none. A one-off script reads `UnitTree::units()` and `UnitTree::members()` of each
  organization and writes `unit:<id>#organization`, `unit:<id>#parent` and each unit role through the `RelationWriter`
  of `phil/access-bundle`, as [Integrations](integrations.md#philaccess-bundle) lists them.
- **A constructor.** `OrganizationRelations` takes the unit roles and the kind of the units after the kind of the
  teams; without unit roles, the units stay out of the model.

## From 0.1 to 0.2

0.2 adds the units of an organization. Nothing an application calls changes its meaning, but a few things change:

- **Two tables.** `phil_organization_unit` and `phil_organization_unit_member` join the six tables of 0.1. The recipe
  of 0.2 copies `migrations/Version20261120000000.php`, which creates them; without the recipe, a migration calls
  `OrganizationTables::upgrade()`, or `doctrine:migrations:diff` writes it with the ORM — see
  [Installation](installation.md#the-tables). `down()` drops the two tables.
- **A built-in permission.** `units.manage` joins `Permission::BUILT_IN`: owners and admins hold it, and with it every
  unit permission in every unit. An application that lists the permissions of `admin`, or keeps a copy of
  `BUILT_IN`, sees one more.
- **A store of the application's own.** A service named in `store` that implements `OrganizationStore` only keeps
  working, without units: the units, `UnitTree`, `UnitAccess` and their pages are left out. To keep units it implements
  `UnitStore` as well, on the same transactions, and its `deleteMembership()` deletes the member's unit memberships of
  that organization.
- **Constructors.** `Members`, `MemberErasure` and `OrganizationsPrivacy` take an optional `UnitStore` last, and
  `OrganizationVoter` an optional `UnitAccess`; an application that builds them by hand passes them to announce and
  export unit memberships, and to vote on units.
- **The routes of the pages.** The recipe of 0.2 imports `config/routes/units.php` under `/admin/organizations`. An
  application that draws its own screens deletes `config/routes/phil_organizations.yaml`; the pages also need the
  recipes `Badge`, `Button`, `Input`, `Select`, `Table` and `Tree` of the kit.
- **The CSRF token.** The bundle declares `phil_organizations_units` among the stateless token identifiers of
  FrameworkBundle.
