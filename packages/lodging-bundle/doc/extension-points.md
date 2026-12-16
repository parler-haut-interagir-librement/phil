# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the rooms of an event | Implement `RoomInventory` and name the service in `phil_lodging.inventory` |
| Keep the stays elsewhere | Implement `LodgingStore` and alias `Phil\LodgingBundle\Application\Contract\LodgingStore` to it |
| Run the purge from the application | Dispatch `PurgeEndedEvents` on the message bus, or call `Lodging::purgeEnded()` |

## `RoomInventory`

| Method | Contract |
|---|---|
| `rooms(string $event): list<Room>` | The rooms of the event, in the order the planner prefers them when a guest named none; `[]` for an event it does not know. |
| `blocks(string $event): list<RoomBlock>` | The blocks a hotel holds for the event; `[]` when there are none. |

Rooms hold no personal data. An inventory read from the application's reservation resources is the usual one; the
bundle registers `InMemoryRoomInventory`, empty, until one is named.

## `LodgingStore`

A guest has at most one stay and one bed per event: saving another replaces it. Lists come in guest identifier order,
or in event identifier order for a guest's data across events. `removeStay()` removes the bed too; `forget()` removes
a guest's stays and beds in every event; `purge()` removes an event with its stays and beds. The bundle's stores are
`DbalLodgingStore` and `InMemoryLodgingStore`; a store of the application keeps the same contract, which
`tests/Contract/LodgingStoreTestCase.php` checks.
