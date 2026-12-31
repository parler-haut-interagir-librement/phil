# Extension points

These may still change until 1.0.

| Point | What you give |
|---|---|
| `Application\Contract\Renters` | Who the person of a request is, and the name to show for an identifier |
| `Phil\EquipmentRental\Contract\DepositHolder` | The payment provider of the deposits |
| `Phil\Reservation\Contract\Availability` | The hours of the counter |
| The tag `phil_equipment_rental.rule` | Your own rules, each a `Phil\Reservation\Contract\Rule`; `priority` orders them |
| `pages.layout` | The layout of the pages |
| `templates/bundles/PhilEquipmentRentalBundle/` | A template of yours in place of one of the bundle |

```php
#[AutoconfigureTag('phil_equipment_rental.rule', ['priority' => 10])]
final readonly class NoticeRule implements Rule
```

`Renters::current()` gives an identifier of your own, never an e-mail address. The name `label()` gives is shown at the
counter and never kept.

## Events

| Event | When |
|---|---|
| `Event\PhotosForgotten` | Rentals no longer name some photos: delete their files |
| `Event\AccessoriesMissing` | A room is reserved without its accessories |

Those of `phil/equipment-rental` — `RentalHeld`, `RentalConfirmed`, `RentalHandedOver`, `PiecesReturned`, `RentalSettled`
and the others — go through the same dispatcher. They are where you send your messages from.
