<!-- phil-dev source-sha256=9dd56ac75a17bcb2f931ac7db8289614aad277acbbe91bf0bdd7ea1cc2143dce -->
# La suite d'un don

Une fois un don enregistré, le bundle remercie le donateur, avise la personne que le donateur a nommée, et émet le reçu
fiscal officiel d'un organisme de bienfaisance enregistré. Chacun est un message de `symfony/messenger` qui ne porte que
l'identifiant du don ; le processus de travail lit le reste.

## Envoyer hors de la requête

Dirigez les cinq messages vers un transport asynchrone. Sans route, Messenger les traite sur-le-champ, pendant que le
paiement s'enregistre :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        routing:
            Phil\DonationsBundle\Application\Message\SendThankYou: async
            Phil\DonationsBundle\Application\Message\SendTributeNotice: async
            Phil\DonationsBundle\Application\Message\IssueTaxReceipt: async
            Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt: async
            Phil\ReceiptEmail\Infrastructure\Messenger\SendDonationReceipt: async
```

Un bus en panne est journalisé et n'annule jamais le paiement. Un processus plus rapide que la validation du paiement ne
trouve pas le don : son message échoue, et Messenger le reprend.

## Qui sont les donateurs

Le commerce connaît un client par un identifiant stable, pas par un nom ni une adresse. Dites au bundle qui a fait un
don par un `DonorDirectory`, que nomme `phil_donations.donors` :

```php
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Domain\Donation\Donation;

final readonly class AccountDonors implements DonorDirectory
{
    public function __construct(private AccountRepository $accounts)
    {
    }

    public function donorOf(Donation $donation): ?Donor
    {
        $account = null === $donation->customer ? null : $this->accounts->find($donation->customer);

        return null === $account ? null : new Donor($account->email, $account->fullName, $account->locale, $account->addressLines);
    }
}
```

Pour un invité, `Donation::$customer` est nul : trouvez le donateur à partir de `Donation::$orderNumber`.

## Le remerciement

Envoyé au donateur de chaque don, mensuels compris, dans sa langue : le montant net des remboursements, le nom au nom
duquel le don est fait, et l'objectif du fonds. Un donateur sans adresse courriel, ou un don remboursé en entier, n'en a
pas. Il demande `phil_donations.donors`.

## L'avis d'un don fait au nom de quelqu'un

Envoyé une fois à l'adresse que le donateur a donnée, dans la langue du donateur. Il nomme le donateur, à moins qu'il
reste anonyme, que personne ne le connaisse ou que son nom contienne une adresse web, et ne donne jamais le montant ni
le message du donateur. L'adresse est effacée du don une fois le courriel parti ; la commande garde les options de sa
ligne, voir [Renseignements personnels](privacy.md).

Les deux courriels sont en texte brut. Changez leurs mots dans `translations/phil_donations.fr.php` de l'application,
sous les clés `mail.*`.

## Les reçus fiscaux

`phil/receipt-email` émet, garde et envoie les reçus. L'application inscrit son `DonationReceipts`, son `ReceiptEmails`
et son gestionnaire de message, avec une numérotation et un stockage des reçus, comme ce paquet le décrit ; ensuite :

```yaml
phil_donations:
    donors: App\Donation\AccountDonors
    tax_receipts:
        enabled: true
        funds: [general]
        charity:
            name: Example Foundation
            address: ['1 Example Street', 'Montréal QC H2X 1Y4']
            registration_number: '123456789 RR 0001'
            issued_in: Montréal
            signatory: Jane Example
            time_zone: America/Toronto
```

Par défaut, chaque don a un seul reçu, de son montant net des remboursements faits avant. Un pourboire à la plateforme
n'y est jamais. Le jour du don, et donc son année d'imposition, se lit dans le fuseau horaire de l'organisme.

- **La numérotation et le stockage écrivent par la connexion `phil_donations.connection`**, sans attendre un `flush`
  ultérieur : le numéro, le reçu et la marque sur le don forment une seule transaction.
- **Le courriel du reçu est demandé une fois cette transaction terminée.** Traiter un message de nouveau n'émet
  jamais un second reçu : le premier est renvoyé.
- **Un donateur sans nom ou sans adresse postale n'a pas de reçu** : le message va au transport des échecs. Reprenez-le
  une fois son dossier complet.
- **Le destinataire** vient de `TaxReceiptRecipients`, que votre `RecipientDirectory` appelle :

```php
public function donationRecipient(DonationReceipt $receipt): ?Recipient
{
    return $this->taxReceiptRecipients->recipientOf($receipt);
}
```

Savoir si un don donne droit à un reçu revient à l'organisme. Le bundle émet des reçus de dons en argent, sans avantage
pour le donateur. Quand un don qui a un reçu est remboursé, `DonationRefunded` porte le numéro du reçu : annulez-le ou
remplacez-le.

### Un seul reçu pour l'année

Avec `tax_receipts.period: year`, aucun reçu ne part avec un don. Une fois l'année terminée là où est l'organisme,
demandez ses reçus ; sans année, la commande prend la dernière :

```sh
bin/console phil:donations:tax-receipts 2026
```

Chaque donateur a un reçu par devise, qui donne l'année et le total de ses dons, net des remboursements. Les dons d'un
invité ne nomment aucun client : chacun a son propre reçu. Relancez la commande quand vous voulez : un don enregistré en
retard a son propre reçu, et aucun n'est compté deux fois.

Un reçu couvre alors plusieurs dons : quand l'un d'eux est remboursé, `DonationRefunded` porte le numéro du reçu de
toute l'année.

## Les reçus de paiement

`phil/commerce-bundle` imprime les options d'une ligne sur le reçu de sa commande, dont le message, le nom et l'adresse
à aviser d'un don. Retirez-les des reçus qu'envoie `phil/receipt-email` :

```yaml
# config/services.yaml
services:
    Phil\DonationsBundle\Infrastructure\ReceiptEmail\DonationPaymentReceipts:
        decorates: Phil\ReceiptEmail\Application\Port\PaymentReceiptSource
        arguments: ['@.inner', '@Phil\CommerceBundle\Domain\Repository\ReceiptRepository']
```

Un reçu déjà émis ne change pas, ni le PDF que le commerce écrit lui-même, qui les imprime encore.
