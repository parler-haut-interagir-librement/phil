# Personal data

The gifts hold the customer identifier of the donor, their message, the name a gift is made in and the address to tell
of it: that address is a third party's, given by the donor.

With `phil/privacy-bundle` registered, the module `donations` answers the access and erasure requests. The data subject
is a donor, by their customer identifier, or the person to be told of a gift, by their e-mail address.

| Request | Donor | Person to be told |
|---|---|---|
| Access | Their gifts and their pledges | The name and the date of each notice not sent yet; never who gave, nor how much |
| Erasure | Pledges cancelled; identifier, message and names dropped; amounts, dates and order numbers kept for the accounts | The address dropped |

The orders, the subscriptions and the tax receipts issued belong to their own modules. **The order keeps the options the
donor chose on its line**, the message, the name and the address to tell of the gift included: dropping them from the
gift leaves them there, and `phil/commerce-bundle` erases none of them yet. Erase them in the application, or leave the
address out of your form if you cannot. The payment receipts can leave them out, see
[What follows a gift](follow-ups.md#payment-receipts).

The gifts of a guest name no customer: find them by their order, with `DonationRepository::ofOrder()`.

An address is dropped from the gift as soon as its notice is sent. For those no notice took, give the store
`phil_donation.tribute_notify` a rule with the mechanism `job` in your retention schedule: `TributeAddressPurger`
applies it.
