<!-- phil-dev source-sha256=eb39848287ab82351aa8c802c0b312eb518c16c64f2539f1600a49618dfc01ce -->
# Privilèges

Un privilège est un nom que l'échelle associe au plus bas niveau qui l'ouvre ; chaque niveau au-dessus l'ouvre aussi.

```php
if ($trust->allows($member, Privilege::POST_LINKS)) {
    // keep the links of the contribution
}

$trust->require($member, Privilege::CREATE_GROUP); // throws PrivilegeMissing otherwise
```

Un privilège que l'échelle ne nomme pas est refusé à tous : une faute de frappe ferme une porte, jamais n'en ouvre une.
`PrivilegeMissing` nomme le niveau qui ouvre le privilège, pour le message montré au membre.

`TrustLadder::privilegesAt($level)` liste ce qu'un niveau ouvre, `minimumFor($privilege)` le niveau où un privilège
s'ouvre.

## Les privilèges de l'échelle par défaut

| Constante | Nom | S'ouvre à |
|---|---|---|
| `Privilege::POST_LINKS` | `post_links` | `basic` |
| `Privilege::POST_IMAGES` | `post_images` | `basic` |
| `Privilege::CREATE_GROUP` | `create_group` | `member` |
| `Privilege::HIDE_CONTENT` | `hide_content` | `regular` |
| `Privilege::PSEUDONYM` | `pseudonym` | `regular` |

Une échelle ouvre tout privilège qu'elle nomme ; les constantes sont les noms qu'emploie la documentation.

## Créer un groupe

Le niveau exigé pour créer un groupe est le niveau où l'échelle ouvre `create_group`. Le code qui crée un groupe
demande avant d'agir :

```php
$trust->require($member, Privilege::CREATE_GROUP);
```

## Masquer un contenu jusqu'à ce que la modération l'examine

La file de modération de `phil/moderation-bundle` laisse les membres de confiance masquer un contenu sur-le-champ, par
son port `TrustedHiders`. L'application l'implémente sur cette bibliothèque :

```php
use Phil\ModerationBundle\Application\Contract\TrustedHiders;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;

final readonly class TrustLevelHiders implements TrustedHiders
{
    public function __construct(private TrustLevels $trust)
    {
    }

    public function canHide(MemberId $member): bool
    {
        return $this->trust->allows($member->value, Privilege::HIDE_CONTENT);
    }
}
```

et lui associe l'alias `TrustedHiders` dans ses services.
