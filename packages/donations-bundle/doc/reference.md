# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\DonationsBundle\PhilDonationsBundle` | The bundle: its configuration `phil_donations` and its services. |
| `Phil\DonationsBundle\Domain\Frequency` | Once, or every month. |
| `Phil\DonationsBundle\Domain\Fund\Fund` | What donors give to: bounds in one currency, suggested amounts, monthly gifts, tips, goal. |
| `Phil\DonationsBundle\Domain\Fund\TipPolicy` | The tip suggested to the platform, zero first. |
| `Phil\DonationsBundle\Domain\Fund\FundingGoal` | A balance or a year's budget, a starting amount and steps, as `phil/milestones` milestones. |
| `Phil\DonationsBundle\Domain\Fund\GoalBasis` | `balance` or `annual_budget`. |
| `Phil\DonationsBundle\Domain\Fund\GoalStanding` | Where a goal stands: raised, target, percent, bar, remaining, for a page or a message. |
| `Phil\DonationsBundle\Domain\Fund\ProgressBar` | The width of a bar, logarithmic below 30 %, then linear. |
| `Phil\DonationsBundle\Domain\Donation\Donation` | A gift received, with its tribute, message, anonymity and refunds. |
| `Phil\DonationsBundle\Domain\Donation\DonationLine` | The sellable identifier of a gift's line: fund, frequency, pledge. |
| `Phil\DonationsBundle\Domain\Donation\Tribute` | A gift made in someone's name, and the address to tell of it. |
| `Phil\DonationsBundle\Domain\Donation\TributeKind` | In honour or in memory. |
| `Phil\DonationsBundle\Domain\Donation\Pledge` | A monthly pledge: its day, its next due date, its charges. |
| `Phil\DonationsBundle\Domain\Donation\PledgeStatus` | Active, paused or cancelled. |
| `Phil\DonationsBundle\Domain\Contract\FundRepository` | The funds. |
| `Phil\DonationsBundle\Domain\Contract\DonationRepository` | The gifts, and what a fund collected. |
| `Phil\DonationsBundle\Domain\Contract\PledgeRepository` | The pledges: the active ones of a fund, those due, a donor's. |
| `Phil\DonationsBundle\Domain\Event\DonationReceived` | A gift recorded, by identifiers, with its time; a `Phil\Ddd\Event\DomainEvent`. |
| `Phil\DonationsBundle\Domain\Exception\DonationRefused` | A fund, a goal, a gift or a pledge refused, with the reason. |
| `Phil\DonationsBundle\Application\ConfiguredFunds` | The funds of the configuration. |
| `Phil\DonationsBundle\Application\Goals` | The standing of a fund's goal, counted from the stores. |
| `Phil\DonationsBundle\Application\Pledges` | The pledges due, and a donor's pause, resume and cancellation. |
| `Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables` | What a gift and a tip are to commerce: what is sold and its options. |
| `Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases` | Records the gifts of an order paid. |
| `Phil\DonationsBundle\Infrastructure\Commerce\DonationRefunds` | Takes a refund off the gifts of its order. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations` | The gifts in `phil_donation`. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges` | The pledges in `phil_donation_pledge`. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables` | The two tables, added to a schema. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\SchemaListener` | Adds the tables to the schema the ORM generates. |
| `Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations` | The gifts in memory. |
| `Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges` | The pledges in memory. |
| `Phil\DonationsBundle\Domain\Fund\Share` | The share of an amount a part of a whole stands for. |
| `Phil\DonationsBundle\Domain\Event\DonationRefunded` | A part of a gift gone back, with the number of its tax receipt. |
| `Phil\DonationsBundle\Application\Donor` | Who made a gift: e-mail address, name, language, postal address. |
| `Phil\DonationsBundle\Application\Port\DonorDirectory` | Who the donors are; the application implements it. |
| `Phil\DonationsBundle\Application\Port\PledgeBilling` | Takes the monthly charges of a pledge over. |
| `Phil\DonationsBundle\Application\Message\SendThankYou` | Thanks the donor of a gift. |
| `Phil\DonationsBundle\Application\Message\SendTributeNotice` | Tells the person the donor named. |
| `Phil\DonationsBundle\Application\Message\IssueTaxReceipt` | Issues the tax receipt of a gift. |
| `Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt` | Issues one tax receipt for a donor's gifts of a year. |
| `Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharge` | A month of a pledge charged by another module. |
| `Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharges` | Recognizes the order lines that charge a pledge. |
| `Phil\DonationsBundle\Infrastructure\Console\TaxReceiptsCommand` | `phil:donations:tax-receipts`: asks for the tax receipts of a year. |
| `Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServices` | The services that lean on an optional package. |
| `Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServicesPass` | Leaves out the mails without Messenger, the Mailer or the translator. |
| `Phil\DonationsBundle\Infrastructure\Mailer\DonationMail` | Writes the thank-you and the notice. |
| `Phil\DonationsBundle\Infrastructure\Messenger\DonationFollowUps` | Asks a worker for what follows a gift. |
| `Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler` | Sends the thank-you. |
| `Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler` | Sends the notice, then drops the address. |
| `Phil\DonationsBundle\Infrastructure\Privacy\DonationsPrivacy` | The gifts in the access and erasure requests. |
| `Phil\DonationsBundle\Infrastructure\Privacy\TributeAddressPurger` | Drops the addresses no notice took. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\Charity` | The charity that issues the tax receipts. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\DonationPaymentReceipts` | The payment receipts without the texts of a gift. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueTaxReceiptHandler` | Issues the tax receipt of a gift, once. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueYearlyTaxReceiptHandler` | Issues the tax receipt of a donor's year, once. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptIssuer` | Writes the receipt of one or several gifts of a donor. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients` | Who receives a tax receipt. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\YearlyTaxReceipts` | Asks for the receipts of a year, one per donor and currency. |
| `Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionBilling` | Charges the pledges through the subscriptions. |
| `Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionCharges` | Recognizes the months ordered by the subscriptions. |
| `Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionEndings` | Pauses or cancels a pledge whose subscription ended. |
