<!-- phil-dev source-sha256=82671cd250353e8eaadeed18a1a84287a961643ec79af3b666289654b02c6b24 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau, les magasins DBAL sur SQLite en mémoire : les
adresses et leurs clés, les enregistrements de consentement et leur libellé, les bornes de la politique, l'identité de
l'expéditeur, la surveillance d'un panier et son délai repris, le balayage — la fenêtre, la commande et le
consentement relus, un seul rappel, un envoi en échec jamais repris, la limite —, les deux liens et leur échéance,
l'écouteur, la purge des paniers et des historiques de consentement, la langue gardée avec le panier, le verrou du
balayage, les deux commandes, la configuration et les services du bundle, l'écouteur de schéma, les deux
magasins de chaque sorte face aux mêmes tests de contrat, la fusion de deux enregistrements d'un même panier — sur
SQLite, et sur une plateforme sans upsert —, l'exportation et l'effacement d'une personne, et le rappel écrit et remis au
canal courriel de `phil/notifications-bundle`. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

La suite d'intégration, sous `tests/Integration`, fait tourner les deux magasins sur PostgreSQL 17 et MySQL 8.4, lus dans `PHIL_TEST_POSTGRESQL_URL` et `PHIL_TEST_MYSQL_URL` (`phil-dev services up`), et est sautée sans
eux : les tests de contrat de chacun, la fusion de deux enregistrements, un enregistrement qui trouve la ligne qu'une autre
connexion a insérée dans la transaction de l'application, et deux enregistrements du même panier qui gardent une seule
ligne.

La cible de fuzz `abandoned-cart-links`, sous `tests/Fuzz`, prend n'importe quelle chaîne comme adresse, comme langue et
comme jeton de chaque lien : une adresse est lue ou refusée par l'exception du paquet, se relit à l'identique avec son
domaine en minuscules, une langue se relit de même comme une locale, et aucun jeton autre que celui du rappel ne rouvre le panier ni ne retire le consentement. Le banc
`AbandonedCartsBench` surveille mille changements d'un panier, et balaie mille paniers dus.

## Tester du code qui envoie des rappels

Mettez `store: memory` dans l'environnement de test, ou construisez `AbandonedCarts` sur les magasins en mémoire et un
expéditeur propre au test, qui garde les rappels :

```php
$sender = new class implements ReminderSender {
    public array $sent = [];

    public function send(Reminder $reminder): void
    {
        $this->sent[] = $reminder;
    }
};
$consents = new ReminderConsents(new InMemoryConsentLedger());
$carts = new AbandonedCarts(new InMemoryWatchedCarts(), $orders, $consents, $sender, new SenderIdentity('Shop', 'Address', 'Contact'));

$consents->give(EmailAddress::fromString('ann@example.org'), ConsentSource::Checkout, 'Remind me.', $now);
$carts->watch($cart, 'ann@example.org', $now);
$carts->sweep($now->modify('+10 hours'));

self::assertSame($cart->number, $sender->sent[0]->orderNumber);
```
