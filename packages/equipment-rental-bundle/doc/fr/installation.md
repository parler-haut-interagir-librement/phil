<!-- phil-dev source-sha256=4b1e07305074138468ba5b68351368c2163c3add72ede18a0407c6969852d504 -->
# Installation

Enregistrez le bundle avec `phil/stockroom-bundle`, dont il loue les articles, `phil/money-bundle`, dont le champ lit
les montants, et `phil/ux-kit-bundle`, qui dessine les pages. Avec Symfony Flex, la recette écrit la configuration et
monte les routes sous `/rental`.

## Les tables

Les neuf tables sont sur la connexion de `phil_stockroom`. Le bundle ne livre aucune migration :

- avec l'ORM de Doctrine, `doctrine:migrations:diff` les trouve ;
- sans lui, `phil:equipment-rental:schema` montre le SQL, et `--force` l'exécute.

Avec `phil_stockroom.store: memory`, les locations sont aussi en mémoire, pour les tests : il n'y a alors ni page, ni
effacement, ni module de vie privée.

## Les pages

```yaml
# config/routes/phil_equipment_rental.yaml
phil_equipment_rental:
    resource: '@PhilEquipmentRentalBundle/config/routes.php'
    prefix: /rental
```

Les pages demandent Twig, les formulaires, le traducteur, la session et la protection CSRF du FrameworkBundle, et le
SecurityBundle : sans vérificateur d'autorisation, les pages du personnel sont refusées à tout le monde. Sans
`PhilUxKitBundle`, il n'y a aucune page. Elles dessinent ces recettes de `phil/ux-kit-bundle` :

```shell
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install error-summary --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

Elles sont cherchées dans le sous-dossier de composants de la configuration `ux_toolkit` ; là où le Toolkit n'est pas
actif, souvent en production, répétez-le dans `phil_ux_kit.components.subdirectory`. Le kit écrit au journal les
recettes qui manquent.

Donnez à votre personnel les rôles de la [configuration](configuration.md).

## Les commandes planifiées

| Commande | Fréquence | Ce qu'elle fait |
|---|---|---|
| `phil:equipment-rental:expire-holds` | Toutes les cinq minutes | Marque comme expirées les retenues dont le temps est passé. Leurs pièces sont déjà libres. |
| `phil:equipment-rental:forget` | Chaque jour | Termine les effacements en attente, et retire les locations gardées assez longtemps. |

Avec Symfony Scheduler :

```php
#[AsSchedule]
final class RentalSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return new Schedule()->with(
            RecurringMessage::every('5 minutes', new RunCommandMessage('phil:equipment-rental:expire-holds')),
            RecurringMessage::cron('15 3 * * *', new RunCommandMessage('phil:equipment-rental:forget')),
        );
    }
}
```
