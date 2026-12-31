<!-- phil-dev source-sha256=9d9cc622e4e04f52bfae08cbcd2d3e0b067a6285c27c6e1b69e35086aec76d6f -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Les tests de `tests/Unit` s'exécutent sans noyau, sans base de données et sans réseau. Ceux de `tests/Functional` font
les services de [Dans une application Symfony](symfony.md) ; ceux de `tests/Integration` ouvrent une connexion TLS vers
un serveur de la même machine, et lancent le [registre](registry.md) sur MySQL et PostgreSQL quand `PHIL_TEST_MYSQL_URL`
et `PHIL_TEST_POSTGRESQL_URL` les nomment. Tous fabriquent leurs certificats et leurs clés : aucun ne vient d'Apple ou
de Google, et ni l'un ni l'autre n'est jamais appelé.

## Tester votre registre

`Phil\WalletPasses\Test\PassRegistryContract` est une classe de test de PHPUnit. Étendez-la, donnez-lui un registre
vide, et enregistrez un passe et un changement comme le fait votre application :

```php
use Phil\WalletPasses\Apple\PassRegistry;
use Phil\WalletPasses\Test\PassRegistryContract;

final class DatabasePassRegistryTest extends PassRegistryContract
{
    protected function createRegistry(): PassRegistry
    {
        // An empty registry.
    }

    protected function addPass(PassRegistry $registry, string $passType, string $serial, string $tokenKey): void
    {
        // Insert the pass.
    }

    protected function changePass(PassRegistry $registry, string $passType, string $serial): void
    {
        // Move its change number forward.
    }
}
```

Pour le reste de vos tests, `Phil\WalletPasses\Memory\InMemoryPassRegistry` garde tout en mémoire.

## Sur de vrais téléphones

Aucun test ne le remplace. Avec votre certificat et votre compte Google en mode démo, ajoutez un billet sur un iPhone et
sur un téléphone Android, changez son heure, annulez-le, et lisez-le avec VoiceOver et TalkBack. Ce que cela seul montre
:

- que le certificat, l'équipe et l'intermédiaire reçus d'Apple sont acceptés, et que le passe s'ouvre ;
- que le service de notification d'Apple prend l'avis, et que le téléphone demande ensuite la nouvelle version ;
- que Google accepte la classe, l'objet et le lien, et qu'une seule personne peut garder le passe ;
- combien de champs entrent, et de quoi vos images ont l'air.
