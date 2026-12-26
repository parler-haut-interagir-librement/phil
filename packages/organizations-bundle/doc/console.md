# Console

With `symfony/console`, the bundle registers five commands. They show identifiers, slugs, names and roles, nothing
else of a member.

## `phil:organizations:list`

```sh
bin/console phil:organizations:list --status=active --limit=50 --after=acme
```

The organizations by slug, a page at a time: identifier, slug, name, status and verified domain. `--status` is
`active` or `archived`, both when omitted; `--limit` is 1 to 1000, 100 by default; `--after` the slug the page starts
after.

## `phil:organizations:show`

```sh
bin/console phil:organizations:show acme-guild
```

An organization by identifier or slug: its name, status, creation and domain, how many members, owners and teams it
has, how many invitations can still be used, and its owners — with a warning when it has fewer owners than
`recommended_owners`. It fails on an unknown organization.

## `phil:organizations:check-owners`

```sh
bin/console phil:organizations:check-owners --limit=100
```

The organizations with fewer owners than recommended, those without any first. It **fails when one has no owner at
all** — its last owner was erased —, so that a scheduled run alerts the operator; fewer owners than recommended is a
warning only.

## `phil:organizations:purge-invitations`

```sh
bin/console phil:organizations:purge-invitations --retention=30
```

Deletes the invitations that expired or were revoked more than the retention ago, in days, `purge_retention` by
default. Run it each day from the scheduler or cron.

## `phil:organizations:sync-access`

```sh
bin/console phil:organizations:sync-access acme-guild other-guild
bin/console phil:organizations:sync-access --all
bin/console phil:organizations:sync-access acme-guild --tenant=east
```

With `phil/access-bundle` only. Brings the access model back to what the memberships say, for the organizations named by
identifier or slug, or for all of them: the rights that are missing are given, those left after a departure are taken
away. Each organization is compared under its lock, with its teams and its units, and the command prints how many tuples
it wrote and deleted. Running it twice changes nothing more.

Run it once after [an upgrade to 0.5](upgrading.md#from-04-to-05), and after restoring a backup of one of the two
databases. The relations of the roles belong to the bundle: a tuple an application wrote itself on `organization#admin`
is deleted.

When the tuples are partitioned by tenant, the command works in its tenant, and `--all` is refused: an organization does
not say which tenant it is of. A role that left the configuration grants nothing; its tuples are deleted while a
membership still names it.
