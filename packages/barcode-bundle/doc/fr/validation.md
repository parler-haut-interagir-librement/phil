<!-- phil-dev source-sha256=401f7406598ab24385b63636d9755293582632496cbcef6e9f7809c5af727b6c -->
# Validation

Les contraintes du bundle se trouvent dans `Phil\BarcodeBundle\Infrastructure\Validator\Attribute`. Chacune tient null
et la chaîne vide pour valides — ajoutez `NotBlank` pour exiger une valeur — et une valeur qui n'est ni une chaîne ni
`Stringable` est refusée avec l'`UnexpectedValueException` de Symfony. Leurs messages sont traduits en français, dans le
domaine `validators`.

| Contrainte | Vérifie | Options | Codes |
|---|---|---|---|
| `Gtin` | Des chiffres de l'une des longueurs permises, et leur chiffre de contrôle GS1 ; les espaces et les traits d'union ne sont pas permis | `lengths`, `[8, 12, 13, 14]` par défaut ; `formatMessage`, `checksumMessage` | `INVALID_FORMAT_ERROR`, `CHECKSUM_FAILED_ERROR` |
| `Upc` | Un UPC-A de douze chiffres, ou un UPC-E de huit du système de numérotation 0 ou 1, et le chiffre de contrôle de l'UPC-A | `allowUpcE`, `true` par défaut ; `formatMessage`, `checksumMessage` | `INVALID_FORMAT_ERROR`, `CHECKSUM_FAILED_ERROR` |
| `Code128` | Des caractères ASCII, autant que permis | `maxLength`, de 1 à 128, 128 par défaut ; `charactersMessage`, `lengthMessage` | `INVALID_CHARACTERS_ERROR`, `TOO_LONG_ERROR` |
| `Gs1` | Une légende GS1 ou des données avec le séparateur de groupe, chaque identifiant connu et chaque valeur de son format, et les identifiants exigés présents | `required`, comme `['01', '17']` ; `message`, `missingMessage` | `INVALID_ERROR`, `MISSING_IDENTIFIER_ERROR` |

La violation de `Gs1` porte l'`InvalidBarcode` de la bibliothèque comme cause, qui dit ce qui ne va pas. Un ISBN est
vérifié avec la contrainte `Isbn` propre à Symfony.

```php
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Code128;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gs1;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gtin;
use Symfony\Component\Validator\Constraints\Isbn;

final class Product
{
    #[Gtin(lengths: [8, 12, 13])]
    public string $gtin = '';

    #[Code128(maxLength: 20)]
    public string $sku = '';

    #[Gs1(required: ['01', '10'])]
    public string $lotLabel = '';

    #[Isbn]
    public string $isbn = '';
}
```
