# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Menu` | A valid menu in one language and one currency; finding items, changing their availability, and the menu the guests read. |
| `MenuSection` | A heading of the menu, its description and its items. |
| `MenuItem` | An item: name, price, description, allergens, diets, availability and variants; whether it is listed or sold out. |
| `Variant` | One way to order an item, at its own price and availability. |
| `Allergen` | The fourteen allergens a menu declares, in the order of EU Regulation 1169/2011. |
| `Diet` | A diet an item suits, with its schema.org `RestrictedDiet`. |
| `Availability` | Available, sold out or hidden. |
| `Wording` | The words written around the menu's texts, in English, in French or the application's. |
| `Spot` | A table or a counter under a random token; the address of its menu. |
| `MenuQr` | The code of an address as SVG, and the printed card of a spot. |
| `Format\MenuJson` | The stored form of a menu, as JSON or as an array. |
| `Html\MenuHtml` | Writes the menu as an accessible page. |
| `JsonLd\MenuJsonLd` | Writes the menu as a schema.org `Menu`, as an array or as JSON for a script element. |
| `Exception\QrMenuException` | Every exception the library throws. |
| `Exception\InvalidMenu` | A menu, a spot or a stored menu that breaks a rule, with the place and the reason. |
| `Exception\UnknownItem` | A change that names an item or a variant the menu lacks, with its id. |
