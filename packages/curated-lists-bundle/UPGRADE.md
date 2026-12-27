# Upgrade

[Français](UPGRADE.fr.md)

What changes from one version of `phil/curated-lists-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.1 to 0.2

A collaborator gives their consent: the owner of a list invites a member, who curates it once they accept.

### Run a migration

The table of the collaborators, `phil_curated_list_collaborator` unless `table` names another, gains a nullable column,
`invited_at`. With `doctrine/orm`, a migration generated after the upgrade adds it:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, write a migration that calls `DbalCuratedListsStore::configureSchema()`, or add the column yourself:

| Database | Statement |
|---|---|
| MySQL | `ALTER TABLE phil_curated_list_collaborator ADD invited_at DATETIME DEFAULT NULL` |
| PostgreSQL | `ALTER TABLE phil_curated_list_collaborator ADD invited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL` |

Run it before the new code serves requests: every page of a list reads the column.

The members who curate a list today keep a null `invited_at`: they stay collaborators, are not asked again, and may leave
the list from its page.

### Tell the members they are invited

`CollaboratorAdded` is now dispatched when the member accepts. A listener that told a member they had been added listens to
`CollaboratorInvited` instead, and sends them to the page of their lists, `phil_curated_lists_index`, where they answer.

### Your own templates

- `index.html.twig` receives `invitations` and `declined`: a copy of the former one shows no invitation, so nobody can
  accept.
- `show.html.twig` receives `invitations`, the members without an answer yet, and `joined`.

### Your own code

`CuratedLists::addCollaborator()` is gone, and a store of your own has new methods: see the changelog of
`phil/curated-lists`.
