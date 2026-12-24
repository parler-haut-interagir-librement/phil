# Settings page and templates

## The member's settings page

One page, at the prefix the application chooses, lists the measures the member holds, each with a button to lift it;
their keyword filters, with a form to add one and a button to remove each; and the measures of the instance, each one
they may lift for themselves or take back. Members are measured from their profile or a post, not from here.

It needs SecurityBundle, TwigBundle and FrameworkBundle's CSRF protection. Turn it on, then import the routes behind
the firewall:

```yaml
# config/packages/phil_user_blocks.yaml
phil_user_blocks:
    settings:
        enabled: true
        layout: 'base.html.twig'   # fills the blocks "title" and "main"
        current_member: App\Security\CurrentMember   # when members do not sign in with their identifier
```

```yaml
# config/routes/phil_user_blocks.yaml
phil_user_blocks:
    resource: '@PhilUserBlocksBundle/config/routes.php'
    prefix: /settings/blocks
```

The member is the user identifier of the security token; nobody signed in is denied. A member is a stable identifier
without `@`, the same the application gives `UserBlocks` everywhere else: when members sign in with an email address or
a name they may change, name in `settings.current_member` a service that implements
`Application\Contract\CurrentMemberInterface` and returns that identifier. Without it, an email address in the token is a
`MemberNotIdentified` error, not an empty page.

Every change is a form posted to
the page with Symfony's CSRF token `phil_user_blocks`; a form whose browser says it came from another site is refused.
A change answers with a redirection to the page (303), a refused filter with the page again and what is wrong with it,
in the member's language (422).
The page is never cached (`Cache-Control: no-store`).

The texts are in the translation domain `phil_user_blocks`, in English and French; override them in the application's
`translations/` or the templates under `templates/bundles/PhilUserBlocksBundle/`.

## Checks in templates

With twig/twig, three functions let a template offer only what the service would allow. `app.user.memberId` stands for
the identifier of the member in your own user class:

```twig
{% if user_blocks_can_interact(app.user.memberId, post.author, 'reaction') %}
    {# the reaction button #}
{% endif %}

{% set verdict = user_blocks_verdict(app.user.memberId, post.blockContent, 'discussion') %}
{% if verdict.hidden %}…{% elseif verdict.visibility.value == 'warn' %}…{% else %}…{% endif %}

{% set measure = user_blocks_measure(app.user.memberId, member) %}
```

- `user_blocks_can_interact(actor, recipient, interaction)`: a name of `Interaction` — `mention`, `reply`,
  `reaction`, `message`, `follow`, `invitation`. A block refuses them on content sent before it too: a member blocked
  can no longer reply to or react on an old message (Lemmy CVE-2026-54741).
- `user_blocks_verdict(viewer, content, context)`: a `Content` built by the feature and a name of `Context` — `feed`,
  `discussion`, `notifications`, `messages`, `profiles`. The viewer's filter is compiled once per request and viewer.
- `user_blocks_measure(owner, member)`: the measure the owner holds on the member now, to offer "unmute" rather than
  "mute". Never show it to the member it aims at.

The template's check is a courtesy: the feature still asks `UserBlocks` before it acts.

## Undoing a follow after a block

Once a member blocks another, `SeverOnBlock` calls every service implementing `SeversOnBlockInterface`, tagged
`phil_user_blocks.severs_on_block` by autoconfiguration, to undo what ties them both ways: a follow, a pending
invitation. A mute or an ignore severs nothing, nor a block replaced by a mute. See
[extension points](extension-points.md).
