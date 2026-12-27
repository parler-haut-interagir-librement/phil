# Integrations

## The voter

With `symfony/security-core`, `OrganizationVoter` votes on the permissions and the roles a member holds in an
organization, given as the `Organization`, its `OrganizationId` or the text of its identifier:

```php
$this->denyAccessUnlessGranted('organization:members.invite', $organization);
$this->denyAccessUnlessGranted('organization_role:owner', $organizationId);
```

```twig
{% if is_granted('organization:billing.pay', organization) %}…{% endif %}
```

A permission follows the roles of the catalogue and the read-only rule of an archived organization. Anyone who is not
signed in, not a member, or whose user is no member, is denied, and the vote gives its reason.

The same voter answers `unit:<permission>` and `unit_role:<role>` on a `Unit`, its `UnitId` or the text of its
identifier, the unit roles held above the unit included, as [Role inheritance](role-inheritance.md#the-voter) explains.

The voter asks `MemberOfUser` which member a signed-in user is. By default the user identifier is the member when it is
a stable identifier; an application whose users sign in by email address names its own:

```php
final readonly class AccountMember implements MemberOfUser
{
    public function memberId(UserInterface $user): ?MemberId
    {
        return $user instanceof Account ? MemberId::fromString($user->subject) : null;
    }
}
```

```yaml
phil_organizations:
    member_of_user: App\Security\AccountMember
```

## The active organization

A member of several organizations chooses the one they act in, and may choose one of their roles for it — someone who is
both treasurer and table leader works as the treasurer only. With `symfony/http-foundation`, `ActiveOrganization` keeps
that choice in the session:

```php
#[Route('/organizations/{id}/enter', methods: ['POST'])]
public function enter(string $id, Request $request, ActiveOrganization $active, MemberOfUser $members): Response
{
    $member = $members->memberId($this->getUser()) ?? throw $this->createAccessDeniedException();

    try {
        $active->choose(OrganizationId::fromString($id), $member, $request->request->get('role') ?: null);
    } catch (OrganizationsException) {
        throw $this->createNotFoundException();
    }

    return $this->redirectToRoute('dashboard');
}
```

`current($member)` gives the `ActiveContext`: the organization, the role chosen, and the roles and permissions that apply.
Without a subject, the voter asks about it:

```twig
{% if is_granted('organization:billing.pay') %}…{% endif %}
```

The session holds the choice only, never the rights:

- a role granted or taken away by someone else applies at the member's next request;
- once the member left, was removed or erased, or lost the role they chose, `current()` forgets the choice and gives
  `null`; the application asks them to choose again, and keeps what they were writing;
- a choice made by another member in the same session is forgotten;
- an archived organization stays active, read only.

The role chosen limits only what is asked about the active organization. A check that names an organization, as
`is_granted('organization:billing.pay', organization)` does, still counts every role the member holds in it.

Behind a stateless firewall there is no session: `current()` gives `null`, and `choose()` throws
`SessionNotFoundException`. An application that keeps the choice elsewhere aliases `ActiveChoiceStore` to its own service.

## `phil/privacy-bundle`

When `phil/privacy-bundle` is installed, `OrganizationsPrivacy` is its exporter and its eraser for the module
`organizations`, the data subject being the member identifier:

- the export lists the member's memberships — organization, name, roles, how and when they joined —, their removals,
  their team memberships and the invitations they created, with their uses and when each was revoked;
- the erasure removes their memberships and team memberships, revokes the invitations they created that could still be
  used, and forgets them as the creator of the others; the report says `deleted` for the memberships, the roles, the
  removals and the team memberships, `pseudonymised` for the invitations. Erasing twice changes nothing more.

A right of the person is never refused for the organization's sake: the last owner is erased too, and
`OrganizationLeftWithoutOwner` is dispatched for an operator to name a new owner; `phil:organizations:check-owners`
fails until one is named. The same erasure is `MemberErasure::erase()`.

## `phil/access-bundle`

When `phil/access-bundle` is registered — or with `access.enabled: true` —, the bundle adds the organizations to its
access model and publishes memberships and roles as tuples of `phil/resource-permissions`, in the transaction of each
change:

```text
organization: owner, admin, member, billing, … = [member]
team:         organization = [organization]; maintainer, member, reviewer, … = [member]
unit:         organization = [organization]; parent = [unit]; manager, member, instructor, … = [member] or <role> from parent
```

| Change | Tuples |
|---|---|
| A member joins with roles | `organization:<id>#<role>@member:<id>` for each role |
| A member's roles change | the roles taken away deleted, the roles given written |
| A member leaves | the tuples of their roles deleted |
| A team is created | `team:<id>#organization@organization:<id>` |
| A member joins a team, changes roles, leaves it | `team:<id>#<role>@member:<id>`, the same way |
| A team is deleted | every tuple on the team |
| A unit is created | `unit:<id>#organization@organization:<id>`, and `unit:<id>#parent@unit:<id>` under a parent |
| A unit moves | its `parent` tuple rewritten: the previous one deleted, the new one written, none for a root |
| A member joins a unit, changes unit roles, leaves it | `unit:<id>#<role>@member:<id>`, the same way |

The tuples go through the store of `phil/access-bundle`, in the partition of its scope: with `partition: tenant`, they
are written to the active tenant. They are written before the change is committed: a change whose tuples cannot be
written — made outside any tenant, for one — is refused whole, and a removal never leaves rights behind. With both
bundles on the same `connection`, the default, the change and its tuples are committed together. On two connections, a
failure of the commit itself can leave the tuples ahead of the memberships; `phil:organizations:sync-access` brings them
back.

An erasure needs no tenant: with the tuples in a table, it takes the member's roles away in every partition, even those
no membership explains any more. With another store of tuples, an application aliases
`Phil\AccessBundle\Application\Contract\SubjectErasure` to its own service; without it, the erasure follows the rules of
any other change.

[`phil:organizations:sync-access`](console.md#philorganizationssync-access) compares the tuples of an organization with
its memberships, writes the missing ones and deletes those that nothing explains. An application builds on them in its own model contributor:

```php
$types['page'] = $types['page']->with([
    'organization' => Rewrite::direct('organization'),
    'editor' => Rewrite::fromRelated('organization', 'admin'),
]);
```

### Units in the access model

A unit role holds in its unit and in every unit below it, as [Role inheritance](role-inheritance.md) explains, and the
access model says the same: each unit role is a relation given to members directly **or** held through `parent`, so a
manager of Sales is a `manager` of East and of every unit below it, and a move of East under Support takes it out of
their reach in the same write. The relations of a unit follow the roles of `unit_roles`; a unit role named
`organization` or `parent` stops the container. A relation of an application's own builds on them:

```php
$types['course'] = $types['course']->with([
    'unit' => Rewrite::direct('unit'),
    'assign' => Rewrite::fromRelated('unit', 'instructor'),    // instructors of the unit and of the units above it
]);
```

A tree is sixteen levels deep at most, within the 32 relations followed one inside the other of the default `Budget`
of `phil/resource-permissions`. The organization roles that grant `units.manage` are not rewritten into the unit
relations: a relation of the application that should reach them names `fromRelated('organization', 'admin')` beside
the unit's. An archived unit keeps its tuples, as an archived organization does; `UnitAccess` and the voter refuse
it, and a check through the access model reads whether the unit is archived itself.

The units stay out of the access model with `access.unit_kind: null`, or when the store keeps no units.

### Names of the kinds

The kinds are named `organization`, `team` and `unit` unless `access.organization_kind`, `access.team_kind` and
`access.unit_kind` say otherwise; a kind already in the model stops the container. Member identifiers follow the rule of `phil/access-bundle`'s
`MemberId`.

## `phil/reporting-bundle`

When `phil/reporting-bundle` is installed, `ReportingUnitDirectory` is the `UnitDirectory` its training reports read:
the path of a unit from its root, through `UnitTree::unit()` and `UnitTree::ancestors()`, each unit named by its
identifier and its name. The report of the training hours and costs then places each unit under its parent, sums the
units below it, and keeps an archived unit at its place. A text that is no unit identifier, or a unit the tree does
not know, has no path: the report shows it alone, named by its identifier.

An application that aliases `Phil\ReportingBundle\Application\Contract\UnitDirectory` to a service of its own keeps
it. With a store that keeps no units, the adapter is left out and the reports name each unit alone. Which learner
belongs to which unit is the learning system's to say: phil/courses-bundle answers it from the same tree.

## `phil/audit-bundle`

`ActedOnBehalf` and every other event carry the identifiers an audit trail records: a listener appends them to the
trail of `phil/audit-bundle`, the real author beside the organization.
