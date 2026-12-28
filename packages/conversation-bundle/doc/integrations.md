# Notifications, real time and privacy

## Notifications

With phil/notifications-bundle registered, the bundle declares the notification type `phil_conversation.message`, or the
one `notifications.type` names, with the channels `site` and `email`, the unread notifications about a same conversation
collapsed into one. Each message kept is notified to its recipients who did not mute the conversation, less those a
measure of phil/user-blocks keeps from it, the author as the actor.

The notification carries the conversation and the message identifiers, never the body. When it is shown,
`ConversationSubjects` names the conversation — its subject, or the names of its active participants — and links to its
page when the bundle's routes are imported; a conversation erased since has no label. The bundle gives the
title and the body of `phil_conversation.message` in English and French, in the domain `phil_notifications`; a type
renamed by `notifications.type` asks for its own, `<type>.title` and `<type>.body`, in the application's translations.

## Real time

With MercureBundle and `realtime.enabled: true`, each message kept is published on a Mercure hub as one private update,
on the topics of its author and of each active recipient — `urn:phil:conversation:<identifier>`, or `topic_prefix`
followed by the identifier:

```json
{"conversation": "0192f0c1-5c5e-7a3b-9e1d-0123456789ab", "message": "0192f0c1-6a00-7b3b-9e1d-0123456789ab", "sequence": 42}
```

The update names the message, never its body. The page of a conversation subscribes to the reader's own topic, through
the function `mercure()` of MercureBundle, which also gives the browser the cookie that authorizes it; the Stimulus
controller `phil--conversation-bundle--thread` then loads the latest messages from the bundle's page, which checks
again that the reader takes part in the conversation, when an update about this conversation comes, then posts the
form that marks it read up to that message, with its CSRF token. An update about another conversation is left alone,
and a failed load leaves the messages as they were.

When the connection to the hub comes back after a cut, the browser asks for the updates after the last one it received,
its `Last-Event-ID`; a hub replays them from its history, unless the history no longer holds that update or the hub
keeps none, and nothing in the page says so. The controller therefore loads the latest messages each time the connection
opens, the first time included, and shows them when one is newer than the page: a message sent during the cut is shown
whatever the hub kept. A page of older messages stays on what it shows. A hub that answers with an error, as during its
restart, makes the browser give up; the controller then opens the connection again after 5 seconds, a delay doubled at
each failure up to a minute. An application that overrides `_messages.html.twig` keeps
`id="message-{{ message.sequence }}"` on each message, by which the controller knows the newest.

The application authorizes each participant to subscribe to their own topic only. A hub that cannot be reached — or
FrankenPHP's built-in hub outside a request it serves, in a command or a Messenger consumer — is logged as a warning and
does not fail the message: it is kept, and the page shows it when it is loaded again. A worker that writes messages
publishes through a hub with a URL of its own.

The hub is a Mercure hub 1.1.10 or later, or FrankenPHP 1.14.3 or later for its built-in hub, the `mercure` directive of
its Caddyfile: that release embeds Mercure 1.1.10. On Mercure 1.1.7 to 1.1.9, one subscriber can stall publishing for
the whole hub with a crafted URL Pattern (GHSA-rfxm-m5vr-5j49, high), without a token when the hub accepts anonymous
subscribers; earlier versions have flaws of their own. The flaws are in the hub and in FrankenPHP, so no release of
symfony/mercure or of MercureBundle closes them; an image built on a floating tag such as `dunglas/frankenphp:1` takes
the fixes when it is built again with `--pull`.

## Privacy

With phil/privacy-bundle installed, `ConversationPrivacy` takes part in its access and erasure requests, through the
interfaces of `Phil\PrivacyBundle\Application\Contract`, the data subject being the participant's identifier. A data
subject that cannot be a participant, an email address, holds nothing here.

The export, in the module `conversations`, gives:

| Key | What it holds |
|---|---|
| `conversations` | Each conversation the person took part in: its identifier, kind and subject, when they joined and left, whether they muted it |
| `messages` | Each message they wrote, opened: its conversation, identifier, moment and body |
| `reception` | Whom they let write to them |

The erasure wipes the body and the author of each of their messages — the others keep the conversation, the message
shown as erased — and the subject of each conversation they opened, removes their participations, their settings and the
hash of the pair of each direct conversation of theirs, and removes the conversations left without anyone with their
messages. A group therefore loses its subject with the person who opened it. Its report says `Redacted` for
`phil_conversation`, which loses that hash and that subject, and for `phil_conversation_message`, and `Deleted` for
the participants and the reception settings. The blocks are read and erased in phil/user-blocks, with
`UserBlocks::restrictionsOf()` and `forgetMember()`.
