<!-- phil-dev source-sha256=35af9d58d3155abfe0c29258a5a312fb19572b266a37cdb9ba7c3a5cf0fec175 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans réseau et sans serveur : les conversations du bundle
tournent sur SQLite en mémoire, leurs textes gardés en clair. Elle couvre un clavardage ouvert, en ligne et hors ligne,
la file et sa borne, le jeton et le nom, un agent qui prend, écrit, transfère et ferme, les vérifications de chacun, la
charge des agents, les courses sur un clavardage et les reprises, les clavardages inactifs et la purge, la
transcription, ses auteurs, sa longueur et son envoi, les valeurs par défaut, les limites et le magasin en mémoire. Dans
le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `live-chat-visitor-name`, sous `tests/Fuzz`, donne au nom du visiteur n'importe quels octets : un nom
est nettoyé ou refusé par `InvalidVisitor`, et un nom gardé est de l'UTF-8 valide sur une ligne, sans caractère de
contrôle ni espace autour, dans sa longueur, et reste le même quand on le nettoie de nouveau. La cible de fuzz
`live-chat-transcript` donne à la transcription en texte brut n'importe quel message : le texte est de l'UTF-8 valide
sans caractère de contrôle autre que les sauts de ligne, et chaque ligne d'un message est en retrait.

## Tester du code qui se sert du clavardage

Construisez `LiveChat` sur le `Conversations` du bundle, un `InMemoryLiveChatStore` et le `MockClock` de Symfony ;
passez une disponibilité que le test bascule pour essayer le chemin hors ligne.

```php
$chat = new LiveChat($conversations, new InMemoryLiveChatStore(), new MockClock('2026-12-05 10:00:00'));

$pass = $chat->start('Hello');
$chat->take($pass->chat, 'agent-1');

self::assertSame(ChatStatus::Active, $chat->chat($pass->chat)->status);
```
