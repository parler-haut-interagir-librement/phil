# What follows a gift

Once a gift is recorded, the bundle thanks the donor, tells the person the donor named, and issues the official tax
receipt of a registered charity. Each is a message of `symfony/messenger` that carries the identifier of the gift only;
the worker reads the rest.

## Sending from a worker

Route the five messages to an asynchronous transport. Without a route, Messenger handles them at once, while the
payment is being recorded:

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

A bus that fails is logged and never undoes the payment. A worker faster than the commit of the payment finds no gift:
its message fails, and Messenger tries it again.

## Who the donors are

Commerce knows a customer by a stable identifier, not by a name or an address. Tell the bundle who made a gift with a
`DonorDirectory`, named by `phil_donations.donors`:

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

For a guest, `Donation::$customer` is null: find the donor from `Donation::$orderNumber`.

## The thank-you

Sent to the donor of each gift, monthly ones included, in the donor's language: the amount net of refunds, the name the
gift is made in, and the goal of the fund. A donor without an e-mail address, or a gift refunded in full, has none. It
needs `phil_donations.donors`.

## The notice of a gift made in someone's name

Sent once to the address the donor gave, in the donor's language. It names the donor, unless they stay anonymous, nobody
knows them or their name holds a web address, and never states the amount nor the donor's message. The address is
dropped from the gift once the mail left; the order keeps the options of its line, see [Personal data](privacy.md).

Both mails are plain text. Change their words in `translations/phil_donations.en.php` of the application, under the keys
`mail.*`.

## Tax receipts

`phil/receipt-email` issues, keeps and sends the receipts. The application registers its `DonationReceipts`, its
`ReceiptEmails` and its handler, with a numbering and a storage of the receipts, as that package describes; then:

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

By default, each gift has one receipt, for its amount net of the refunds made before. A tip to the platform is never on
it. The day of the gift, and so its tax year, is read in the time zone of the charity.

- **The numbering and the storage write through the connection `phil_donations.connection`**, without waiting for a
  later flush: the number, the receipt and the mark on the gift are one transaction.
- **The e-mail of the receipt is asked for once that transaction is over.** Handling a message again never issues
  a second receipt: it sends the first again.
- **A donor without a name or a postal address has no receipt**: the message goes to the failure transport. Try it again
  once their file is complete.
- **The recipient** comes from `TaxReceiptRecipients`, which your `RecipientDirectory` calls:

```php
public function donationRecipient(DonationReceipt $receipt): ?Recipient
{
    return $this->taxReceiptRecipients->recipientOf($receipt);
}
```

Whether a gift qualifies for a receipt is the charity's decision. The bundle issues receipts of money, without an
advantage to the donor. When a gift that has a receipt is refunded, `DonationRefunded` carries the receipt's number:
cancel or replace it.

### One receipt for the year

With `tax_receipts.period: year`, no receipt leaves with a gift. Once the year is over where the charity is, ask for its
receipts; without a year, the command takes the last one:

```sh
bin/console phil:donations:tax-receipts 2026
```

Each donor has one receipt per currency, which states the year and the total of their gifts, net of the refunds. The
gifts of a guest name no customer: each has a receipt of its own. Run the command again at any time: a gift recorded
late has a receipt of its own, and none is stated twice.

A receipt covers several gifts then: when one of them is refunded, `DonationRefunded` carries the number of the receipt
of the whole year.

## Payment receipts

`phil/commerce-bundle` prints the options of a line on the receipt of its order: the message, the name and the address
to tell of a gift included. Leave them out of the receipts that `phil/receipt-email` sends:

```yaml
# config/services.yaml
services:
    Phil\DonationsBundle\Infrastructure\ReceiptEmail\DonationPaymentReceipts:
        decorates: Phil\ReceiptEmail\Application\Port\PaymentReceiptSource
        arguments: ['@.inner', '@Phil\CommerceBundle\Domain\Repository\ReceiptRepository']
```

A receipt already issued does not change, and neither does the PDF that commerce writes itself, which prints them still.
