<!-- phil-dev source-sha256=4fa63673ddf3519fdb04452c027e67e14ff5448e37b6acfd36ff9feefeb7f378 -->
# Configuration

La configuration du bundle se trouve sous `phil_forum`. Chaque option a une valeur par défaut ; l'exemple les fixe
toutes :

```yaml
# config/packages/phil_forum.yaml
phil_forum:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: ~
    moderators: ['member-1']
    forum_moderators:
        course: ['tutor-7']
    ranker: ~
    newcomers:
        service: ~
        trust_levels: Phil\TrustLevels\TrustLevels
        privilege: post_links
        threads_per_day: 3
        replies_per_day: 20
        links: false
    user_blocks: Phil\UserBlocks\UserBlocks
    moderation: true
    stand_in: deleted-member
    correction_seconds: 300
    privacy: true
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les forums sont gardés : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, un `ForumPolicyInterface`, qui décide qui lit, lance des fils, répond, vote et modère. Quand elle est nulle, chaque membre fait tout sauf modérer, et les modérateurs ci-dessous modèrent. |
| `moderators` | `[]` | Les membres qui modèrent tous les forums, quand aucune politique n'est nommée. |
| `forum_moderators` | `{}` | Les membres qui modèrent un forum et les forums qui en dépendent, par clé de forum, quand aucune politique n'est nommée. |
| `ranker` | `null` | Le service, un `Phil\Ranking\Ranker`, qui calcule la clé Hot et trie les réponses par votes ; un service avec la politique par défaut de phil/ranking quand elle est nulle. |
| `newcomers.service` | `null` | Le service, un `NewcomersInterface`, qui nomme les nouveaux comptes. |
| `newcomers.trust_levels` | `null` | Le service, un `Phil\TrustLevels\TrustLevels`, dont les niveaux nomment les nouveaux comptes : ceux qui n'ont pas le privilège ci-dessous. Nommez celui-ci ou `newcomers.service`, pas les deux ; avec aucun des deux, aucun compte n'est nouveau. |
| `newcomers.privilege` | `post_links` | Le privilège de phil/trust-levels qui met fin aux limites. |
| `newcomers.threads_per_day` | `3` | Les fils qu'un nouveau compte lance en 24 heures, de 0 à 1 000. |
| `newcomers.replies_per_day` | `20` | Les réponses qu'un nouveau compte publie en 24 heures, de 0 à 1 000. |
| `newcomers.links` | `false` | Si un nouveau compte publie des liens : le lien d'un fil, ou une adresse dans un texte. |
| `user_blocks` | `null` | Le service, un `Phil\UserBlocks\UserBlocks`, dont les blocages refusent les réponses entre deux membres. |
| `moderation` | `false` | Enregistre les fils et les réponses comme cibles de phil/moderation-bundle : `forum.thread` et `forum.post`. |
| `stand_in` | `deleted-member` | Le membre à qui sont donnés les fils et les réponses d'un compte effacé. |
| `correction_seconds` | `300` | Les secondes qui suivent la publication d'un message pendant lesquelles son auteur le corrige sans laisser d'ancien texte ni de mention de modification, de 0 à 86 400 ; `0` garde chaque révision. Voir [Anciens textes](forums.md#anciens-textes). |
| `privacy` | `false` | Enregistre `ForumPrivacy`, la part des forums dans les demandes d'effacement et d'accès de `phil/privacy-bundle`. |

Les modérateurs d'un forum échappent aux limites des nouveaux comptes, au mode lent et à la fermeture d'un fil.

## La politique

La politique par défaut convient à une communauté où chaque membre participe partout. Un cours, un club ou un espace
payant écrit la sienne : une classe qui répond, pour un membre et le chemin d'un forum — sa clé et celles au-dessus,
la plus haute d'abord —, si une action est refusée et pourquoi, et si le membre modère.

```php
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Domain\Enum\ForumAction;

final readonly class CoursePolicy implements ForumPolicyInterface
{
    public function __construct(private Enrolments $enrolments) {}

    public function refusal(ForumAction $action, string $member, array $path): ?string
    {
        if ('course' === $path[0] && !$this->enrolments->isEnrolled($member)) {
            return ForumAction::Read === $action ? 'Enrol to read the course forums.' : 'Enrol to take part.';
        }

        return null;
    }

    public function moderates(string $member, array $path): bool
    {
        return 'course' === $path[0] && $this->enrolments->isTutor($member);
    }
}
```

```yaml
phil_forum:
    policy: App\Forum\CoursePolicy
```

La politique ne garde aucun état entre les appels : le bundle l'interroge à chaque action.
