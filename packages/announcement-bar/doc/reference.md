# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Announcement` | One message of the bar: identifier, text, level, link, period, audience, and whether it may be closed. |
| `AnnouncementLink` | The link of an announcement: a path of the site or an `http` or `https` address, and its label. |
| `Level` | Info, warning or urgent: the order of the choice and the ARIA role of the bar. |
| `Audience` | Who sees an announcement: sign-in, roles, paths and languages. |
| `Visitors` | Everyone, signed-in visitors or guests. |
| `Visitor` | The visitor of one page: path, sign-in, roles, language and dismissals. |
| `Board` | The announcements in the editors' order: placements, the choice for a visitor, the next change. |
| `Dismissals` | The announcements a visitor closed, and their stored text. |
| `Exception\AnnouncementBarExceptionInterface` | Every exception of the package. |
| `Exception\InvalidAnnouncement` | A value outside its bounds. |
| `Exception\InvalidPlacement` | A change the board refuses. |

`Text`, and the static methods `Audience::path()` and `Audience::locale()`, are marked `@internal`: they check the
values the public types take, and an application never calls them.
