<!-- phil-dev source-sha256=500cc24b6dd5f7d19a5c6f418cc0ffae22c51ed77a89b67f75efeac946c5b92a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Downloads` | Accorde les fichiers d'un produit, révoque les droits d'une commande ou les redonne, émet les pages de téléchargement, signe les liens et vérifie les téléchargements. |
| `Giveaways` | Donne les produits gratuits contre une adresse confirmée : `request()`, `claim()`, `withdraw()`, `confirm()`, `purge()` et `orderOf()`. |
| `FileContents` | Les octets que sert une livraison : tels que stockés, ou marqués de sa marque. |
| `Product` | Ce qu'une vente ou un don accorde : ses fichiers, s'il est gratuit, et si ses PDF sont marqués, par défaut seulement s'il est gratuit ; `file()` et `onSale()`. |
| `Claim` | Une demande de produit gratuit, en attente de sa confirmation : l'adresse, le produit, le hachage de son secret et sa date. |
| `File` | Un fichier d'un produit, à sa version courante, en un ou plusieurs formats ; `format()`, `revised()` et `withdraw()`. |
| `Format` | Un format d'un fichier : son nom, sa clé de stockage, son type de média, son nom de fichier et sa taille ; `isPdf()`, par le type de média ou l'extension `.pdf`. |
| `Entitlement` | Le droit qu'une vente a donné, ses fichiers fixés à l'achat ; `isRevoked()`, `covers()` et `filesOf()`. |
| `Shelf` | Ce qu'une page de téléchargement montre : l'adresse et ses achats. |
| `Holding` | Un achat sur une page : le droit, son produit et les fichiers que l'acheteur peut télécharger. |
| `Delivery` | Ce qu'un lien valide livre : le droit, le fichier, le format et la marque ; `cacheKey()`. |
| `Email` | Normalise une adresse : rognée, son domaine en minuscules et sa partie locale telle que reçue, de la forme nom@domaine, de 254 octets au plus. |
| `Identifier` | Vérifie un identifiant de commande, de produit ou de fichier : jusqu'à 128 lettres, chiffres, `_`, `.`, `:` ou `-`. |
| `Contract\Catalog` | Les produits de l'application, par identifiant. |
| `Contract\EntitlementStore` | Là où les droits et les pages de téléchargement sont gardés. |
| `Contract\ClaimStore` | Là où les demandes de produits gratuits attendent leur confirmation. |
| `Contract\FileReader` | Lit les octets d'une clé de stockage, pour ceux qui sont marqués. |
| `Memory\InMemoryCatalog` | Un catalogue en mémoire, pour les tests et pour quelques produits dans le code. |
| `Memory\InMemoryEntitlementStore` | Les droits et les pages en mémoire, pour les tests ; remis à zéro par `reset()`. |
| `Memory\InMemoryClaimStore` | Les demandes de produits gratuits en mémoire, pour les tests ; remis à zéro par `reset()`. |
| `Doctrine\DbalEntitlementStore` | Les droits et les pages dans deux tables, par Doctrine DBAL. |
| `Doctrine\DbalClaimStore` | Les demandes de produits gratuits dans leur table, par Doctrine DBAL. |
| `Doctrine\DownloadTables` | Ajoute les trois tables à un schéma, pour les migrations de l'application. |
| `Doctrine\KeyMigration` | Déplace les droits que la 0.1 gardait sous l'adresse en minuscules vers l'adresse de leur commande ; `plan()` et `apply()`. |
| `Doctrine\KeyPlan` | Ce qu'une migration des clés déplace, les clés que deux boîtes partagent et les commandes sans adresse de leur clé. |
| `Exception\DownloadsException` | Toutes les exceptions du paquet. |
| `Exception\InvalidDownload` | Une valeur qui enfreint les règles du paquet : un identifiant, une adresse, un fichier, un produit, une durée. |
| `Exception\DownloadRefused` | Un lien ou un téléchargement refusé : expiré, altéré, révoqué, ou nommant ce qui n'est plus là. |
