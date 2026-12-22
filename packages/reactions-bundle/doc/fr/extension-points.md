<!-- phil-dev source-sha256=b0d86d9781efe5ff420586291be1f42febabe70f85758046afe793abb0b4b67f -->
# Points d'extension

| Point | Comment |
|---|---|
| Qui peut réagir | Un *voter* sur `phil_reactions.react`, au sujet d'un `ReactionSubject` ; ou un `ReactionAccess` nommé par `access` |
| Qui est le membre | Un `CurrentMember` nommé par `current_member`, qui donne un identifiant stable sans `@` ; obligatoire avec Security |
| Combien de réactions un membre donne à un contenu | `per_member`, de 1 à 20 |
| Comment les membres sont nommés | Un `MemberNames` nommé par `member_names` |
| Les blocages entre membres | Le service `UserBlocks` de `phil/user-blocks` nommé par `user_blocks`, avec un `ContentAuthors` nommé par `content_authors` |
| Qui voit quoi, contenu par contenu | Une `VisibilityPolicy` nommée par `visibility_policy` |
| D'autres réactions | Un service qui implémente `ReactionSource`, configuré automatiquement ; leur place avec `order` |
| L'emplacement d'une image | Le service `EmojiImages`, décoré ou remplacé : `urls()` reçoit toutes les déclarations d'image à la fois |
| La vitesse à laquelle un membre peut réagir | Le limiteur `phil_reactions` de `framework.rate_limiter`, ou `rate_limiter` |
| Ce qui se passe après une réaction | Un écouteur de `ReactionAdded` et de `ReactionRemoved` ; `messenger: true` pour un travail ultérieur |
| Le stockage | Le service `ReactionRepository`, remplacé |
| L'apparence d'un bouton | Les recettes, du code de l'application une fois installées |
| La page après une réaction arrêtée | `templates/bundles/PhilReactionsBundle/stopped.html.twig` |
| Les textes | Le domaine de traduction `phil_reactions` |
| Les libellés qui suivent un nombre | Le catalogue `phil_reactions+intl-icu`, en ICU MessageFormat : `reactions.count` et `reactions.names.others`, où `{count}` choisit la forme du pluriel |
| La liste des noms | `format_list` de twig/intl-extra, dans la langue du traducteur ; l'extension de TwigExtraBundle quand elle est enregistrée |

## Blocages entre membres

Avec `user_blocks`, `Reactions::react()` interroge `UserBlocksReactions` après l'accès : l'auteur du contenu, que donne
le `ContentAuthors` nommé par `content_authors`, et le membre qui réagit ne doivent pas se bloquer. Un blocage par l'un
ou l'autre refuse la réaction par la même `ReactionRefused` que l'accès, de sorte que le membre n'apprend pas qu'un
blocage existe ; une sourdine ou un masquage la laisse passer, et un contenu sans auteur reçoit toutes les réactions.
L'auteur est donné par le même identifiant stable que les membres qui réagissent. Retirer une réaction n'est jamais
refusé. Sans `user_blocks`, `AllReactions` laisse l'accès seul décider.

| Port | Méthode | Contrat |
|---|---|---|
| `ContentAuthors` | `authorOf(ResourceReference $content): ?string` | L'auteur du contenu, ou `null` |
| `ReactionInteractions` | `mayReact(string $member, ResourceReference $content): bool` | Si le membre peut réagir au contenu |
