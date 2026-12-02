# Privileges

A privilege is a name the ladder maps to the lowest level that opens it; every level above opens it too.

```php
if ($trust->allows($member, Privilege::POST_LINKS)) {
    // keep the links of the contribution
}

$trust->require($member, Privilege::CREATE_GROUP); // throws PrivilegeMissing otherwise
```

A privilege the ladder does not name is allowed to nobody: a typo closes a door, it never opens one.
`PrivilegeMissing` names the level that opens the privilege, for the message shown to the member.

`TrustLadder::privilegesAt($level)` lists what a level opens, `minimumFor($privilege)` the level a privilege opens at.

## The privileges of the default ladder

| Constant | Name | Opens at |
|---|---|---|
| `Privilege::POST_LINKS` | `post_links` | `basic` |
| `Privilege::POST_IMAGES` | `post_images` | `basic` |
| `Privilege::CREATE_GROUP` | `create_group` | `member` |
| `Privilege::HIDE_CONTENT` | `hide_content` | `regular` |
| `Privilege::PSEUDONYM` | `pseudonym` | `regular` |

A ladder opens any privilege it names; the constants are the names the documentation uses.

## Creating a group

The level required to create a group is the level the ladder opens `create_group` at. The code that creates a group
asks before it does:

```php
$trust->require($member, Privilege::CREATE_GROUP);
```

## Hiding a content until the moderation reviews it

The moderation queue of `phil/moderation-bundle` lets trusted members hide a content at once, through its port
`TrustedHiders`. The application implements it on this library:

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

and aliases `TrustedHiders` to it in its services.
