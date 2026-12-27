<!-- phil-dev source-sha256=0bf0eec433f3c9da7c8afc0efba1a3c1b934f11175565f7612c19e23aaf16fdc -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

## De la 0.3 à la 0.4

`StoredCredential` prend ses cinq arguments, dans le même ordre : l'identifiant, la clé publique, le compteur de
signatures, l'identifiant d'utilisateur et la possibilité d'être sauvegardée. PHP lève une `ArgumentCountError` là où il
en manque un.

```php
new StoredCredential(
    $passkey->credentialId,
    PublicKey::fromCose($passkey->publicKey),
    $passkey->signCount,         // 0 when the application keeps none
    $passkey->userHandle,        // null when unknown
    $passkey->backupEligible,    // null when unknown
);
```

Ajoutez une colonne nullable pour la possibilité d'être sauvegardée, et remplissez-la à chaque inscription avec
l'indicateur BE : le bit `0x08` de l'octet à la position 32 des données d'authentificateur.

### Une clé d'accès inscrite sans elle

- **L'application a gardé l'objet d'attestation, ou ses données d'authentificateur** : lisez-y l'indicateur BE et
  remplissez la colonne.
- **Elle n'a gardé ni l'un ni l'autre** : laissez la colonne à null et donnez null. La clé d'accès confirme encore des
  actions, mais un changement de cette possibilité n'est pas remarqué. Ne devinez jamais : `false` donné pour une clé
  synchronisée, ou `true` pour une clé liée à son appareil, la fait refuser chaque fois.
- **Pour avoir la vérification sur cette clé aussi** : demandez à la personne de l'inscrire de nouveau, puis supprimez
  l'ancienne.
