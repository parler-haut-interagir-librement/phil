<!-- phil-dev source-sha256=d280806b2614bbb56868535e3e07d31776201978db6617737b3aebc4058f0cfc -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle` | Le bundle : sa configuration `phil_digital_downloads` et ses services. |
| `Infrastructure\Commerce\CommercePurchases` | Le pont avec `phil/commerce-bundle` : accorde les téléchargements d'une commande payée, les révoque sur un remboursement entier ou une annulation. |
| `Application\Recipient` | Qui reçoit les fichiers d'une commande : l'adresse de la page de téléchargement et le nom marqué sur le PDF. |
| `Application\Port\Recipients` | L'adresse de l'acheteur d'une commande, que donne l'application. |
| `Infrastructure\Doctrine\DownloadsSchemaListener` | Ajoute les trois tables de `phil/digital-downloads` au schéma que l'ORM génère pour leur connexion. |
| `Infrastructure\Http\PageController` | La page de téléchargement à son adresse secrète, et le formulaire qui renvoie la page. |
| `Infrastructure\Http\FileController` | Le téléchargement derrière un lien signé : le fichier du répertoire, lu, ou marqué. |
| `Infrastructure\Http\GiveawayController` | Le formulaire d'un produit gratuit et la page de son lien de confirmation. |
| `Infrastructure\Http\Pages` | Rend les gabarits, privés et jamais mis en cache, avec le jeton CSRF et la mise en page. |
| `Infrastructure\Http\DownloadsGuard` | La vérification CSRF sans état des formulaires, jeton `phil_digital_downloads`. |
| `Infrastructure\Http\AfterResponse` | Le travail des formulaires gardé jusqu'à l'envoi de la réponse : `defer()`, exécuté à `kernel.terminate`. |
| `Infrastructure\Mailer\DownloadMail` | Les courriels de confirmation et de la page, en texte brut, par les transports de Mailer. |
| `Infrastructure\Mailer\DownloadPages` | Envoie à une adresse sa nouvelle page de téléchargement, puis l'ouvre. |
| `Infrastructure\Mailer\MailAttempt` | Envoie un courriel dont le refus est journalisé, sans aucune adresse, plutôt que lancé. |
| `Infrastructure\Routing\PublicOrigin` | Les liens des courriels sur `pages.public_origin`, et le refus de démarrer en `prod` quand rien ne borne leur hôte. |
| `Infrastructure\Storage\DirectoryFiles` | Les fichiers d'un répertoire, par clé de stockage ; une clé qui sort du répertoire ne nomme rien. |
| `Infrastructure\Console\PurgeCommand` | `phil:digital-downloads:purge` : retire les demandes de produits gratuits jamais confirmées. |
| `Infrastructure\Console\MigrateKeysCommand` | `phil:digital-downloads:migrate-keys` : déplace les droits de `phil/digital-downloads` 0.1 vers l'adresse de leur commande, avec `commerce` et le magasin `doctrine`. |

## Services

| Service | Ce que c'est |
|---|---|
| `Phil\DigitalDownloads\Downloads` | Public : accorde, révoque, émet les pages, signe les liens et livre. |
| `Phil\DigitalDownloads\Contract\EntitlementStore` | Alias public du magasin : `DbalEntitlementStore`, ou `InMemoryEntitlementStore`, remis à zéro entre les requêtes. |
| `Phil\DigitalDownloads\Giveaways` | Public : donne les produits gratuits contre une adresse confirmée. |
| `Phil\DigitalDownloads\Contract\ClaimStore` | Alias public du magasin des demandes : `DbalClaimStore`, ou `InMemoryClaimStore`, remis à zéro entre les requêtes. |
| `Phil\DigitalDownloads\Contract\FileReader` | Avec `pages` : alias de `DirectoryFiles`, ou du service nommé dans `pages.reader`. |
| Les trois contrôleurs | Publics, avec `pages` seulement, étiquetés `controller.service_arguments`. |
| `Phil\DigitalDownloads\Contract\Catalog` | Alias du service nommé dans `catalog`. |
| `Phil\DigitalDownloadsBundle\Infrastructure\Commerce\CommercePurchases` | Public, avec `commerce` seulement : l'écouteur de `OrderPurchased`, `OrderRefunded` et `OrderCancelled`. |
