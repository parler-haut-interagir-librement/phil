<!-- phil-dev source-sha256=e44a2ac7aed4e99d9a2b77db95b2902edc67567f05ef962458b836d0e909c4e8 -->
# Valeur stockée

Deux instruments gardent une valeur dans une devise : une **carte-cadeau**, connue par son code, au bénéfice de qui la
détient, et le **crédit en magasin** d'un client, connu par ce client. Leurs soldes ne bougent que par des mouvements,
et ne descendent jamais sous zéro.

## Cartes-cadeaux

### En vendre une

Une carte-cadeau est un vendable du noyau, de type `gift_card`, dont l'identifiant est sa valeur :

```php
$orderModifier->add($order, GiftCardSellables::reference(Money::of(5_000, Currency::of('CAD'))), 1);
```

La ligne se lit `Gift card CAD 50.00`, coûte sa valeur et prend la catégorie de taxe configurée. Une valeur au-dessus
de `max_value` n'est pas vendue. Une fois l'argent de la commande passée encaissé, l'application émet ses cartes :

```php
$giftCardCodes->send($giftCards->issueFor($order, $clock->now()), GiftCardRecipient::buyer($email, $name), 'fr_CA');
```

Une carte par unité, à la valeur nominale de la ligne, quelle que soit la promotion qui a baissé son prix. **Seul
l'argent encaissé compte** : `issueFor()` lève `StoredValueRefused`, avec le montant qui manque, tant que les paiements
terminés, moins ce qui a été remboursé, ne couvrent pas la commande. Un paiement commencé, seulement autorisé, déclaré
hors ligne et non reçu, ou contesté n'émet aucune carte ; un paiement différé ou porté au compte compte une fois
terminé. Appelez `issueFor()` une fois la notification du processeur appliquée, jamais depuis la page où l'acheteur
revient. Une contestation ouverte après l'émission fait lever l'appel aussi, et les cartes restent actives :
`voidFor()` les annule. **Émettre deux fois ne change rien**, même depuis deux serveurs au même moment — voir
[Valeur créée une seule fois](#valeur-créée-une-seule-fois). Le code n'est connu qu'à ce moment ; ensuite, le module
garde son empreinte et ses quatre derniers caractères : le code s'envoie donc à ce moment — voir
[Envoyer le code par courriel](#envoyer-le-code-par-courriel).

`issueFor()` retourne une `GiftCardIssuance` : la parcourir revient à parcourir les cartes émises par cet appel, chacune
avec son code ; sa propriété `issued` les liste, et sa propriété `cards` liste chaque carte de la commande, émise
maintenant ou avant.

### Annuler une commande qui a vendu des cartes

```php
$order->cancel($clock->now());
$giftCards->voidFor($order->number, $clock->now(), 'Order cancelled');   // before refunding its payments
```

`voidFor()` annule les cartes encore actives de la commande et les retourne ; chacune perd ce qu'elle contenait, dans un
mouvement `Voided`. Ce qu'une carte a déjà dépensé est parti : ses mouvements disent combien, et l'application le
déduit de ce qu'elle rembourse de la commande.

**Une recharge part avec la carte** : la valeur ajoutée depuis, payée à part, est perdue aussi, et rembourser la
commande ne la rend pas. Avant d'annuler, lisez les mouvements `Loaded` de chaque carte avec
`InstrumentRepository::movementsOf()`, et remboursez ce qu'il en reste.

### En donner une, en recharger une, en annuler une

```php
$sold = $giftCards->issue(Money::of(2_500, Currency::of('CAD')), $clock->now());                  // paid at the counter
$given = $giftCards->give(Money::of(1_000, Currency::of('CAD')), $clock->now(), $clock->now()->modify('+90 days'));
$giftCards->load('7KQ2-M9XA-3TFD-W8HC', Money::of(1_000, Currency::of('CAD')), $clock->now(), 'Top-up');
$giftCards->void('7KQ2-M9XA-3TFD-W8HC', $clock->now(), 'Reported stolen');
```

Une carte annulée perd ce qu'elle contenait et ne sert plus.

### Lots

`GiftCardBatches` émet jusqu'à 1 000 cartes de même valeur d'un coup, sous une étiquette — les cartes d'une promotion
distribuées à un salon, celles qu'une entreprise achète pour son personnel —, et les retrouve par elle, pour les lister
ou annuler d'un coup celles encore actives :

```php
$issued = $batches->issue('Fair 2026', 200, Money::of(1_000, Currency::of('CAD')), $clock->now(), $clock->now()->modify('+90 days'), GiftCardOrigin::Given);

foreach ($issued as $card) {
    $pdfs[] = $printer->render($card);                                   // each code, known only now
}

$batches->batch('Fair 2026');                                            // GiftCardBatch: label, issuedAt, cardCount
$batches->cards('Fair 2026');                                            // whatever their state, oldest first
$batches->void('Fair 2026', $clock->now(), 'Promotion over');            // the cards voided now
```

Un lot est payé sauf s'il est dit donné, et ses cartes suivent les règles de [Donnée ou payée](#donnée-ou-payée). Une
étiquette compte de 1 à 64 caractères, sans espace autour, et **nomme un seul lot** : le stockage la garde unique, dans
la table des lots, à côté du moment du lot et de son nombre de cartes. Un second lot sous une étiquette déjà prise est
refusé avec `StoredValueRefused`, et n'émet rien, qu'il vienne de la même unité de travail ou d'une autre requête au
même moment. MySQL et MariaDB comparent les étiquettes selon la collation de la table : avec leurs valeurs par défaut,
des étiquettes qui ne diffèrent que par la casse ou les accents sont la même étiquette.

`issue()` stocke le lot et ses cartes d'un coup, tout ou rien, comme `issueFor()` stocke celles d'une commande : dans
une transaction à lui, ou imbriquée dans celle de l'appelant, qu'un refus laisse utilisable. Les codes peuvent être
imprimés ou envoyés dès son retour. `void()` refuse une étiquette qu'aucun lot ne porte, et laisse telles quelles les
cartes déjà annulées ; l'application vide son unité de travail pour en stocker les mouvements.

### Donnée ou payée

Chaque carte sait d'où vient sa valeur, dans `Instrument::$origin` :

| Origine | Comment elle est émise | Expiration |
|---|---|---|
| `GiftCardOrigin::Given` | `give()`, ou `issue(..., origin: GiftCardOrigin::Given)` : une promotion, un geste, un prix | Permise |
| `GiftCardOrigin::Paid` | `issue()`, et `issueFor()` pour les cartes qu'une commande a vendues | **Refusée**, à moins que la carte soit marquée pour un service précis |

Une carte payée pour un service précis — un repas, un spectacle, un soin — est émise avec `specificService: true`, et
peut alors porter une date d'expiration :

```php
$giftCards->issue(Money::of(9_000, Currency::of('CAD')), $clock->now(), $clock->now()->modify('+1 year'), specificService: true);
```

Une carte payée à qui l'on donne une expiration sans qu'elle soit pour un service précis est refusée par
`InvalidValue`. Un crédit en magasin n'a pas d'origine.

**Ces règles sont le défaut sûr du bundle, pas un avis juridique : chaque boutique vérifie la loi applicable là où elle
vend** avant de donner une expiration à une carte — les lois de protection du consommateur diffèrent selon le pays, la
province et l'État, et certaines refusent une expiration même sur une carte donnée gratuitement ou pour un service
précis. Le bundle ne fixe jamais d'expiration de lui-même.

### En imprimer une

`GiftCardPdf` imprime une carte tout juste émise sur une page de la taille d'une carte de paiement (ID-1, 85,6 sur
53,98 mm), avec le rédacteur PDF natif de `phil/paged-media` : le nom de la boutique, la valeur et sa devise, le code,
et en dessous que la carte est pour un service précis et quand elle expire, si elle expire. Le code n'est connu que
pendant que la carte est tout juste émise : la carte s'imprime alors.

```php
use Phil\CommerceStoredValueBundle\Infrastructure\Pdf\GiftCardPdf;

$printer = new GiftCardPdf('The Shop');
$pdf = $printer->render($giftCards->issue(Money::of(5_000, Currency::of('CAD')), $clock->now()));
```

Les étiquettes sont en anglais par défaut — `gift_card`, `valid_until` (avec `%s` pour la date) et
`specific_service` — ; une application qui imprime dans une autre langue passe les siennes. Helvetica imprime les
langues occidentales ; une boutique dont le nom demande une autre écriture passe une police TrueType et son gras. Un nom
de boutique trop long pour la carte est coupé au dernier mot qui tient.

### Envoyer le code par courriel

`GiftCardCodes::send()` envoie le code de chaque carte émise à l'instant, un courriel par carte, à l'acheteur, qui le
transmet, ou à la personne à qui la carte est destinée, à qui l'on dit qui l'envoie et ce qu'il a écrit :

```php
use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;

$issuance = $giftCards->issueFor($order, $clock->now());

$giftCardCodes->send($issuance, GiftCardRecipient::buyer('ada@example.com', 'Ada'), 'en');
// or
$giftCardCodes->send($issuance, GiftCardRecipient::giftee('grace@example.com', 'Grace', 'Ada', 'Happy birthday!'), 'fr_CA');
```

Il rend le nombre de codes envoyés : aucun pour une émission qui n'a émis aucune carte, dont les codes sont partis la
première fois. Une seule carte qui vient d'être émise — vendue au comptoir, donnée — s'envoie de la même façon,
`send($issued, …)`.

| `GiftCardRecipient` | Contient |
|---|---|
| `email` | L'adresse où va le code, jusqu'à 254 caractères, sans espace ni saut de ligne |
| `name` | Le nom du destinataire, jusqu'à 255 caractères sur une ligne, ou `null` |
| `isBuyer` | S'il s'agit de l'acheteur, par `buyer()`, ou de la personne à qui la carte est destinée, par `giftee()` |
| `from` | Pour `giftee()`, le nom de l'acheteur tel que le courriel le montre, jusqu'à 255 caractères sur une ligne, ou `null` |
| `message` | Pour `giftee()`, le message de l'acheteur, jusqu'à 1 000 caractères, sauts de ligne permis, ou `null` |

Avec `code_mail` activé, le module envoie les codes par Symfony Mailer :

```yaml
phil_commerce_stored_value:
    code_mail:
        enabled: true
        from: 'shop@example.com'   # required
        from_name: 'Le Gnome'      # optional
        shop: 'Le Gnome'           # required: the name the emails give the shop
        secret: '%kernel.secret%'  # the default: what the codes are sealed with until sent
```

Le courriel est en français pour une langue qui commence par `fr`, en anglais sinon : la salutation, qui envoie la
carte, le message, la valeur, le code, l'échéance d'une carte qui en a une, et un rappel que quiconque a le code peut
dépenser la carte. Il a une partie texte brut et une partie HTML qui disent la même chose, sans image, lien ni pistage.

**Le code vaut de l'argent : il attend scellé.** Le courriel quitte `MailerGiftCardCodeSender` avec le code scellé,
dans ses parties et dans l'en-tête `X-Phil-Gift-Card-Code` : XChaCha20-Poly1305 sous une clé dérivée de `secret`, lié à
l'adresse où va le courriel, `pcsv.v1.xchacha20poly1305.<base64url>`. Quand l'application dirige `SendEmailMessage` vers
un transport Messenger asynchrone, le message en file, ses reprises et son transport d'échec ne gardent que le code
scellé. `GiftCardCodeUnsealer`, un écouteur du `MessageEvent` de Mailer, l'ouvre dans le transport qui envoie le
courriel, avant les écouteurs qui le signent ou le chiffrent, et retire l'en-tête.

- Un code qui ne s'ouvre pas — un autre `secret`, un courriel déplacé vers un autre destinataire, une valeur altérée —
  fait échouer l'envoi par une `UnexpectedValueException` : Messenger le reprend, puis le garde, scellé, dans son
  transport d'échec. Changer `secret` pendant que des courriels attendent les y laisse ; remettez l'ancien secret pour
  les envoyer.
- L'écouteur s'exécute sur le répartiteur d'événements que FrameworkBundle donne aux transports de Mailer. Un transport
  construit sans ce répartiteur enverrait la valeur scellée : envoyez ces courriels par le Mailer de l'application
  seulement.

Une application qui a ses propres gabarits implémente plutôt `Application\Contract\GiftCardCodeSender`, et déclare
`GiftCardCodes` avec lui ; elle ne journalise jamais le code, et le scelle avec `GiftCardCodeSeal` si ses courriels
passent par une file.

### Codes

Seize caractères en Base32 de Crockford — sans I, L, O ni U —, en quatre groupes. La lecture pardonne ce qu'une
personne tape : les minuscules, les espaces, les traits d'union, et I, L et O lus comme 1, 1 et 0. Quatre-vingts bits
de hasard mettent la devinette hors de portée **tant que l'application limite la fréquence à laquelle un code peut être
essayé**, sur la page du solde comme au passage à la caisse.

## Crédit en magasin

```php
$storeCredits->grant('customer-42', Money::of(1_500, Currency::of('CAD')), $clock->now(), 'Return of A-0042', 'A-0042');
$storeCredits->balance('customer-42', Currency::of('CAD'));
```

Un solde par client et par devise, ouvert la première fois qu'un crédit est accordé. Un client est nommé par ce que
l'application utilise — un compte, un locataire, un courriel.

### Données personnelles

Avec `phil/privacy-bundle` 0.6.4 ou plus récent installé, le crédit en magasin d'un client fait partie de ses demandes
d'accès et d'effacement, sous le module `commerce.store_credit` :

- **L'export** donne chaque solde, le moment de son ouverture, s'il est actif, et ses mouvements.
- **L'effacement** remplace le client par un pseudonyme aléatoire, le même dans chaque devise, et vide les notes des
  mouvements, ainsi que le numéro de commande d'un retour sans reçu, qui nommait le client. Le solde reste dans les
  comptes, et personne ne peut plus le dépenser. Un remboursement d'une commande qu'il a payée y revient encore.

Dites au client ce qui lui reste avant l'effacement : on ne pourra plus le lui rendre ensuite. Le crédit est trouvé quand
son titulaire porte l'identifiant qu'emploient vos demandes ; une application qui nomme ses titulaires autrement, par une
adresse courriel par exemple, écrit son propre exportateur et son propre effaceur.

Une carte-cadeau n'a pas de titulaire : le module garde l'empreinte de son code, jamais qui la détient. Les notes écrites
sur une carte ne sont pas vidées : n'y nommez personne.

## Payer avec la valeur stockée

```php
$payment = $storedValuePayments->payWithGiftCard($order, '7KQ2-M9XA-3TFD-W8HC', $clock->now());
$payment = $storedValuePayments->payWithStoreCredit($order, 'customer-42', $clock->now(), Money::of(1_000, Currency::of('CAD')));
```

Chaque appel est un paiement du noyau, de méthode `gift_card` ou `store_credit` : créé, la valeur dépensée et le
paiement terminé dans la même transaction. Sans montant, il paie autant de ce qui reste que l'instrument en contient ;
le reste est payé par une autre méthode, pour un paiement partagé. Un instrument annulé ou expiré, un instrument vide
et un montant supérieur à ce que contient l'instrument sont tous refusés avant que le paiement existe : un refus ne
laisse donc aucun paiement derrière lui. Plusieurs paiements tiennent dans une transaction : le noyau compte ceux qui
ne sont pas encore validés.

Le paiement qui complète la commande l'annonce, comme celui d'un processeur : le noyau envoie `OrderPurchased` une fois,
et ce qui l'écoute — des cours, des téléchargements, une liste de souhaits — suit une commande payée par la seule valeur
stockée.

## Remboursements

`Payments::refund()` du noyau atteint `StoredValueGateway`, qui rend le montant à l'instrument d'où il a été dépensé et
enregistre aussitôt le remboursement, sous sa clé d'idempotence : un remboursement redemandé sous la même clé ne rend
rien de plus. Rembourser en crédit en magasin ce qui a été payé autrement relève d'un retour : `StoreCredits::grant()`.

Une carte-cadeau annulée ou expirée depuis qu'elle a payé ne reprend aucune valeur. Le remboursement devient alors le
crédit en magasin du client de la commande, un mouvement `Restored` sur ce crédit — ouvert au besoin. Le module connaît
une carte par son code, pas par son détenteur : l'application nomme le client en implémentant
`Application\Port\StoreCreditHolders`, que la passerelle reçoit par injection automatique.

```php
final class OrderCustomers implements StoreCreditHolders
{
    public function holderOf(string $orderNumber): ?string
    {
        return $this->orders->customerOf($orderNumber);   // whatever the application keeps
    }
}
```

Sans ce service, ou pour une commande dont le client est inconnu, un tel remboursement lève `StoredValueRefused`, tout
comme un remboursement vers un crédit en magasin annulé depuis ; l'application rembourse alors par un autre moyen.

## Valeur créée une seule fois

Une carte-cadeau émise deux fois pour une même commande, ou du crédit accordé deux fois pour un même retour, est de la
valeur donnée pour rien. Le module empêche l'un et l'autre, dans la base de données plutôt qu'en mémoire, pour que la
garantie tienne d'un processus et d'un serveur à l'autre.

### Émettre les cartes d'une commande

`issueFor()` stocke d'un coup les cartes qu'elle émet, en entier ou pas du tout, dans une transaction à elle — ou dans
un point de sauvegarde de la transaction de l'appelant quand il y en a une d'ouverte. Le mouvement `Issued` de chaque
carte porte son rang parmi les cartes de la commande, à partir de 0, dans l'ordre des lignes ; une contrainte d'unicité
sur le numéro de commande, le genre de mouvement et ce rang refuse une seconde carte au même rang.

Deux requêtes qui émettent au même moment les cartes de la même commande — une notification de paiement et sa
répétition, deux workers qui prennent le même message — comptent toutes deux les cartes déjà émises, n'en trouvent
aucune, et essaient toutes deux de les stocker. La base garde la première ; la seconde est refusée, ne stocke rien, et
retourne les cartes de la première dans `GiftCardIssuance::$cards`, avec rien dans `issued` : elle n'a aucun code à
envoyer, et n'en envoie aucun.

```php
$issuance = $giftCards->issueFor($order, $clock->now());

foreach ($issuance as $issued) {          // nothing when another request issued them first
    $mailer->send(/* $issued->code->toString() */);
}

$issuance->cards;                         // every card of the order, whoever issued it
```

Le refus n'atteint pas le gestionnaire d'entités de l'application : les cartes sont stockées par un gestionnaire
d'entités à elles sur la même connexion, si bien que ce que l'application détient reste géré, et que son propre flush
continue. Les cartes retournées sont celles que lit le gestionnaire d'entités de l'application.

Une carte émise au comptoir avec `issue($value, $at, null, $orderNumber)` ne porte aucun rang et n'est pas liée par la
contrainte ; elle compte tout de même parmi les cartes de la commande que `issueFor()` trouve déjà émises.

### Une clé d'idempotence sur une recharge ou un octroi

`GiftCards::load()` et `StoreCredits::grant()` prennent une clé d'idempotence facultative, leur dernier argument :

```php
$giftCards->load($code, Money::of(1_000, Currency::of('CAD')), $clock->now(), 'Top-up', idempotencyKey: $messageId);
$storeCredits->grant('customer-42', Money::of(1_500, Currency::of('CAD')), $clock->now(), 'Return of A-0042', 'A-0042', idempotencyKey: 'return:'.$returnId);
```

Redemandée avec la même clé sur le même instrument, l'opération n'ajoute rien : `load()` retourne la carte telle
qu'elle est, `grant()` retourne le mouvement enregistré en premier. Une autre clé, ou aucune, enregistre un autre
mouvement. On attend le même montant : une clé rejouée avec un autre montant est une erreur, refusée par
`InvalidValue`. Une clé compte de 1 à 128 caractères, sans espaces autour, et est gardée sur le mouvement ; une
contrainte d'unicité sur l'instrument et la clé refuse un second mouvement de même clé, si bien que deux requêtes de
même clé au même moment n'enregistrent qu'un mouvement — le flush de la seconde lève la
`UniqueConstraintViolationException` de Doctrine, ou l'`OptimisticLockException` quand la version de l'instrument a
bougé d'abord, et sa reprise trouve le mouvement.

La clé est celle de l'opération, choisie pour qu'une reprise de la même opération porte la même clé : l'identifiant du
retour qui accorde le crédit, de l'achat qui recharge la carte, du message qui le demande.

### Rejouer un message de Messenger

Un message traité deux fois — repris après un échec, livré deux fois par le transport, ou rejoué par qui peut écrire
dans le transport — exécute deux fois son handler. Signer un message prouve qui l'a envoyé, pas qu'il est nouveau : un
message rejoué porte une signature valide. On rend plutôt le handler sûr à réexécuter :

```php
#[AsMessageHandler]
final readonly class GrantReturnCreditHandler
{
    public function __invoke(GrantReturnCredit $message): void
    {
        $return = $this->returns->get($message->returnId);   // the message carries identifiers only

        $this->storeCredits->grant($return->customer, $return->credit, $this->clock->now(), null, $return->orderNumber, idempotencyKey: 'return:'.$message->returnId);
    }
}
```

Un handler qui émet les cartes d'une commande n'a besoin d'aucune clé : `issueFor()` est idempotente par la commande
elle-même. Elle lève `StoredValueRefused` tant que l'argent n'est pas encaissé : envoyez le message une fois le paiement
terminé.

## La valeur portée à un moment

Une carte vendue ou un crédit accordé est dû jusqu'à ce qu'il soit dépensé : la comptabilité le porte au passif.
`StoredValueLiability` le lit à n'importe quel moment, par devise :

```php
foreach ($storedValueLiability->at(new DateTimeImmutable('2026-11-30 23:59:59 America/Toronto')) as $line) {
    // CAD gift_card paid: $line->outstanding, $line->expired, $line->instruments
}
```

| `LiabilityLine` | Contient |
|---|---|
| `currency`, `kind`, `origin` | La devise, la sorte d'instrument, et pour une carte si elle a été payée ou donnée — `null` pour le crédit en magasin et pour les cartes émises avant que l'origine soit gardée |
| `outstanding` | La valeur qu'on peut encore dépenser à ce moment |
| `expired` | La valeur restée sur des cartes passées leur échéance à ce moment, et non annulées |
| `instruments` | Combien d'instruments ont un solde autre que zéro |

Chaque ligne additionne les soldes que laissent les mouvements jusqu'à ce moment, inclus : un rapport pour la fin d'un
mois passé se lit de la même façon chaque fois qu'il est produit, quoi qu'on ait dépensé ou rechargé depuis. Les
moments sont gardés en UTC : demandez dans le fuseau que vous voulez. Une carte annulée ne porte rien. Les lignes
viennent par devise, puis par sorte, puis par origine. Si la valeur d'une carte passée son échéance reste due, et si les
cartes données comptent au passif, relève de la loi et du comptable : le rapport montre les deux à part.

`Application\Contract\StoredValueLedger` lit les soldes ; `DoctrineStoredValueRepository` l'implémente par une seule
requête groupée par instrument.

## Mouvements

Chaque changement est un mouvement : émis, rechargé, accordé, utilisé, restitué, annulé — son montant, positif quand il
est ajouté, le solde qu'il a laissé, la commande et le paiement qu'il concerne, une note. Les mouvements ne sont jamais
modifiés ni retirés, sauf la note, vidée quand le client est effacé, et le numéro de commande d'un retour sans reçu, vidé
avec elle ; `InstrumentRepository::movementsOf()` liste ceux d'un instrument.
