# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\PressKitBundle\PhilPressKitBundle` | The bundle: its configuration `phil_press_kit` and its services. |
| `Phil\PressKitBundle\Domain\PressKit` | A press kit and its parts; `fromArray()` and `toArray()`, `media()`, `release()`, `withoutPerson()`. |
| `Phil\PressKitBundle\Domain\Fact` | A line of the fact sheet: a label and its value. |
| `Phil\PressKitBundle\Domain\Logo`, `LogoVariant` | A logo, a medium, and the background it is drawn for: light, dark, monochrome or icon; its optional label. |
| `Phil\PressKitBundle\Domain\Photo` | A photo, a medium, with an optional caption. |
| `Phil\PressKitBundle\Domain\Biography` | A person of the team: name, role, text, optional portrait. |
| `Phil\PressKitBundle\Domain\PressRelease` | A press release, its date and its embargo in UTC; `isOut()`. |
| `Phil\PressKitBundle\Domain\Quote` | What the press said, who said it, and where. |
| `Phil\PressKitBundle\Domain\Link` | A link: a label and an HTTPS address or a path of the site. |
| `Phil\PressKitBundle\Domain\Contract\PressKitStore` | Where the kits are kept; a public service alias. |
| `Phil\PressKitBundle\Domain\Exception\InvalidPressKit` | A kit, or a part, that cannot be kept. |
| `Phil\PressKitBundle\Domain\Exception\PressKitException` | What every exception of the bundle implements. |
| `Phil\PressKitBundle\Application\PressKits` | The kits as the public reads them; a public service. |
| `Phil\PressKitBundle\Application\ShownPressKit` | A published kit and its releases out of embargo, the newest first; `newsArticles()`. |
| `Phil\PressKitBundle\Application\NewsArticles` | The releases shown, as schema.org `NewsArticle` items in JSON-LD safe inside a script element. |
| `Phil\PressKitBundle\Application\PressKitArchive` | The ZIP archive of a kit; a public service. |
| `Phil\PressKitBundle\Application\PressKitText` | The Markdown of the archive. |
| `Phil\PressKitBundle\Application\Contract\KitFiles`, `KitFile`, `KitMedium` | The files of the media, their name, type and bytes; their size, credit and license without reading them. |
| `Phil\PressKitBundle\Application\Exception\ArchiveFailed` | An archive too large, or that cannot be written. |
| `Phil\PressKitBundle\Infrastructure\Doctrine\DbalPressKitStore`, `PressKitTables`, `PressKitSchemaListener` | The table and its store. |
| `Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore` | The kits in memory. |
| `Phil\PressKitBundle\Infrastructure\Media\MediaLibraryKitFiles` | The files of `phil/media-bundle`. |
| `Phil\PressKitBundle\Infrastructure\Http\PressKitController` | The routes `phil_press_kit_page`, `phil_press_kit_archive` and `phil_press_kit_file`. |
