# Help-desk and moderation replies

Two optional integrations draw replies from the templates: the canned replies of `phil/helpdesk-bundle` and the
explanations of `phil/moderation-bundle`. Each is registered only when its bundle is installed and registered in the
kernel; the bundle requires neither.

Both destinations are plain text, so only a template in `Format::Text` is offered or written. A reply declares the
variables the adapter fills beside the standard ones: build it with `TemplateCannedReplies::variables()` or
`TemplateModerationReplies::variables()`. `today` and `now` are written in `replies.timezone`.

## Help desk

`Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` implements the port `CannedReplies` of the help
desk. Name it as the source of its canned replies:

```yaml
# config/packages/phil_helpdesk.yaml
phil_helpdesk:
    canned_reply_source: Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies
```

A request in the queue `billing` is offered the templates of purpose `SupportReply` in the container
`helpdesk-queue:billing`, then the global ones. An agent picks a reply and fills nothing, so a template with a required
field is not offered; an optional field stays blank.

```php
$store->save(Template::of(
    'refund',
    'Refund on its way',
    Purpose::SupportReply,
    ['en' => 'Your refund left on {{ today }}.', 'fr' => 'Votre remboursement est parti le {{ today }}.'],
    scope: Scope::container(TemplateCannedReplies::SCOPE_TYPE, 'billing'),
    format: Format::Text,
    variables: TemplateCannedReplies::variables(),
));
```

| Variable | Value |
|---|---|
| `ticket.queue` | The queue of the request. |
| `ticket.status` | `new`, `open`, `waiting`, `resolved` or `closed`. |

The reply is written in the locale of the agent's page. A template that is unknown, of another queue, not in plain text
or with a required field gives `CannedReplyNotFound`, which the desk shows as an error.

## Moderation

`Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies` writes the explanation of a statement of
reasons. The moderation bundle has no port for it: the application calls the service from its own decision form.

```php
$replies->offered();  // the replies of the current moderator's role, then the global ones

$decisions->decide(
    $target,
    DecisionAction::Remove,
    grounds: $replies->grounds('spam', 'spam', $target, ['facts' => $request->getPayload()->getString('facts')], $locale),
);
```

The templates of purpose `ModerationReply` in the container `moderation-role:<role>` are offered to the moderators of
that role, then the global ones; nobody else is offered any. The moderator fills the fields of the template in the
application's form: `write()` and `grounds()` take their values, and give `MissingFields` when a required one is blank.

| Variable | Value |
|---|---|
| `reason` | The code of the reason, from the catalogue of the reports. |
| `target.type` | The type of the content decided on, such as `forum.post`. |
| `moderator.role` | The role the moderator acts under. |

`write()` and `grounds()` give `ModerationRefused` when nobody is a moderator or their role does not cover the type of
the target, and `UnknownTemplate` when the reply is not offered to them or is not in plain text. The statement of
reasons keeps an explanation of 2,000 characters at most; a longer one is refused when the decision is taken.
