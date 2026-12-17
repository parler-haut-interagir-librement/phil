<!-- phil-dev source-sha256=606fe4c08c54484409614dcd7e016b5cc376fae0de9fc3730afae46b60584612 -->
# Installation

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Doctrine DBAL 4.6 ou plus récent avec DoctrineBundle.
`symfony/console` donne les commandes ; `doctrine/orm` ajoute les tables au schéma qu'il génère.

## Installer

```sh
composer require phil/content-transfer-bundle
```

La recette Flex inscrit `Phil\ContentTransferBundle\PhilContentTransferBundle` et écrit
`config/packages/phil_content_transfer.yaml`, l'import actif et l'export inactif.

## Les sites de l'application

La bibliothèque ne lit ni n'écrit aucun enregistrement elle-même. Sur le site cible, l'application implémente
`Phil\ContentTransfer\Contract\TargetSiteInterface`, qui trouve, crée et met à jour ses enregistrements, et le nomme
dans `import.target`. Sur le site source, elle implémente `Phil\ContentTransfer\Contract\SourceSiteInterface`, qui lit
ses enregistrements comme des éléments, et le nomme dans `export.source`. Le conteneur ne se construit pas tant qu'un
côté actif n'a pas son site. Un site qui ne fait qu'exporter met `import.enabled` à false.

## Les tables

Avec l'ORM, `bin/console doctrine:migrations:diff` écrit la migration qui crée `phil_content_transfer_identities` et
`phil_content_transfer_receipts`. Sans lui, créez-les depuis `ContentTransferTables::configure()`. Sur MySQL, le
`max_allowed_packet` du serveur doit laisser entrer le plus gros paquet : 64 Mio.

## La route de l'export

Le site source monte l'export à la main une fois `export.enabled` à true :

```yaml
# config/routes/phil_content_transfer.yaml
phil_content_transfer:
    resource: '@PhilContentTransferBundle/config/routes.php'
    prefix: /content-transfer
```

L'export est alors `GET /content-transfer/export`. Il s'authentifie par ses propres jetons : le pare-feu le laisse
passer sans session.
