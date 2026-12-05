<!-- phil-dev source-sha256=8db2423681274fde6a6b5fbb9a5a24372a41e3fa2e96c7b4a62d51752b5cfae6 -->
# Signer et garder

## KeyRingHmac

`KeyRingHmac` signe et vérifie sur un anneau :

```php
use Phil\SecretsRotation\KeyRingHmac;

$hmac = new KeyRingHmac($ring, 'sha256', $observer);

$signature = $hmac->sign($message);       // under the current key, in hexadecimal
$hmac->verify($message, $signature);      // under the current, staged or previous keys
$hmac->lookupHashes($pseudonym);          // one hash per key, the current first
```

`verify()` calcule et compare la signature sous chaque clé qui vérifie, sans s'arrêter à la première qui concorde, pour
que son temps ne dise pas quelle clé a signé. Une clé compromise ne vérifie jamais. Quand la clé qui concorde est une
précédente, le `VerificationObserverInterface` est prévenu : ce qui arrive encore sous une vieille clé pendant une
rotation, avant son retrait.

`lookupHashes()` donne les hachages d'une valeur sous chaque clé sauf celle en attente, clés compromises comprises, pour
`WHERE hash IN (…)` ; enregistrez une nouvelle valeur sous `sign()`. Les algorithmes sont `sha256`, `sha384`, `sha512`,
`sha512/256`, `sha3-256`, `sha3-384` et `sha3-512` ; MD5 et SHA-1 sont refusés.

## Donner les matériaux à un cadriciel

`KeyRing::materials()` est la liste que lisent le secret d'un cadriciel et ses replis, la première signant : le secret
d'un signataire d'URI, des témoins « se souvenir de moi », le secret de signature d'un bus de messages. Lisez l'anneau au
démarrage de l'application, et reconstruisez les services qui gardent un secret après chaque promotion, ou laissez les
workers s'arrêter et repartir : une clé en scène vérifie avant de signer, pour qu'une instance encore sur l'ancienne liste
accepte ce qu'une nouvelle signe.

## Les magasins

| Magasin | Où sont les anneaux |
|---|---|
| `Store\InMemoryKeyRingStore` | En mémoire, pour les tests et pour un processus qui les reconstruit lui-même. |
| `Store\FileKeyRingStore` | Un fichier par secret, `<secret>.json`, mode 0600, dans un répertoire. |

`FileKeyRingStore` prend un verrou exclusif sur `<secret>.lock` pour enregistrer, compare la révision gardée avec celle
où l'anneau a été lu, écrit un fichier temporaire à côté de l'anneau et le renomme par-dessus : un lecteur voit l'ancien
anneau ou le nouveau, jamais une moitié.

## Le document

`KeyRingDocument` écrit un anneau en JSON — son format, son secret, sa révision, sa prochaine version et ses clés, chaque
matériau en base64 et chaque moment à la microseconde — et le relit strictement : 256 Kio au plus, quatre niveaux de
profondeur, aucun champ inconnu, aucun mauvais type, chaque règle d'un anneau vérifiée. Un document qui ne se lit pas est
refusé par `InvalidKeyRing`.

## Sûr par défaut

- Le matériau d'une clé est caché de `var_dump()` et de `print_r()`, et une clé ou un anneau refuse la sérialisation
  de PHP.
- Les événements et les exceptions nomment le secret et les versions, jamais un matériau.
- Un matériau compte 16 à 1 024 octets tirés d'une source cryptographiquement sûre.
