# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the screens the programme | Implement `ProgrammeSource`, usually from the frab schedule read by `FrabReader` and kept until it changes |
| Give the screens the posts | Implement `PostSource`, from phil/shifts through `RosterPosts` or from the application's records |
| Say which volunteers' names a screen may show | Implement `VolunteerNames`, from the members' consent |
| Give the screens the announcements | Implement `AnnouncementSource` |
| Tell the screens another way than Mercure | Implement `ScreenUpdates`, and send the version and the refresh time only |
| Keep when each screen last asked | Implement `ScreenContacts`, on a table shared by the web servers and the workers |
| Tell the team of a silent screen | Implement `ScreenAlerts`, and send the message through a queue |
| Translate the screens | Pass a `ScreenTexts` with the words of the application's translator |
