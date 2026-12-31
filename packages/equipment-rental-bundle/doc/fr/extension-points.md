<!-- phil-dev source-sha256=8b51f50a76b1eda491b3e3067fcb3ed13f5c639fec2f17cd5c7087a79a9ca5c9 -->
# Points d'extension

Ils peuvent encore changer jusqu'à la 1.0.

| Point | Ce que vous donnez |
|---|---|
| `Application\Contract\Renters` | Qui est la personne d'une requête, et le nom à montrer pour un identifiant |
| `Phil\EquipmentRental\Contract\DepositHolder` | Le fournisseur de paiement des dépôts |
| `Phil\Reservation\Contract\Availability` | Les heures du comptoir |
| L'étiquette `phil_equipment_rental.rule` | Vos propres règles, chacune un `Phil\Reservation\Contract\Rule` ; `priority` les ordonne |
| `pages.layout` | Le gabarit des pages |
| `templates/bundles/PhilEquipmentRentalBundle/` | Un de vos gabarits à la place d'un de ceux du bundle |

```php
#[AutoconfigureTag('phil_equipment_rental.rule', ['priority' => 10])]
final readonly class NoticeRule implements Rule
```

`Renters::current()` donne un identifiant à vous, jamais une adresse courriel. Le nom que donne `label()` est montré au
comptoir et n'est jamais gardé.

## Événements

| Événement | Quand |
|---|---|
| `Event\PhotosForgotten` | Des locations ne nomment plus certaines photos : effacez leurs fichiers |
| `Event\AccessoriesMissing` | Une salle est réservée sans ses accessoires |

Ceux de `phil/equipment-rental` — `RentalHeld`, `RentalConfirmed`, `RentalHandedOver`, `PiecesReturned`, `RentalSettled`
et les autres — passent par le même répartiteur. C'est de là que partent vos messages.
