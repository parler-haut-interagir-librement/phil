# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ProfilesBundle\PhilProfilesBundle` | The bundle: its configuration `phil_profiles`, its services and its Doctrine mapping. |
| `Phil\ProfilesBundle\Application\Profiles` | Creating, renaming, the parts and their audiences, the fields, the directory listing, exporting, erasing. |
| `Phil\ProfilesBundle\Application\ProfilePages` | The page as a viewer sees it, the directory, the schema.org `Person`, the history of names. |
| `Phil\ProfilesBundle\Application\ProfileView` | A profile as one viewer sees it. |
| `Phil\ProfilesBundle\Application\ShownField` | A field as a viewer sees it. |
| `Phil\ProfilesBundle\Application\ShownLink` | A link as a viewer sees it, and when it was verified. |
| `Phil\ProfilesBundle\Application\DirectoryEntry` | A profile in the directory. |
| `Phil\ProfilesBundle\Application\LinkVerifier` | The verification of a profile's links by `rel="me"`. |
| `Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface` | Whether a profile is kept from a viewer beyond its audience. |
| `Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface` | Whether a linked page links back to a profile's page. |
| `Phil\ProfilesBundle\Domain\Model\Profile` | A profile and its parts, kept in `phil_profiles_profile`. |
| `Phil\ProfilesBundle\Domain\Model\ProfileField` | A member's value of a field, kept in `phil_profiles_field`. |
| `Phil\ProfilesBundle\Domain\Model\DisplayNameChange` | A name a member left, kept in `phil_profiles_name_change`. |
| `Phil\ProfilesBundle\Domain\ValueObject\Viewer` | A visitor, a member or a moderator. |
| `Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition` | A field the application declares. |
| `Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions` | The fields the application declares, by name. |
| `Phil\ProfilesBundle\Domain\Enum\Audience` | Public, members or only me. |
| `Phil\ProfilesBundle\Domain\Enum\FieldType` | Line, text, address or choice. |
| `Phil\ProfilesBundle\Domain\Identifier` | The rules and bounds of the values the package keeps. |
| `Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface` | Where profiles, fields and the history of names are kept. |
| `Phil\ProfilesBundle\Domain\Event\ProfileCreated`, `ProfileUpdated`, `DisplayNameChanged`, `ProfileErased` | A profile was created, changed, renamed or erased. |
| `Phil\ProfilesBundle\Domain\Exception\ProfilesExceptionInterface` | Every exception of the package. |
| `Phil\ProfilesBundle\Domain\Exception\InvalidProfile` | A value breaks a rule. |
| `Phil\ProfilesBundle\Domain\Exception\ProfileNotFound`, `ProfileExists` | The member has no profile, or has one already. |
| `Phil\ProfilesBundle\Domain\Exception\ActionNotAllowed` | The viewer may not read the history of names. |
| `Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository` | The Doctrine store. |
| `Phil\ProfilesBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository` | The memory store, for tests. |
| `Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess` | Keeps no profile beyond its audience. |
| `Phil\ProfilesBundle\Infrastructure\Access\UserBlocksProfileAccess` | Keeps a profile from the members its owner blocks with `phil/user-blocks`. |
| `Phil\ProfilesBundle\Infrastructure\Http\HttpLinkChecker` | Fetches a linked page with Symfony's HTTP client and reads its `rel="me"` links. |
| `Phil\ProfilesBundle\Infrastructure\Privacy\ProfilesPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a member, module `profiles`. |
| `Phil\ProfilesBundle\Infrastructure\Html\RelMe` | Reads the `rel="me"` links of a page of HTML. |

## Services

| Service | Public |
|---|---|
| `Phil\ProfilesBundle\Application\Profiles` | Yes |
| `Phil\ProfilesBundle\Application\ProfilePages` | Yes |
| `Phil\ProfilesBundle\Application\LinkVerifier` | Yes, with `link_verification` |
| `Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions` | Yes |
| `Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface` | Yes, an alias |
| `Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface` | Yes, an alias |
| `Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface` | Yes, an alias, with `link_verification` |
| `phil_profiles.clock` | No: the clock, `Symfony\Component\Clock\Clock::get()` |
| `phil_profiles.http_client` | No: the HTTP client wrapped in `NoPrivateNetworkHttpClient` |
