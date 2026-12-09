<!-- phil-dev source-sha256=f8f57b9843f8cdc6dc570a695868a734cc84fb532778428068204d7fc72135fb -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : les identifiants, les
langues, les empreintes, les contenus, les textes et les publics et leurs bornes, la lecture des paragraphes, des
phrases et des mots, chaque règle à chaque niveau et dans chaque langue, le vérificateur, ses propres règles et sa borne
de constats, le rapport et ses mesures, les brouillons et les révisions, la soumission et ses justifications, les
relectures et leurs rôles, la validation et le remplacement, le logo, l'état de la source, le retrait, les lectures et
leurs bornes, l'export des données d'un membre, l'oubli d'un contenu ou d'un membre, les événements et le magasin en
mémoire. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `easy-read-check`, sous `tests/Fuzz`, donne au vérificateur n'importe quel texte aux deux niveaux, en
français et en anglais : il rend un rapport ou refuse le texte avec `InvalidVersion`, jamais plus de 1 000 constats,
chacun d'une règle du vérificateur, placé dans un paragraphe du texte, son extrait dans les 80 caractères. Le banc
`EasyReadBench` mesure une page de 12 000 mots vérifiée en langage clair et en facile à lire.

## Tester du code qui emploie des versions

Construisez `EasyRead` sur un `InMemoryEasyReadStore` avec la `MockClock` de Symfony :

```php
$easyRead = new EasyRead(new InMemoryEasyReadStore(), new MockClock('2026-12-05 10:00:00'));

$version = $easyRead->draft('ana', new ContentRef('page', '42'), 'r1', Level::PlainLanguage, 'fr', new Audience('Parents', ['Long sentences']), 'Vous recevez une lettre.');
$easyRead->submit($version->id);
$easyRead->review('editor', $version->id, ReviewerRole::Editor, true);

self::assertSame(Status::Validated, $easyRead->version($version->id)->status);
```
