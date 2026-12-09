<!-- phil-dev source-sha256=2ae65d5a19f81bbc3960c2ea6169cefa7f2b92427d5e5d8ce5578ec0cff25e80 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Downloads` | Accorde les fichiers d'un produit, révoque les droits d'une commande, émet les pages de téléchargement, signe les liens et vérifie les téléchargements. |
| `FileContents` | Les octets que sert une livraison : tels que stockés, ou marqués de sa marque. |
| `Product` | Ce qu'une vente accorde : ses fichiers, et si ses PDF sont marqués ; `file()` et `onSale()`. |
| `File` | Un fichier d'un produit, à sa version courante, en un ou plusieurs formats ; `format()`, `revised()` et `withdraw()`. |
| `Format` | Un format d'un fichier : son nom, sa clé de stockage, son type de média, son nom de fichier et sa taille ; `isPdf()`, par le type de média ou l'extension `.pdf`. |
| `Entitlement` | Le droit qu'une vente a donné, ses fichiers fixés à l'achat ; `isRevoked()`, `covers()` et `filesOf()`. |
| `Shelf` | Ce qu'une page de téléchargement montre : l'adresse et ses achats. |
| `Holding` | Un achat sur une page : le droit, son produit et les fichiers que l'acheteur peut télécharger. |
| `Delivery` | Ce qu'un lien valide livre : le droit, le fichier, le format et la marque ; `cacheKey()`. |
| `Email` | Normalise une adresse : rognée, en minuscules, de la forme nom@domaine, de 254 octets au plus. |
| `Identifier` | Vérifie un identifiant de commande, de produit ou de fichier : jusqu'à 128 lettres, chiffres, `_`, `.`, `:` ou `-`. |
| `Contract\Catalog` | Les produits de l'application, par identifiant. |
| `Contract\EntitlementStore` | Là où les droits et les pages de téléchargement sont gardés. |
| `Contract\FileReader` | Lit les octets d'une clé de stockage, pour ceux qui sont marqués. |
| `Memory\InMemoryCatalog` | Un catalogue en mémoire, pour les tests et pour quelques produits dans le code. |
| `Memory\InMemoryEntitlementStore` | Les droits et les pages en mémoire, pour les tests ; remis à zéro par `reset()`. |
| `Doctrine\DbalEntitlementStore` | Les droits et les pages dans deux tables, par Doctrine DBAL. |
| `Doctrine\DownloadTables` | Ajoute les deux tables à un schéma, pour les migrations de l'application. |
| `Exception\DownloadsException` | Toutes les exceptions du paquet. |
| `Exception\InvalidDownload` | Une valeur qui enfreint les règles du paquet : un identifiant, une adresse, un fichier, un produit, une durée. |
| `Exception\DownloadRefused` | Un lien ou un téléchargement refusé : expiré, altéré, révoqué, ou nommant ce qui n'est plus là. |
