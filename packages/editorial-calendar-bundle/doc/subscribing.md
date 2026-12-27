# Subscribing

With `feed.domain` set, each account that sees the calendar can ask for an address of its own, to show the publications
in a calendar application, from a month ago to a year ahead.

- The address holds a secret of 32 random bytes. It is shown once; the table keeps its SHA-256 digest only.
- A new address revokes the one before. An address can also be revoked without another one.
- At each reading, the bundle loads the account again and asks whether it may still see the calendar. An account
  deleted, disabled or without the right gets a 404.

That last check needs the user provider of the application. With several providers, Symfony names none of them for the
whole application: nobody can then subscribe until you write a [`CalendarAccess`](extension-points.md) whose
`mayFollow()` answers.

It needs the user checker too, which knows the accounts disabled. When a firewall names its own `user_checker`, Symfony
names none for the whole application, and nobody can subscribe until an alias says which one to ask:

```yaml
# config/services.yaml
services:
    Symfony\Component\Security\Core\User\UserCheckerInterface: '@App\Security\UserChecker'
```

## What the stream says

An event for each item alone and each batch, with its title, its language, its state and the reference of its content,
`editorial_idea:` and its own identifier while that does not exist; never its author. Past 2,000 items alone or 2,000
batches, the farthest are left out. An item withdrawn, deleted or without a date is no longer in the stream. When it
goes from a calendar application depends on that application, which may keep a copy: do not write in a title what must
stay secret.

The web server writes the addresses it answers to its access log, and this one is a key: leave the path of the stream
out of that log, or mask it.

The stream carries an entity tag, so that a calendar application that asks again gets a short answer when nothing
changed.
