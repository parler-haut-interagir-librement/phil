<!-- phil-dev source-sha256=a0b131880a31ef0a20a00519556bc98ca5a77a62f8cbe01879447b18e241daf4 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version de `phil/commerce-pos-bundle` à la suivante, et ce qu'une application doit faire. Le
[journal des modifications](CHANGELOG.fr.md) liste tous les changements.

## De la 0.5.0 à la 0.6.0

### Trois colonnes

Générez la migration avec `doctrine:migrations:diff` et passez-la avant que le nouveau code ne serve une requête. Chaque
colonne accepte `NULL`, que lisent les rangées déjà enregistrées. Elle contient ces instructions, sur MySQL 8.4 :

```sql
ALTER TABLE phil_commerce_pos_register ADD tax_zone VARCHAR(64) DEFAULT NULL;
ALTER TABLE phil_commerce_pos_session ADD tax_zone VARCHAR(64) DEFAULT NULL;
ALTER TABLE phil_commerce_pos_imported_sale ADD short_lines JSON DEFAULT NULL;
```

### Donnez une zone de taxe à chaque caisse

Les ventes hors ligne sont maintenant taxées, dans la zone de la session, sinon de la caisse, sinon de son canal. Une
caisse qui n'en a aucune importe ses ventes hors ligne sans taxe, avec un avertissement au journal. Une vente faite en
ligne prend la même zone quand `RegisterCheckout::start()` commence son panier : un panier qui n'en avait pas est maintenant
taxé dans celle du canal de sa caisse. Voir [La zone de taxe](doc/fr/register.md#la-zone-de-taxe).

### Regardez les ventes déjà importées

Les ventes hors ligne importées avant la 0.6.0 ne portent aucune taxe, et ne sont pas corrigées.
`phil:commerce-pos:untaxed-sales` les liste. Voir
[Les ventes importées sans taxe](doc/fr/offline.md#les-ventes-importées-sans-taxe).

### Services construits à la main

Le conteneur n'a besoin de rien. Une application qui construit elle-même ces services passe un `SaleTaxZones` : à
`RegisterCheckout`, avant le libellé du pourboire, et à `OfflineSales`, avant la porte.
