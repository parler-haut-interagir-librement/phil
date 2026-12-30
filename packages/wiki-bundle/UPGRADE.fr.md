<!-- phil-dev source-sha256=e8c8732843f653bab842a2c0a0f331c66ff057127a7e10a18f961b8bbe39501b -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/wiki-bundle` à la suivante, et ce qu'une application doit faire. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement. Pour la 0.5, voir [Mise à niveau depuis
0.4](doc/fr/installation.md#mise-à-niveau-depuis-04).

## De 0.5 à 0.6

### Une modification nomme le contenu sur lequel elle a été faite

`Pages::edit()` exige `baseFingerprint`, qui était facultative et venait en dernier. Elle suit maintenant
`baseRevision`, avant `summary` :

```php
// 0.5
$pages->edit($id, $memberId, $document, $baseRevision, 'Added an example');

// 0.6
$pages->edit($id, $memberId, $document, $baseRevision, $baseFingerprint, 'Added an example');
```

1. À l'ouverture de l'éditeur, mettez `Revision::fingerprint()` dans un champ caché, à côté de `Revision::number()`.
2. À l'envoi du formulaire, passez les deux valeurs telles qu'elles reviennent. Ne relisez pas l'empreinte à ce
   moment : ce serait celle d'un texte plus récent, et la modification s'enregistrerait par-dessus.
3. Attrapez `PageConflict`, comme pour une révision plus récente : montrez le texte plus récent et laissez le membre
   modifier de nouveau.

Un appel qui passe encore le résumé en cinquième place lève `PageConflict` dès que le contenu change : rien n'est
écrasé. Il n'y a aucune migration à exécuter.
