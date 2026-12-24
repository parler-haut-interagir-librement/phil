<!-- phil-dev source-sha256=2a5c060a1ee82fa561a0721fe83ae3fd00caa863084bfe62b8a4eda60c6c986d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : les clés, leur fichier et les adresses dont elles
répondent, les hôtes des sites, le corps d'une soumission et ses limites, la lecture de chaque code d'état, la requête
que `HttpSubmissionSender` envoie au `MockHttpClient` de Symfony et un point d'accès injoignable, et le service — ce
qui est mis en file et ce qui ne l'est pas, chaque adresse une fois, une requête par hôte et par tranche de
10 000 adresses, ce qui est remis en file et ce qui est abandonné, le plafond de la file, le journal et le fichier de
clé. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `indexnow-submission`, sous `tests/Fuzz`, lit une clé, un hôte et des adresses de n'importe quel JSON :
chaque partie est lue ou refusée par l'exception du paquet ou celle de `phil/url`, et une soumission lue tient 1 à
10 000 adresses, chacune une fois, toutes sur son hôte. Le banc `IndexNowBench` met en file une rafale de mille
modifications de cinquante pages, et envoie vingt mille adresses sur deux hôtes avec un expéditeur qui n'envoie rien.

## Tester du code qui soumet

Construisez `IndexNow` sur un expéditeur propre au test, qui garde les soumissions et répond ce dont le test a besoin :

```php
$sender = new class implements SubmissionSender {
    public array $sent = [];

    public function send(Submission $submission): SubmissionResult
    {
        $this->sent[] = $submission;

        return new SubmissionResult($submission->site->host, \count($submission->urls), Outcome::Accepted, 200);
    }
};
$indexNow = new IndexNow([new Site('example.org', new Key('testkey01'))], $sender);

$indexNow->queue(new PagePublished(Url::fromString('https://example.org/a'), 'en', true, 'page:1'));
$indexNow->flush();

self::assertSame(['https://example.org/a'], $sender->sent[0]->urls);
```

Pour tester les requêtes elles-mêmes, donnez à `HttpSubmissionSender` le `MockHttpClient` de Symfony et lisez la
`MockResponse`.
