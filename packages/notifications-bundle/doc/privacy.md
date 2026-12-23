# Privacy

With phil/privacy-bundle installed, `NotificationsPrivacy` takes part in a member's access and erasure requests as the
module `notifications`, through the contracts `PersonalDataExporter` and `PersonalDataEraser`, with nothing to configure.

## The export

| Key | What it lists |
|---|---|
| `notifications` | Every notification they received, the archived ones included: type, subject, actor, data, origin, state, count and dates |
| `push_subscriptions` | The push service of each browser they subscribed, with `web_push` enabled; the endpoint and the keys are secrets of the browser, and are left out |
| `preferences` | What they chose, with `preferences: dbal`; nothing for a member who keeps the defaults of the site |

A key with nothing to list is left out.

## The erasure

The erasure deletes the notifications the member received, their preferences and their push subscriptions. In what the
others received, it deletes the notifications about the member and removes the member from those they caused, which stay
without an actor.

A notification is about the member when its `SubjectReference` has the type `member_subject_type`, `member` by default,
and their identifier:

```yaml
# config/packages/phil_notifications.yaml
phil_notifications:
    member_subject_type: user
```

## What stays with the application

- The preferences a `NotificationPreferences` service of its own keeps.
- The identifiers it puts in the data of the others' notifications: the bundle cannot tell a member's from another value.
  Name the member as the actor or the subject instead.
- A `NotificationRepository` of its own: it implements `MemberNotifications` in the service it gives to
  `NotificationsPrivacy`.
- The messages already queued, which carry identifiers until a worker takes them.
