# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who verifies and who plans | Implement `Contract\ExpiryAccess`; the application always does |
| Add an action at the expiry date | Implement `Contract\ExpiryAction` and give it to `ExpiryActions` |
| Plan with another scheduler | Implement `Contract\ExpirySchedule`, and call `Expiration::expire()` at the date |
| Read contents from elsewhere | Implement `Contract\ContentInspector`, in place of `Content\ContentManagerInspector` |
| Keep the records elsewhere | Implement `Contract\ExpiryStore` |
| Write to a reviewer | Listen to `Event\ReviewReminder` |
| Warn the team of an expiry that is blocked | Listen to `Event\ExpiryBlocked` |
| Warn the team of a content published late | Listen to `Event\PublicationMissed` |
| React to a change | Listen to the other events of `Event\` |
| Change the templates | Override them in `templates/`, under the Twig namespace `PhilContentExpiry` |
| Reword a text | Translate its key in the `phil_content_expiry` domain |
