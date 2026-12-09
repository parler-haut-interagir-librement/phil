<!-- phil-dev source-sha256=3e36d08bac35fa5b227038f4c6a54672c491604e954bb21167b767db0de5c33c -->
# Choisir les taux

La bibliothèque calcule et détaille ; elle ne décide jamais quels taux s'appliquent. Ces décisions restent à
l'application, ou au moteur de taxation externe auquel elle les délègue :

- si un vendeur doit percevoir la taxe (inscription, seuils des petits fournisseurs) ;
- quel territoire taxe une vente (lieu de fourniture, emplacement de l'acheteur pour les ventes numériques) ;
- les taux en vigueur, que la loi modifie ;
- les mentions légales d'un reçu (numéros d'inscription).

## Taux conservés par l'application

Une application qui conserve ses taux dans sa configuration les lit en pourcentages, comme les autorités fiscales les
publient, et remet au calculateur la liste qui s'applique :

```php
use Phil\Tax\TaxRate;

final readonly class ConfiguredTaxRates
{
    /** @param array<string, array<string, array<string, string>>> $rates category => zone => code => percent */
    public function __construct(private array $rates)
    {
    }

    /** @return list<TaxRate> */
    public function ratesFor(string $taxCategory, string $zone): array
    {
        $rates = [];

        foreach ($this->rates[$taxCategory][$zone] ?? [] as $code => $percent) {
            $rates[] = TaxRate::ofPercent($code, $percent);
        }

        return $rates;
    }
}
```

Retournez chaque code une seule fois : `TaxBreakdown` refuse un code qui apparaît deux fois.

## Exemptions vérifiées sur pièce

Un revendeur qui donne ses numéros d'inscription à la TPS et à la TVQ, ou un acheteur muni d'un certificat
d'exemption, ne paie ni l'une ni l'autre une fois la pièce vérifiée par le vendeur. `TaxExemption` garde ce qui a été
vérifié : le numéro, gardé sans ses espaces et en majuscules, les codes qu'elle lève, quand elle a été vérifiée, et la
période où elle vaut, sa fin exclue.

```php
$exemption = TaxExemption::verified('1234567890 TQ 0001', ['GST', 'QST'], $verifiedAt, $validFrom, $validUntil);

$exemption->isFor($numberGivenNow);          // false once the buyer enters another number: verify it again
$exemption->remaining($rates, $order->placedAt());   // the rates still due; every rate outside the period
```

Le résolveur l'applique après avoir choisi les taux, pour une vente faite pendant qu'elle vaut. Les pièces acceptées,
leur vérification et l'adresse de facturation qui décide appartiennent à l'application : la librairie ne consulte
aucun registre. Gardez l'exemption avec la commande une fois passée, et son numéro sur le reçu, pour qu'un changement
ultérieur de la pièce ne change pas une vente passée.

## Taux calculés par un moteur

Un adaptateur au-dessus d'un moteur de taxation externe construit la ventilation à partir des montants du moteur avec
`TaxLine::reported()` et `TaxBreakdown::of()`, pour que le reçu affiche ce que le moteur a calculé, au cent près.
