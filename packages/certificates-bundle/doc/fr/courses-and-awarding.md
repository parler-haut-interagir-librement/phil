<!-- phil-dev source-sha256=95c9e9ef3e426d49d72aeae0688fe79b80ac16023bc854de09b85ac41ae0f7de -->
# Formations et attribution

## Formations

Une formation est ce qu'un certificat reconnaît. `Phil\CertificatesBundle\Application\Courses` les garde, chacune
connue par son *slug* :

```php
use Phil\CertificatesBundle\Domain\ValueObject\Credits;
use Phil\CertificatesBundle\Domain\ValueObject\PassCriteria;

$courses->define(
    'first-aid',                                        // the slug, in the register's URLs
    'First aid',                                        // the name, printed on the certificate
    'The gestures that save lives.',                    // the description
    'Score 70 % or more on the final assessment.',     // the narrative of the criteria, stated by the credential
    new PassCriteria(minimumScore: 70, minimumMinutes: 420, requiredModules: ['cpr', 'burns']),
    validityMonths: 24,                                 // forever when null
    image: 'https://example.org/badges/first-aid.png', // the badge's image, an absolute URL
    recertificationCredits: Credits::fromString('12'), // credits a recertification asks for; none when null
    endsAt: new DateTimeImmutable('2030-01-01 UTC'),    // when the course ends; never when null
);
```

| Champ | Règle |
|---|---|
| *Slug* | Jusqu'à 64 lettres minuscules et chiffres, avec des tirets simples entre eux; unique |
| Nom | De 1 à 255 caractères |
| Énoncé | Non vide : Open Badges exige les critères d'une réalisation |
| Score minimal | De 1 à 100, en pourcentage |
| Minimum de minutes | Au moins 1 |
| Modules exigés | Jusqu'à 100 codes de 1 à 64 caractères, chacun une seule fois |
| Validité | De 1 à 1200 mois |
| Image | Une URL HTTP absolue d'au plus 2048 caractères |
| Crédits de recertification | Plus de 0, avec jusqu'à deux décimales; null quand une recertification exige des acquis |
| Fin | N'importe quel moment; aucun certificat n'est décerné à partir de là, ni valide au-delà |
| Source d'achèvement | De 1 à 255 caractères, sans espaces ni caractères de contrôle; null quand l'application seule décide qui a réussi |

Une valeur hors de ces règles lève `InvalidValue`; un *slug* déjà pris, `CertificateRefused`. `revise()` change ce
qu'une formation dit et exige : les certificats déjà décernés gardent l'attestation qu'ils ont reçue. `retire()` empêche
une formation de décerner des certificats, `reopen()` le lui permet de nouveau; ceux qui ont été décernés restent
valides. Une formation arrivée à sa fin n'en décerne plus non plus; [Expiration et recertification](recertification.md)
traite de la fin des formations et des certificats. Une formation qui nomme une source d'achèvement n'est décernée qu'à
un membre qu'un autre système dit l'avoir achevée ([Sources d'achèvement](completion-sources.md)).

`phil:certificates:course` définit ou révise une formation depuis la console
([Commandes de console](console.md#formations)).

## Attribution

`Phil\CertificatesBundle\Application\Awarding` décerne le certificat d'une formation à une personne apprenante dont les
acquis satisfont à ses critères :

```php
use Phil\CertificatesBundle\Domain\ValueObject\Attainment;

$certificate = $awarding->award(
    'first-aid',
    'Ada Lovelace',                                     // the name printed on the certificate
    'ada@example.org',                                  // the identity the credential is issued to
    new Attainment(score: 84, minutes: 450, completedModules: ['cpr', 'burns']),
    listed: true,                                       // shown on the course's page in the register
    holder: 'member-42',                                // the member's stable identifier, for its credits
);
```

L'application mesure les acquis (le score d'une évaluation, les minutes suivies, les modules terminés) et décide quand
décerner : après une évaluation finale, sur confirmation d'une personne formatrice. Le bundle les compare aux critères
et refuse avec `CertificateRefused` une formation inconnue, retirée ou terminée, ou des critères non satisfaits; le message
énumère ce qui manque : `score`, `minutes`, `module:<code>`.

L'identité est un identifiant décentralisé (`did:…`), une adresse de courriel ou une URL que la personne apprenante
contrôle. Une adresse ou une URL est gardée dans l'attestation sous forme d'empreinte SHA-256 salée, le sel étant tiré
pour chaque certificat, et nulle part ailleurs : le certificat ne stocke aucune adresse de courriel. Quiconque détient
l'attestation et connaît l'adresse peut la comparer à l'empreinte, comme le fait la page de vérification de
`phil/open-badges-bundle`.

Le certificat contient alors :

| Champ | Valeur |
|---|---|
| `id` | Un UUID; l'identifiant de l'attestation est `urn:uuid:<id>` |
| `code` | Un `VerificationCode` de douze caractères, imprimé `7KQ2-M9XA-04TZ` |
| `awardedAt`, `validUntil` | Maintenant, selon l'horloge; maintenant plus les mois de la formation, sans dépasser la fin de la formation, ou null |
| `statusIndex` | Le prochain indice dans les listes d'état ([Révocation](revocation.md)) |
| `credential` | L'`OpenBadgeCredential`, signée comme l'indique `phil_open_badges.securing` : un jeton ou un document |
| `listed` | Indique si la page de la formation l'affiche |
| `holder` | L'identifiant stable du membre quand l'application en a donné un; une adresse de courriel est refusée |
| `renews` | Le certificat qu'il renouvelle, quand une recertification l'a décerné |
| `remindedAt` | Le moment où son titulaire a été rappelé de sa fin pour la dernière fois |
| `completion` | L'identifiant de l'achèvement sur lequel il a été décerné, pour une formation qui nomme une source d'achèvement |

La réalisation de l'attestation est la formation : son identifiant est l'URL de la page de la formation dans le
registre, et son nom, sa description, ses critères et son image sont ceux de la formation. Les révisions ultérieures de
la formation ne la changent pas, ni le nom de la formation sur la page et le PDF du certificat, qui est lu dans
l'attestation.

L'affichage relève du choix de la personne apprenante : un certificat n'est pas affiché, à moins que l'application en
décide autrement, et on le trouve seulement par son code. `Listing` change ce choix par la suite
([Le registre](register.md#ce-que-divulgue-le-registre)).

## Deux attributions à la fois

Chaque certificat prend le prochain indice d'état, un de plus que le plus haut déjà donné. Avec une fabrique de
verrous (celle qu'enregistre FrameworkBundle quand `symfony/lock` est installé, ou celle que nomme `lock_factory`),
`Awarding` prend l'indice, signe l'attestation et stocke le certificat sous le verrou `phil_certificates.status_index`,
de sorte que deux attributions simultanées ne visent jamais le même indice. Le stockage du verrou est partagé par chaque
serveur qui décerne : le stockage `flock` par défaut de FrameworkBundle ne sert qu'un seul serveur, et un site sur
plusieurs serveurs configure un stockage Redis, PDO ou PostgreSQL. Le verrou est libéré une fois le certificat stocké;
une attribution faite dans une transaction que l'application a ouverte est validée plus tard, on la fait donc hors
d'une transaction.

Sans fabrique de verrous (`lock_factory: null`, ou aucun composant de verrou), ou quand un serveur décerne avec un
stockage que les autres ne partagent pas, l'indice d'état unique du stockage refuse la seconde de deux attributions qui
ont pris le même indice. Le dépôt lève alors `Phil\CertificatesBundle\Domain\Exception\StatusIndexTaken`, et `Awarding`
reprend cette attribution : la formation relue, le prochain indice, un nouveau code et un nouvel identifiant,
l'attestation signée de nouveau. Il le fait `Awarding::ATTEMPTS` fois (trois) au plus; au-delà, `StatusIndexTaken`
atteint l'appelant et rien n'a été stocké ni envoyé.

Le dépôt Doctrine lève `StatusIndexTaken` après avoir réinitialisé le gestionnaire d'entités, que Doctrine ferme après
un échec d'écriture, de sorte que la tentative suivante s'exécute sur un gestionnaire ouvert; les entités que
l'application avait chargées de ce gestionnaire avant l'attribution sont détachées et relues. Un dépôt propre à
l'application lève `StatusIndexTaken` quand son stockage refuse un certificat pour un indice ou un code qu'un autre
détient, une fois prêt pour une autre tentative.

Le verrou dure 30 secondes, pour lire l'indice suivant, signer l'attestation et stocker le certificat. Signer avec une
clé locale prend des millisecondes; un signataire qui appelle un service de clés distant peut dépasser le verrou. Une
attribution dont le verrou a expiré reste sûre : les index uniques du stockage sur l'indice d'état, le code et
l'achèvement de la formation sont la revendication qui tranche, de sorte qu'une seconde attribution qui a pris le même
indice entre-temps est refusée avec `StatusIndexTaken` et retentée, et qu'une seconde attribution sur le même
achèvement trouve la première. Gardez le délai d'attente d'un signataire distant bien en dessous de 30 secondes, pour
que les attributions empruntent rarement ce chemin.

## Après une attribution ou une révocation

Avec un répartiteur d'événements, `Awarding` envoie `Phil\CertificatesBundle\Domain\Event\CertificateAwarded` une fois
le certificat stocké (suivi de `CertificateRenewed` pour une recertification), et `Revocation` envoie
`CertificateRevoked`. Chacun porte l'identifiant du certificat, son code de
vérification et le *slug* de sa formation, et rien sur la personne apprenante : un écouteur qui envoie le PDF, ou qui
met en file un message qui le fait, lit le certificat par `CertificateRepository::findByCode()`.

```php
#[AsEventListener]
final readonly class SendCertificate
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(CertificateAwarded $awarded): void
    {
        $this->bus->dispatch(new SendCertificateMessage($awarded->certificateId));
    }
}
```

Les [commandes de console](console.md) décernent et révoquent par les mêmes services : leurs certificats sont donc
annoncés aussi.

## Données personnelles

Avec phil/privacy-bundle 0.6.4 ou plus récent, `CertificatesPrivacy` participe aux demandes d'un membre en tant que
module `certificates`, sans rien à configurer. La personne concernée est l'identifiant du titulaire, comparé octet par
octet : `ann` n'est pas `Ann`.

L'export donne ses certificats, avec les attestations signées, et ses activités de formation continue. L'effacement vide
les certificats du nom, de l'attestation, de la raison d'une révocation et du titulaire : leurs pages répondent qu'un
tel certificat n'existe pas, et plus rien ne les liste. La ligne reste avec son index d'état et sa révocation, puisque
cet index n'est jamais redonné. Une attestation que le titulaire a déjà téléchargée reste valide : révoquez le
certificat avant l'effacement si elle ne doit pas l'être. Les activités sont supprimées.

Un certificat attribué sans titulaire n'est trouvé par aucune demande : donnez le titulaire à `award()` pour un compte
de l'application. Une application qui garde ses certificats ailleurs que dans Doctrine implémente `MemberRecords` et
enregistre `CertificatesPrivacy` avec lui, sous les étiquettes `phil_privacy.exporter` et `phil_privacy.eraser`.
