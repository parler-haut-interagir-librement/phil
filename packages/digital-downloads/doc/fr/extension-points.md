<!-- phil-dev source-sha256=934fadab8c09ae5f2bda43f567ef07ccdbc2b1cbdc338218c04c0dfeb41dfd4a -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Décrire les produits depuis la base de données de l'application | Implémenter `Contract\Catalog` |
| Garder les droits et les pages ailleurs | Implémenter `Contract\EntitlementStore` ; le test abstrait `EntitlementStoreContract` le vérifie |
| Lire les octets stockés, depuis un disque, une bibliothèque de fichiers ou un stockage objet | Implémenter `Contract\FileReader` |
| Changer la ligne apposée sur les PDF | Donner à `FileContents` un `Watermarker` d'une autre taille, marge ou gris |
| Changer combien de temps un lien fonctionne | Passer `lifetime` à `Downloads`, de 60 à 86 400 secondes |

Les valeurs et les services sont finaux. Chaque exception implémente `Exception\DownloadsException` : `InvalidDownload`
pour une valeur qui enfreint les règles du paquet, `DownloadRefused` pour un lien ou un téléchargement refusé.

## Ce qu'il ne fait pas

- Il n'envoie pas les courriels et n'en choisit pas les mots : l'application envoie l'adresse de la page.
- Il n'écoute aucun système de commandes : l'application appelle `grant()` et `revokeOrder()`.
- Il ne compte pas les téléchargements, ne les limite pas et ne les lie pas à un appareil.
- Il ne marque pas d'autre format que le PDF.
