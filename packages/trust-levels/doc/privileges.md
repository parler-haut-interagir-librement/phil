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
`TrustedHiders`, which trusts nobody by default. `phil/trust-levels-bundle` brings the adapter: with both bundles
installed, a member may hide once their level opens `hide_content`, and the application writes no code. The
documentation of `phil/trust-levels-bundle` says how to choose another privilege or leave the port alone.
