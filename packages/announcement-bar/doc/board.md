# The board

A `Board` holds the announcements of a site in the editors' order: each one is placed before or after another, never
by a number, which keeps the order meaningful when announcements come and go.

```php
use Phil\AnnouncementBar\Board;

$board = new Board($announcementsInOrder);

$board->add($closingEarly, before: 'new-hours');
$board->add($newsletter, after: 'spring-sale');
$board->add($welcome);                       // at the end
$board->move('welcome', before: 'closing-early');
$board->replace($editedSpringSale);          // in its place
$board->remove('newsletter');
```

`InvalidPlacement` refuses an identifier the board already holds or does not know, an announcement placed both before
and after another or against itself, and a board beyond 500 announcements. A refused change leaves the board as it
was. The application stores the order its own way, such as a position column rewritten from `all()`.

## Which announcement is shown

`select($visitor, $now)` gives the announcement the bar shows, or null: among those the visitor may see — live at
`$now`, in their audience, and not closed by them in their current version —, the first of the most pressing level.
An urgent announcement comes before a warning and a warning before news, wherever they stand on the board; within a
level, the board's order decides.

`shown($visitor, $now)` gives every announcement the visitor may see, in the same order, for a page that lists the
notices or a bar that stacks them.

Both make one pass over the board, which its limit of 500 announcements bounds.

## Caching

The bar depends on the time and on the visitor. `nextChange($now)` gives the next instant after `$now` at which an
announcement starts or ends, or null: a page or fragment cached with the bar expires then, and a board cached for all
visitors is built again then.

```php
$next = $board->nextChange($clock->now());
$response->setExpires($next ?? $clock->now()->modify('+1 hour'));
```

A page cached for everyone cannot hold a bar that depends on the visitor's roles or dismissals: render the bar
separately, through an ESI fragment, a Turbo frame or a Live Component, or vary the cache on what it reads.
