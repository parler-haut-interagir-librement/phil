# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle` | The bundle: its configuration `phil_accessibility_info` and its services. |
| `Domain\ValueObject\InfoKey` | The key of a venue or an event: 1 to 64 lower-case letters, digits or `-`. |
| `Domain\ValueObject\AccessNeeds` | What a participant declares needing: features, a support person, a note of 1,000 characters at most. |
| `Domain\Contract\InfoStore` | The information by key; `DbalInfoStore` and `InMemoryInfoStore` implement it. |
| `Domain\Contract\AccessNeedsStore` | The sealed needs by key and participant; `DbalAccessNeedsStore` and `InMemoryAccessNeedsStore` implement it. |
| `Domain\Exception\AccessibilityInfoBundleException` | Every exception of the bundle: `InvalidKey`, `InvalidAccessNeeds`, `UnreadableAccessNeeds`. |
| `Application\AccessNeedsVault` | Declares, reads and withdraws the needs of a participant, sealed. |
| `Application\Contract\AccessNeedsSealer` | Seals and opens the needs, bound to a context; `KeyManagementSealer` implements it with Symfony KeyManagement. |
| `Application\OrganizerReport` | The gaps of the information and the declared needs set against it, for the organisers. |
| `Application\NeedTally` | How many participants need a feature, and what the information says of it. |
| `Infrastructure\Http\PageController` | The public page, route `phil_accessibility_info`. |
| `Infrastructure\Http\OrganizerController` | The organiser page, route `phil_accessibility_info_organizer`. |
| `Infrastructure\Doctrine\AccessibilityInfoTables` | The tables `phil_accessibility_info` and `phil_accessibility_info_access_need`, added to the schema of the connection. |
| `Infrastructure\Privacy\AccessNeedsPrivacy` | With `phil/privacy-bundle` and `access_needs.enabled`: the export and the erasure of a participant's needs, module `accessibility_info`. |
