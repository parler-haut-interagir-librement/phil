# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the funds elsewhere, edited in an administration | Alias `FundRepository` to your own service |
| Store the gifts or the pledges another way | Alias `DonationRepository` or `PledgeRepository` to your own service; `InMemoryDonations` and `InMemoryPledges` serve the tests |
| Say who the donors are | Name your `DonorDirectory` in `phil_donations.donors`; see [What follows a gift](follow-ups.md) |
| Do more once a gift is received | Listen to `DonationReceived`, and read the gift from `DonationRepository` |
| Cancel a tax receipt after a refund | Listen to `DonationRefunded`, which carries the receipt's number |
| Charge the pledges due | Run `Pledges::due()` on a schedule, and open for each an order of `DonationLine::renewal()` paid by the donor's stored method |
| Charge the pledges with another module | Alias `PledgeBilling` to your own service, and `PledgeCharges` to what recognizes its order lines |
| Show a goal | Call `Goals::standing()`; recall it in a message with `GoalStanding::forMessage()` |
| Announce or reward a step reached | Advance `FundingGoal::$milestones` and listen to `MilestoneUnlocked` of `phil/milestones` |
| Translate the lines and their options | Add the keys to your own catalog `phil_donations`; see [Configuration](configuration.md#words) |
| Tax a gift or a tip | Map `phil_donations.tax_category` and `tip_tax_category` in the tax rate resolver of commerce |
