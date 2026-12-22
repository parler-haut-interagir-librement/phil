# Extension points

| Point | How |
|---|---|
| Who may react | A voter on `phil_reactions.react`, about a `ReactionSubject`; or a `ReactionAccess` named by `access` |
| Who the member is | A `CurrentMember` named by `current_member`, giving a stable identifier without `@`; required with Security |
| How many reactions a member gives a content | `per_member`, from 1 to 20 |
| How members are named | A `MemberNames` named by `member_names` |
| The blocks between members | The `UserBlocks` service of `phil/user-blocks` named by `user_blocks`, with a `ContentAuthors` named by `content_authors` |
| Who sees what, content by content | A `VisibilityPolicy` named by `visibility_policy` |
| More reactions | A service implementing `ReactionSource`, autoconfigured; their place with `order` |
| Where an image is | The service `EmojiImages`, decorated or replaced: `urls()` receives every image declaration at once |
| How fast a member may react | The limiter `phil_reactions` of `framework.rate_limiter`, or `rate_limiter` |
| What happens after a reaction | A listener of `ReactionAdded` and `ReactionRemoved`; `messenger: true` for later work |
| The store | The service `ReactionRepository`, replaced |
| The look of a button | The recipes, the application's code once installed |
| The page after a stopped reaction | `templates/bundles/PhilReactionsBundle/stopped.html.twig` |
| The texts | The translation domain `phil_reactions` |
| The labels that follow a count | The catalogue `phil_reactions+intl-icu`, in ICU MessageFormat: `reactions.count` and `reactions.names.others`, where `{count}` chooses the plural form |
| The list of names | `format_list` of twig/intl-extra, in the translator's language; TwigExtraBundle's extension when it is registered |

## Blocks between members

With `user_blocks`, `Reactions::react()` asks `UserBlocksReactions` after the access: the author of the content, from
the `ContentAuthors` named by `content_authors`, and the member who reacts must not block each other. A block by either
refuses the reaction with the same `ReactionRefused` as the access, so the member is not told a block exists; a mute or
an ignore lets it through, and a content without an author takes every reaction. The author is given by the same stable
identifier as the members who react. Taking a reaction back is never refused. Without `user_blocks`, `AllReactions`
leaves the access alone to decide.

| Port | Method | Contract |
|---|---|---|
| `ContentAuthors` | `authorOf(ResourceReference $content): ?string` | The author of the content, or `null` |
| `ReactionInteractions` | `mayReact(string $member, ResourceReference $content): bool` | Whether the member may react to the content |
