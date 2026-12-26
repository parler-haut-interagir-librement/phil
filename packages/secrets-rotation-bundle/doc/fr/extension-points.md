<!-- phil-dev source-sha256=2e0691515b475353cf64fc76d2e0b919df90d46882f5aec6929fe25964ddf230 -->
# Points d'extension

## Signer avec un anneau de clés

Un service qui signe lit les matériaux de son secret dans `KeyRings` quand il en a besoin, plutôt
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

## Lire ce qu'une ancienne clé a écrit

`materials()` écarte les clés compromises : avec elle, une compromission rend illisible tout ce qu'elles ont chiffré, et
une liste de recherche oublie tout ce qu'elles ont haché. Un service qui déchiffre, ou qui cherche dans une liste de
recherche à clé, prend `readingMaterials()` : la clé courante d'abord, puis chaque autre clé qui a déjà écrit, clés
compromises comprises.

```php
$hashes = array_map(static fn (string $material): string => hash_hmac('sha256', $address, $material), $this->keyRings->readingMaterials('deleted-addresses'));
```

**Ne vérifiez jamais une signature, un jeton ou un lien avec `readingMaterials()`** : qui tient la clé qui a fui en
signerait un. Une valeur lue sous une clé compromise a la même limite : déchiffrez-la avec authentification, et
chiffrez-la de nouveau sous `current()`.

## Webhooks

`phil/standard-webhooks-bundle` lit ainsi ses clés de signature avec `signing_key_ring: <secret>`.

## Le magasin

`store` nomme un service de l'application qui implémente `Phil\SecretsRotation\Contract\KeyRingStoreInterface`, pour
des anneaux gardés dans une base de données ou un gestionnaire de secrets plutôt que dans des fichiers. Un
enregistrement compare la révision à laquelle l'anneau a été lu à celle du magasin et lève `StaleKeyRing` quand un
autre processus l'a dépassée : voir la documentation de la bibliothèque.

## Testeurs et rechiffrement

`testers` nomme des services `KeyTesterInterface`, interrogés avant qu'une clé préparée ne signe : un fournisseur qui
doit l'accepter, une signature vérifiée par un pair. `rewrap` nomme le service `RewrapProgressInterface` qui dit ce qui
reste chiffré sous une clé précédente, pour `retirement: after_rewrap`. Un testeur qui lève une exception n'arrête que
son propre secret : la promotion attend l'avance suivante, et l'exception est journalisée par sa classe et son endroit,
sans son message, où le client d'un fournisseur a pu écrire une clé. Pour lire une raison dans le journal, rendez
`TestResult::failed()` avec une raison à vous. Les deux sont des services de l'application, trouvés dans un localisateur
des identifiants que la configuration nomme ; un service d'un autre type est refusé à la construction de l'inventaire.
