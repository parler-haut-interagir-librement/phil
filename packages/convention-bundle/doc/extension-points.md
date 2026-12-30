# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the programme elsewhere | Implement `Phil\ConventionBundle\Domain\Contract\ProgrammeStore` and alias it to your service; follow the order of its lists and run `transactional()` as one unit |
| Take the locks in a store of your own | Set `lock_factory` to the service of a `LockFactory` whose store every server shares |
| Date the sign-ups with your own clock | Set `clock` to the service of a PSR-20 clock |
| Name the game masters in the frab export | Implement `Domain\Contract\PublicNames` and set `public_names` to your service |
| Refund a paid seat given up | Listen to `Domain\Event\PaidSeatReleased` and grant the refund in `phil/commerce-bundle` |
| Warn the players of a table left | Listen to `Domain\Event\GameMasterWithdrew` |
| Import from another platform | Build an `Application\Import\ImportedProgramme` — a source of your platform's prefix for each session — and give it to `ProgrammeImport::import()` |
| Tell a calendar of your own that a session is cancelled | Turn `calendar` off, implement `Domain\Contract\PublishedSessions` and alias it to your service |
| Fill the calendar's events yourself | Call `ProgrammeCalendar::draftOf()`, complete the draft, and schedule it with the calendar's `Calendar` |

The tests of the two stores share one contract, `tests/Unit/Infrastructure/ProgrammeStoreContract.php`: a store of
your own can run it.
