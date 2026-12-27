# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Frab\FrabReader` | Reads a frab schedule, XML or JSON, within bounds |
| `Programme\Programme` | The conference's title and time zone, its rooms and its talks by start; the next change |
| `Programme\Talk` | One event of the programme: room, start, end, title, subtitle, track, type, language, speakers |
| `Programme\NowAndNext` | The talk under way and the next one, by room |
| `Programme\RoomNow` | What a room holds now and next |
| `Coverage\Post` | A post to staff: window, places, filled, critical, location, names shown |
| `Coverage\PostStatus` | `Filled`, `Missing`, `Critical` |
| `Coverage\CoverageBoard` | The posts under way and those to fill at an instant; the next change |
| `Coverage\Coverage` | The posts under way and those to fill, with the number of missing places |
| `Coverage\VolunteerNames` | The application's names of the volunteers a screen may show |
| `Shifts\RosterPosts` | Reads phil/shifts rosters as posts |
| `Announcement\Announcement` | A message for screens, with its priority, window and screens |
| `Announcement\Priority` | `Normal`, `Urgent` |
| `Announcement\AnnouncementBoard` | The announcements of a screen at an instant, the urgent first; the next change |
| `Screen\Screen` | A screen: identifier, title, zones, rooms, time zone, look-ahead |
| `Screen\Zone` | `Clock`, `Programme`, `OnDuty`, `MissingShifts`, `Announcements` |
| `Screen\ScreenComposer` | Makes the snapshot of a screen from its sources |
| `Screen\Snapshot` | What a screen shows at an instant, its refresh time and its version; `toArray()` |
| `Screen\ScreenBroadcaster` | Tells each screen when its version changed |
| `Screen\ProgrammeSource` | The application's programme |
| `Screen\PostSource` | The application's posts |
| `Screen\AnnouncementSource` | The application's announcements |
| `Screen\ScreenUpdates` | Tells a screen that its content changed |
| `Mercure\MercureScreenUpdates` | `ScreenUpdates` through a Mercure hub; the topic and the subscription address of a screen |
| `Pwa\ScreenPrecache` | The screens' pages in the precache list of phil/pwa-bundle |
| `Watch\ScreenWatch` | Keeps each screen's last request, and tells the team once of a screen gone silent |
| `Watch\ScreenContact` | A screen, its last request and its state at the instant of the check |
| `Watch\ContactState` | `Responding`, `Silent`, `Never` |
| `Watch\ScreenContacts` | The application's store of the last requests |
| `Watch\InMemoryScreenContacts` | The last requests in memory, for tests and a single process |
| `Watch\ScreenAlerts` | The application's channel to the team |
| `Rendering\ScreenPage` | Writes the `<main>` of a screen's page |
| `Rendering\ScreenTexts` | The words and the time format of the page |
| `Exception\DigitalSignageException` | Every exception of the package |
| `Exception\InvalidProgramme` | A frab schedule refused |
| `Exception\InvalidSignage` | A screen, a post or an announcement built out of its bounds |

## The Stimulus controller

| Controller | Role |
|---|---|
| `phil--digital-signage--screen` | Reloads the page when due or told, ticks the clock, shows the offline notice |

Its values: `version`, `generatedAt`, `refreshAt`, `timeZone`, `language`, `updatesUrl` and `staleAfter`, in
seconds, 120 by default. Its targets: `status` and `clock`.
