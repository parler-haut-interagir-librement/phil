<!-- phil-dev source-sha256=4de640b6b5f467fc1fe98686f6865d5281df036ecca44ac198b18858542b0503 -->
# Tests

## Les tests du bundle

La suite `tests/Unit` teste le domaine — les bornes d'une période, ses tranches, les limites d'une mesure et d'un
ensemble de séries — ; les périodes prédéfinies dans un fuseau horaire et les périodes qui les précèdent ; les sources,
les tableaux de bord et les calendriers de la configuration ; les images SVG et les barres ; les mesures et leurs
variations dans plusieurs locales ; les requêtes et les tâches écrites puis relues, et chaque forme refusée ; les
rapports bornés et vérifiés ligne par ligne ; l'exécuteur avec ses livraisons et ses échecs ; les formats, cellules de
formule comprises ; les magasins en répertoire et en mémoire par rapport à un même contrat, identifiants mal formés
compris, des fichiers privés pendant qu'ils sont écrits (jeu de données d'essai `WatchedStream`), un répertoire ouvert
restreint ou refusé, deux fichiers conservés au même moment et un échec qui ne laisse rien ; la file d'attente, les *handlers* et le calendrier, une exécution mise en file une seule fois — chaque exécution d'une planification horaire sur aujourd'hui mise en file — et libérée quand elle ne peut pas l'être, les registres d'exécutions en répertoire et en mémoire ; les livraisons ; les composants et l'accès à un tableau
de bord réservé ; les téléchargements, la commande et le lien EasyAdmin ; la configuration, les services et les clés
des services étiquetés.

La suite `tests/Functional` démarre un noyau avec TwigComponent, LiveComponent, Messenger sur son transport synchrone
et Mailer sur son transport nul. Elle produit le rendu d'un tableau de bord, d'un tableau de bord en direct, d'une
mesure et d'un graphique, et exécute un rapport planifié jusqu'à son courriel. `GlobalSenderTest` l'envoie sans `mail.from`, depuis l'en-tête
`From` global du Mailer, par un seul DSN et par des transports nommés, et constate que le noyau refuse de démarrer sans
l'un ni l'autre.

À partir de la racine du monodépôt :

```sh
vendor/bin/phpunit packages/reporting-bundle/tests
```

Infection tient le bundle à un score de 100 % des mutants couverts.

## Tester le code qui utilise des rapports

Configurez le magasin `memory` dans l'environnement de test et figez l'horloge :

```yaml
# config/packages/test/phil_reporting.yaml
phil_reporting:
    store: memory
```

```php
$queue->queue(new ReportJob('sales', 'csv', new ReportRequest($periods->period(PeriodPreset::LastMonth))));

self::assertStringStartsWith("Order,Date,Total,Paid\r\n", array_values($exports->contents())[0]);
```

`InMemoryJobStore::ids()` et `InMemoryExportStore::contents()` montrent ce que contiennent les magasins. Une source ou
un rapport se teste seul avec une `Period` construite à la main.

## Les requêtes de LiveComponent

`tests/Functional/LiveRequestsTest.php` envoie au composant les requêtes que le navigateur envoie, et le tient à ce que
LiveComponent 3.8.1 impose : sous le nom de sa classe plutôt que sous son nom, le composant répond 404 ; un 422 levé
avant son action, par un résolveur d'arguments ou un attribut de contrôleur, n'en produit aucun rendu ; et une
redirection répond 204 avec `X-Live-Redirect` et son `Location`, sans `X-Live-Url`, tandis qu'une réponse ordinaire
porte l'adresse que ses propriétés d'URL écrivent.
