<!-- phil-dev source-sha256=ff436bb7c7b017b95ceb70bc138fd1972beef9a43cd249ded4fc33cae0ea8cd1 -->
# Validation et stockage

## `ValidAddress`

```php
#[ValidAddress]
public ?Address $address = null;
```

Une `Address` est complète et convient à son pays ; chaque violation porte sur le chemin de son champ,
`address.postalCode`. `null` est valide.

| Code | Message |
|---|---|
| `MISSING_ERROR` | *This value is required in an address of this country.* |
| `UNUSED_ERROR` | *This value is not part of an address of this country.* |
| `INVALID_POSTAL_CODE_ERROR` | *This postal code is not one of this country or region.* |
| `UNKNOWN_SUBDIVISION_ERROR` | *This place is not one of this country.* |

## `phil_address`

Avec DoctrineBundle, le type de colonne `phil_address` : une `Address` dans une seule colonne JSON, telle que l'écrit
`AddressArray`.

```php
#[ORM\Column(nullable: true)]
private ?Address $address = null;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `Address` à `phil_address`, après le mappeur de
champs typés de l'application, et une colonne qui nomme son `type` le garde.

Une valeur qui n'est pas une `Address` est refusée à l'écriture. Un texte stocké qui n'est pas du JSON, qui est imbriqué
plus profondément qu'une adresse ou qui n'est pas une adresse est refusé à la lecture.
