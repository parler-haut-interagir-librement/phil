<!-- phil-dev source-sha256=fe29351ab8a8891c64e2781b136666ee4341c0686f8731a1defff91369f80931 -->
# Livraison

## Le catalogue

Un `Product` vend un ou plusieurs `File`, chacun en un ou plusieurs `Format` : un livre en PDF et en EPUB, un album en
ZIP. Un format nomme la clé de stockage de ses octets, son type de média, le nom de fichier que reçoit l'acheteur et sa
taille. Un fichier a une version, que l'application monte quand elle remplace les octets : `File::revised()` donne la
nouvelle version avec ses nouveaux formats, `File::withdraw()` cesse de vendre un fichier.

```php
use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Product;

new Product('field-guide', [
    new File('book', 'The field guide', '1.0', [
        new Format('pdf', 'books/field-guide-1.0.pdf', Format::PDF, 'field-guide.pdf', 4_200_000),
        new Format('epub', 'books/field-guide-1.0.epub', 'application/epub+zip', 'field-guide.epub', 2_900_000),
    ]),
    new File('maps', 'The maps', '1', [new Format('zip', 'books/maps.zip', 'application/zip', 'maps.zip', 9_000_000)]),
]);
```

Un produit remis gratuitement le dit par `free: true` : `Giveaways` ne donne que ceux-là (voir plus bas).

## L'octroi et le remboursement

Appelez `grant()` une fois la commande payée, pour chaque produit numérique qu'elle contient, et `revokeOrder()` une
fois qu'elle est remboursée ou annulée après paiement. Les deux se rappellent sans risque : la même commande et le même
produit n'accordent qu'une fois, et un droit n'est révoqué qu'une fois. Le paquet n'écoute aucun système de commandes :
l'application les appelle depuis ses propres événements.

```php
$downloads->grant($order->number, $order->email, 'field-guide', $order->buyerName);
$downloads->revokeOrder($order->number);
```

`grant()` refuse un nom qui ne peut pas être imprimé à côté de la commande : vide, plus long que les 200 caractères de
la ligne une fois la commande dessus, ou avec un caractère de contrôle ou invisible. `Downloads::stampedName()` en
vérifie un avant : accordez sans nom quand elle lève, pour qu'un paiement ne s'arrête jamais sur un nom.

`revokeOrder()` agit sur-le-champ. Une application qui l'appelle à la demande du remboursement, avant que le processeur
le confirme, reprend les fichiers avant que l'argent soit parti; si le remboursement échoue ensuite, `restoreOrder()`
redonne les droits. Elle sert aussi à une commande remboursée, puis payée de nouveau : `grant()` de la même commande et
du même produit rend le droit déjà gardé, révoqué ou non.

Le droit garde les fichiers que le produit vend à ce moment. Plus tard :

| Le catalogue | Les acheteurs qui ont déjà le produit |
|---|---|
| Révise un fichier | Téléchargent la nouvelle version |
| Retire un fichier | Le gardent |
| Ajoute un fichier | L'obtiennent aussi |
| Ajoute un fichier avec `forEarlierBuyers: false` | Ne l'obtiennent pas : il est pour les acheteurs suivants |

`owners()` donne les adresses qui ont un produit, pour leur annoncer une nouvelle version.

## Les fichiers gratuits contre une adresse

`Giveaways` donne un produit marqué `free` à une adresse par double inscription : l'adresse le demande, reçoit un lien,
et seule l'ouverture du lien accorde le produit. Personne ne reçoit de fichiers, ni les courriels qui suivent, pour une
adresse qu'il ne lit pas.

```php
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Giveaways;

$giveaways = new Giveaways($downloads, $catalog, new DbalClaimStore($connection), $clock);

// The form: send the link only when there is a secret, and say the same thing either way.
$secret = $giveaways->request($email, 'sample-chapter');

// The page of the link shows what it gives, and a button: a GET changes nothing, since mail scanners open links.
$claim = $giveaways->claim($secret);

// The button.
$right = $giveaways->confirm($secret, $name);
```

- `request()` garde le SHA-256 d'un secret de 256 bits, et rend le secret pour le lien ; elle rend `null` quand la
  même adresse a demandé le même produit il y a moins d'une minute (`RESEND_AFTER`), pour qu'un formulaire renvoyé
  n'inonde pas une boîte de courriel. Une nouvelle demande met fin au lien de la précédente.
- `withdraw()` oublie une demande dont le lien n'a pas pu être envoyé : l'adresse redemande sans attendre une minute.
- `confirm()` fonctionne une fois, tant que le lien fonctionne : un jour par défaut, de 10 minutes à 7 jours. Elle
  accorde le produit sous la commande `orderOf($email)` — `free:` et 32 caractères hexadécimaux du SHA-256 de
  l'adresse —, pour qu'une nouvelle demande n'accorde qu'une fois, et que `revokeOrder(Giveaways::orderOf($email))`
  reprenne tous les produits gratuits de l'adresse.
- `purge()` retire les demandes jamais confirmées dont le lien a expiré : lancez-la chaque jour.

Le droit est un `Entitlement` comme celui d'une vente : il paraît sur la page de téléchargement de l'adresse, et ses
liens fonctionnent de même. Inscrire l'adresse à une infolettre est un consentement à part, que l'application demande
dans le formulaire, case non cochée.

## La page de téléchargement

`issuePage()` donne à l'adresse une nouvelle page et rend son secret, 256 bits en base64url. L'application le met dans
l'adresse de la page qu'elle envoie par courriel — `/downloads/{secret}` — et ne le stocke jamais : le paquet ne garde
que son SHA-256. Une nouvelle page met fin à la précédente : un acheteur qui a perdu le courriel en demande un nouveau
par son adresse, et l'application l'envoie à cette adresse seulement.

Une application qui envoie l'adresse par courriel tire le secret avec `Downloads::drawSecret()`, l'envoie, et seulement
ensuite ouvre la page avec `openPage()` : si le serveur de courriel refuse le message, l'adresse que l'acheteur a déjà
fonctionne encore.

Une adresse est la même quelle que soit la casse de son domaine, mais sa partie locale est gardée telle que la boutique
l'a reçue : `Zoe@example.org` et `zoe@example.org` peuvent être deux boîtes, et chacune a sa page.

`shelf()` donne ce que la page montre : chaque achat de l'adresse qui n'est pas révoqué et dont le produit est encore au
catalogue, du plus récent au plus ancien, chacun avec les fichiers que l'acheteur peut télécharger. Elle rend `null`
pour un secret qu'aucune page n'a : l'application répond 404, et propose d'envoyer une nouvelle page.

## Les liens

Sur la page, chaque format de chaque fichier est un lien vers la route de téléchargement de l'application. `link()`
vérifie que l'achat est sur la page et qu'il couvre le fichier dans ce format, puis signe l'adresse de la route avec
l'achat, le fichier et le format ajoutés à sa requête, valide pour la durée donnée à `Downloads`. Signez les liens
quand la page s'affiche, ou quand l'acheteur clique, par une petite route qui redirige.

`deliver()` vérifie la requête : sa signature, son échéance, et l'achat de nouveau, de sorte qu'un remboursement depuis
la signature du lien l'arrête. Elle donne une `Delivery`, ou lève `DownloadRefused`, dont le message est pour les
journaux : dites seulement à l'acheteur que le lien ne fonctionne plus, et renvoyez-le à sa page.

## Servir les fichiers

Une `Delivery` nomme le format à servir, et la marque à apposer quand le produit est marqué et que le format est un PDF.

Qu'un produit soit marqué dépend de la façon dont il est remis : un produit gratuit est marqué par défaut, pour qu'une
copie partagée plus loin nomme encore qui l'a demandée ; un produit vendu ne l'est pas, pour que l'acheteur reçoive le
fichier propre qu'il a payé. `watermark: true` ou `false` sur le produit remplace le défaut. La marque est le nom du
détenteur, ou son adresse, et la commande : `Zoé Côté · A-1042` pour une vente, `zoe@example.org · free:…` pour un don.
Quand cette ligne ne les contient pas, comme avec une très longue adresse, la commande est imprimée seule et le fichier
est livré.

Sans marque, servez le fichier stocké sans le lire en PHP. Avec FrankenPHP, ou tout serveur qui honore `X-Sendfile`, une
`BinaryFileResponse` confie le fichier au serveur une fois que l'application fait confiance à l'en-tête :

```php
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

BinaryFileResponse::trustXSendfileTypeHeader();

$response = new BinaryFileResponse($storageRoot.'/'.$delivery->format->key);
$response->headers->set('Content-Type', $delivery->format->mediaType);
$response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $delivery->format->filename);
```

Avec une marque, `FileContents::of()` lit les octets et les marque. L'apposition lit tout le PDF en mémoire, et donne
les mêmes octets pour le même fichier et le même acheteur : mettez-les en cache sous `Delivery::cacheKey()`, qui change
avec la version du fichier et la marque, et servez le fichier en cache comme ci-dessus.

Un PDF illisible ou chiffré lève `UnreadablePdf` plutôt que d'être livré sans marque : vérifiez chaque PDF d'un produit
marqué avec `Watermarker::check()` au téléversement, et refusez le fichier quand elle lève. Un format est un PDF par son
type de média, `application/pdf` ou `application/x-pdf`, ou par l'extension `.pdf` de son nom de fichier : un PDF servi
sous un autre type est marqué quand même.

```php
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Watermarker;

try {
    new Watermarker()->check($uploadedBytes);
} catch (UnreadablePdf $unreadable) {
    // Refuse the upload, with $unreadable->getMessage().
}
```
