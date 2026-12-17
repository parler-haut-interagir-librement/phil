<!-- phil-dev source-sha256=e13761657f0b007ddc5acee821757c09f0c2378faa3b46450127456518aa0f09 -->
# Points d'extension

## Signer avec un anneau de clés

Un service qui signe, hache ou chiffre lit les matériaux de son secret dans `KeyRings` quand il en a besoin, plutôt
qu'une fois dans son constructeur : un processus en cours voit alors une rotation sans redémarrer.

```php
use Phil\SecretsRotationBundle\Application\KeyRings;

final readonly class SignedLinks
{
    public function __construct(private KeyRings $keyRings)
    {
    }

    public function sign(string $path): string
    {
        return hash_hmac('sha256', $path, $this->keyRings->current('signed-links'));
    }

    public function verify(string $path, string $signature): bool
    {
        foreach ($this->keyRings->materials('signed-links') as $material) {
            if (hash_equals(hash_hmac('sha256', $path, $material), $signature)) {
                return true;
            }
        }

        return false;
    }
}
```

`materials()` donne la clé courante d'abord, puis la clé préparée et les précédentes qui n'ont pas été compromises. Un
secret qui n'est pas déclaré, ou dont l'anneau n'est pas encore initialisé, lève `UnknownSecret` ; un magasin illisible
lève `StorageFailure` ou `InvalidKeyRing`. Les trois sont des exceptions d'exécution : un bundle qui a un repli — les
dernières clés qu'il a lues — attrape `RuntimeException`. `KeyRingHmac` de la bibliothèque signe et vérifie sur un
anneau en temps constant.

`phil/standard-webhooks-bundle` lit ainsi ses clés de signature avec `signing_key_ring: <secret>`.

## Le magasin

`store` nomme un service de l'application qui implémente `Phil\SecretsRotation\Contract\KeyRingStoreInterface`, pour
des anneaux gardés dans une base de données ou un gestionnaire de secrets plutôt que dans des fichiers. Un
enregistrement compare la révision à laquelle l'anneau a été lu à celle du magasin et lève `StaleKeyRing` quand un
autre processus l'a dépassée : voir la documentation de la bibliothèque.

## Testeurs et rechiffrement

`testers` nomme des services `KeyTesterInterface`, interrogés avant qu'une clé préparée ne signe : un fournisseur qui
doit l'accepter, une signature vérifiée par un pair. `rewrap` nomme le service `RewrapProgressInterface` qui dit ce qui
reste chiffré sous une clé précédente, pour `retirement: after_rewrap`. Les deux sont des services de l'application,
trouvés dans un localisateur des identifiants que la configuration nomme ; un service d'un autre type est refusé à la
construction de l'inventaire.
