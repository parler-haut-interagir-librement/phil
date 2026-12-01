<!-- phil-dev source-sha256=632f7d4fb6f0fcddcb657e7ef06ad808e5ad70c07e932e141a39f951e04d8e14 -->
# Doctrine

## Le type de colonne `phil_measurement`

Une `Measurement` dans une seule colonne de chaîne, sous la forme de son texte : son nombre décimal exact et son code
d'unité, `12.5 kg`, jamais un nombre à virgule flottante.

```php
#[ORM\Column]
public Measurement $weight;

#[ORM\Column(length: 40, nullable: true)]
public ?Measurement $length = null;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `Measurement` à `phil_measurement`, après le
mappeur de champs typés de l'application, et une colonne qui nomme son `type` le garde.

La colonne contient 100 caractères à moins que le mappage ne donne sa `length` : un nombre décimal canonique de
18 chiffres significatifs, une espace et un code de 64 octets y tiennent. Le texte est relu par le registre de
l'application, de sorte que ses propres unités sont connues ; une unité que le registre ne contient plus, ou un texte
qui n'est pas une mesure, fait échouer l'hydratation avec `ValueNotConvertible` de Doctrine plutôt que de passer sans
vérification.

Le bundle enregistre le type à son démarrage, construit avec le registre de l'application, sauf si `doctrine_type`
vaut `false` ; il n'est pas déclaré sous `doctrine.dbal.types`, ce qui le construirait sans son registre.

## Deux colonnes pour trier ou additionner en SQL

Une colonne de texte se trie comme du texte. Une mesure à trier, à filtrer ou à additionner en SQL est mappée sur deux
colonnes, un `decimal`, que Doctrine donne sous forme de chaîne, et un code d'unité, dans une unité choisie une fois
pour la colonne :

```php
#[ORM\Column(type: 'decimal', precision: 18, scale: 6)]
private string $weightValue;

#[ORM\Column(length: 64)]
private string $weightUnit;

public function weight(UnitRegistry $units): Measurement
{
    return $units->measurement($this->weightValue, $this->weightUnit);
}

public function setWeight(Measurement $weight, UnitRegistry $units): void
{
    $inKilograms = $weight->convertTo($units->unit('kg'));
    $this->weightValue = $inKilograms->toFixedDecimal(6);
    $this->weightUnit = 'kg';
}
```

La valeur est arrondie à l'échelle de la colonne à son écriture : six chiffres d'un kilogramme, c'est un milligramme.
