<!-- phil-dev source-sha256=44ab003568b40bdedcd91703f03c56dc68f75df25f8b44de2dc1e4ff222937ea -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Décrire les produits depuis la base de données de l'application | Implémenter `Contract\Catalog` |
| Garder les droits et les pages ailleurs | Implémenter `Contract\EntitlementStore` ; le test abstrait `EntitlementStoreContract` le vérifie |
| Garder les demandes de produits gratuits ailleurs | Implémenter `Contract\ClaimStore` ; le test abstrait `ClaimStoreContract` le vérifie |
| Marquer les PDF d'un produit, ou non, contre le défaut | Donner au produit `watermark: true` ou `false` ; `null` marque les produits gratuits seulement |
| Lire les octets stockés, depuis un disque, une bibliothèque de fichiers ou un stockage objet | Implémenter `Contract\FileReader` |
| Changer la ligne apposée sur les PDF | Donner à `FileContents` un `Watermarker` d'une autre taille, marge ou gris |
| Changer combien de temps un lien fonctionne | Passer `lifetime` à `Downloads`, de 60 à 86 400 secondes |
| Changer combien de temps un lien de confirmation fonctionne | Passer `lifetime` à `Giveaways`, de 600 à 604 800 secondes |

Les valeurs et les services sont finaux. Chaque exception implémente `Exception\DownloadsException` : `InvalidDownload`
pour une valeur qui enfreint les règles du paquet, `DownloadRefused` pour un lien ou un téléchargement refusé.

## Ce qu'il ne fait pas

- Il n'envoie pas les courriels et n'en choisit pas les mots : l'application envoie l'adresse de la page et du lien
  de confirmation.
- Il n'inscrit pas une adresse à une infolettre : ce consentement est celui de l'application, demandé à part.
- Il n'écoute aucun système de commandes : l'application appelle `grant()`, `revokeOrder()` et
  `restoreOrder()`.
- Il ne compte pas les téléchargements, ne les limite pas et ne les lie pas à un appareil.
- Il ne marque pas d'autre format que le PDF.
