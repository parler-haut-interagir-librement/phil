<!-- phil-dev source-sha256=d9d1c6894dad284059338fe73b9a1a7aaa756b00236bc5c8121621b30ff97897 -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/convention-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.2 à la 0.3

### Une table pour les remboursements traités

La programmation garde l'identifiant de chaque remboursement traité, pour qu'un remboursement reçu de nouveau ne retire
aucune autre place. Avec l'ORM, écrivez et lancez la migration au déploiement :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Elle crée `phil_convention_refunds` et ne change aucune autre table. Sans l'ORM, ajoutez la table depuis
`ProgrammeTables::configure()`. Tant qu'elle n'existe pas, le remboursement d'une commande qui tient des places échoue
dans `SessionRefunds`.

Les remboursements traités par la 0.2 ne sont pas dans la table : si l'un d'eux est annoncé de nouveau après la mise à
niveau, il est traité comme un nouveau. Terminez les remboursements interrompus de phil/commerce-bundle avant la mise à
niveau, et vérifiez les places des commandes remboursées en partie.

### Un magasin à vous

`ProgrammeStore` gagne `recordRefund(string $id, string $order): bool` : elle garde l'identifiant et rend vrai, ou rend
faux quand il était déjà gardé. Ce qu'elle écrit est annulé avec le reste quand le travail de `transactional()` échoue.
