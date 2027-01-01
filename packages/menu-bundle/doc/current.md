# The current item

`Menus` marks, after the decorators, the item the visitor is on — `current` — and the items that lead to it —
`currentAncestor`.

An item matches the visitor's page when:

- it has a route, the visitor's route is the same, and each of its parameters is among the visitor's with the same
  value as a text — the visitor may have more parameters; or
- it has an address on the site, starting with a single `/`, whose path is the visitor's path as a browser asks for it
  — the segments `.` and `..` resolved, escaped or not, a letter outside ASCII percent-encoded, as phil/url reads
  both —; the query is not compared.

An address on another site is never current.

## The most precise link

Of several items of the visitor's route, only those with the most parameters are current: on the list of the games of
the type *dice*, the link to the route `games` with `type: dice` is current, and the link to `games` alone is not. A
parameter that starts with `_`, such as `_locale`, has to match but does not make a link more precise. When the wide
link is the parent of the precise one, it becomes its ancestor, and the breadcrumb leads to the precise one. Two links
as precise as each other are both current: the same link may be at two places of a menu.

An item found by its address is current whatever the routes of the others: a menu that gives a page by its address and
another by a wide route may mark both.

## In a fragment

Twig reads the route, its parameters, the path and the language from the main request, the page's: a menu shown by a
fragment rendered inline — `render(controller(…))` — marks the page the visitor is on, and so does a menu shown by an
error page when the route was found. A fragment fetched on its own, by an ESI for instance, is a request of its own
and does not know the page.
