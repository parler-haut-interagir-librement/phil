<!-- phil-dev source-sha256=c6ef8679e34ff6c155d284787d75e1a0189c0411c19f54d313224e01fc077413 -->
# Page de réglages et gabarits

## La page de réglages du membre

Une page, sous le préfixe que choisit l'application, liste les mesures que tient le membre, chacune avec un bouton
pour la lever ; ses filtres de mots, avec un formulaire pour en ajouter un et un bouton pour retirer chacun ; et les
mesures de l'instance, chacune qu'il peut lever pour lui-même ou reprendre. On mesure un membre depuis son profil ou
une publication, pas d'ici.

Elle demande SecurityBundle, TwigBundle et la protection CSRF de FrameworkBundle. Allumez-la, puis importez les routes
derrière le pare-feu :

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

Le membre est l'identifiant d'utilisateur du jeton de sécurité ; une personne non connectée est refusée. Un
membre est un identifiant stable, sans `@`, le même que l'application donne à `UserBlocks` partout ailleurs : quand les
membres se connectent avec un courriel ou un nom qu'ils peuvent changer, nommez dans `settings.current_member` un
service qui implémente `Application\Contract\CurrentMemberInterface` et rend cet identifiant. Sans lui, un courriel dans
le jeton est une erreur `MemberNotIdentified`, pas une page vide.

Chaque changement est un formulaire envoyé à la page avec le jeton CSRF `phil_user_blocks` de Symfony ; un formulaire dont le
navigateur dit qu'il vient d'un autre site est refusé. Un changement répond par une redirection vers la page (303), un
filtre refusé par la page de nouveau avec ce qui ne va pas, dans la langue du membre (422). La page n'est jamais mise en cache
(`Cache-Control: no-store`).

Les textes sont dans le domaine de traduction `phil_user_blocks`, en anglais et en français ; remplacez-les dans
`translations/` de l'application ou les gabarits sous `templates/bundles/PhilUserBlocksBundle/`.

## Vérifications dans les gabarits

Avec twig/twig, trois fonctions laissent un gabarit n'offrir que ce que le service permettrait.
`app.user.memberId` tient lieu de l'identifiant du membre dans votre propre classe d'utilisateur :

```twig
{% if user_blocks_can_interact(app.user.memberId, post.author, 'reaction') %}
    {# the reaction button #}
{% endif %}

{% set verdict = user_blocks_verdict(app.user.memberId, post.blockContent, 'discussion') %}
{% if verdict.hidden %}…{% elseif verdict.visibility.value == 'warn' %}…{% else %}…{% endif %}

{% set measure = user_blocks_measure(app.user.memberId, member) %}
```

- `user_blocks_can_interact(actor, recipient, interaction)` : un nom d'`Interaction` — `mention`, `reply`,
  `reaction`, `message`, `follow`, `invitation`. Un blocage les refuse aussi sur le contenu envoyé avant lui : un
  membre bloqué ne peut plus répondre à un ancien message ni y réagir (Lemmy CVE-2026-54741).
- `user_blocks_verdict(viewer, content, context)` : un `Content` construit par la fonctionnalité et un nom de
  `Context` — `feed`, `discussion`, `notifications`, `messages`, `profiles`. Le filtre du lecteur est compilé une fois
  par requête et par lecteur.
- `user_blocks_measure(owner, member)` : la mesure que tient le propriétaire sur le membre maintenant, pour offrir
  « réactiver » plutôt que « mettre en sourdine ». Ne la montrez jamais au membre qu'elle vise.

La vérification du gabarit est une courtoisie : la fonctionnalité interroge encore `UserBlocks` avant d'agir.

## Défaire un suivi après un blocage

Une fois qu'un membre en bloque un autre, `SeverOnBlock` appelle chaque service qui implémente
`SeversOnBlockInterface`, étiqueté `phil_user_blocks.severs_on_block` par l'autoconfiguration, pour défaire ce qui les
lie dans les deux sens : un suivi, une invitation en attente. Une sourdine ou un « ignorer » ne défait rien, ni un
blocage remplacé par une sourdine. Voir [points d'extension](extension-points.md).
