# Upgrade

[Français](UPGRADE.fr.md)

What changes from one version of `phil/commerce-pos-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.5.0 to 0.6.0

### Three columns

Generate the migration with `doctrine:migrations:diff` and run it before the new code serves a request. Every column is
nullable, and the rows already stored read `NULL`. It holds these statements, on MySQL 8.4:

```sql
ALTER TABLE phil_commerce_pos_register ADD tax_zone VARCHAR(64) DEFAULT NULL;
ALTER TABLE phil_commerce_pos_session ADD tax_zone VARCHAR(64) DEFAULT NULL;
ALTER TABLE phil_commerce_pos_imported_sale ADD short_lines JSON DEFAULT NULL;
```

On MySQL and MariaDB, the same diff also brings the order numbers and the identifiers of people to `utf8mb4_bin`: list the
rows to correct before running it, as [Upgrading to 0.6](doc/installation.md#upgrading-to-06) says.

### Give every register a tax zone

Offline sales are now taxed, in the zone of the session, else of the register, else of its channel. A register without
any of them imports its offline sales without tax, with a warning in the log. A sale rung up online takes the same zone
once `RegisterCheckout::start()` starts its cart: a cart that had none is now taxed in its register's channel's. See
[The tax zone](doc/register.md#the-tax-zone).

### Look at the sales already imported

The offline sales imported before 0.6.0 hold no tax, and are not corrected. `phil:commerce-pos:untaxed-sales` lists them.
See [The sales imported without tax](doc/offline.md#the-sales-imported-without-tax).

### Services built by hand

The container needs nothing. An application that builds these services itself passes a `SaleTaxZones`: to
`RegisterCheckout`, before the tip label, and to `OfflineSales`, before the gate.
