<!-- phil-dev source-sha256=a803d2616c7ef33eb6cbd6f2caf6f32eccc90e24fbc58f1b1249df5fc2277df6 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version de `phil/commerce-returns-bundle` à la suivante, et ce qu'une application doit faire. Le
[journal des modifications](CHANGELOG.fr.md) liste tous les changements.

## De la 0.4.0 à la 0.4.1

### Deux colonnes pour les taxes de la livraison

Un retour qui rend la livraison rend maintenant aussi ses taxes, gardées à part sur le retour et sur sa note de crédit.
Générez la migration avec `doctrine:migrations:diff` et passez-la avant que le nouveau code serve une requête. Elle
contient ces instructions, les mêmes sur MySQL, MariaDB, PostgreSQL et SQLite :

```sql
ALTER TABLE phil_commerce_return ADD delivery_taxes BIGINT DEFAULT 0 NOT NULL;
ALTER TABLE phil_commerce_return_credit_note ADD delivery_taxes BIGINT DEFAULT 0 NOT NULL;
```

Les retours et les notes de crédit déjà stockés lisent zéro et gardent leur valeur : les taxes qu'un retour précédent n'a
pas rendues ne sont pas rattrapées. Pour les trouver, listez les retours dont `delivery_refund` est supérieur à zéro, et
comparez chacun aux taxes de la livraison sur le reçu de la commande.

Une application qui taxe elle-même la livraison, sans `phil/commerce-logistics-bundle`, donne l'origine `shipping` à ses
ajustements de taxe, sinon ils restent hors du retour. Voir [La livraison](doc/fr/returns.md#la-livraison).
