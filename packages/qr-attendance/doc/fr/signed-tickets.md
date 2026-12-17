<!-- phil-dev source-sha256=d4131ff986be4fe99037677ff2ad940abeb01c677fe355025da6ee614c1566ff -->
# Billets signés

Le code QR d'un billet signé porte son titre d'accès, signé en Ed25519 : qui détient la clé publique le vérifie sans
interroger le serveur et sans liste de billets. Le poste de pointage l'admet en ligne comme tout autre code, et un poste
de phil/checkin qui tourne là où le réseau ne se rend pas — un processus PHP sur le site, muni des clés de vérification
et d'une copie de la liste de révocation — l'admet dès son émission, sans entrée de manifeste.

Le poste dans le navigateur de phil/checkin-bundle ne vérifie pas encore les codes signés : hors ligne, un code signé
que son manifeste ne contient pas est inconnu, donc refusé. Un écouteur de son événement `phil-checkin:lookup` qui les
vérifie dans le navigateur est laissé à un futur bundle de ce paquet.

## Le code

`SignedTicketIssuer` écrit le code d'un titre d'accès :

```php
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\QrAttendance\Ticket\SignedTicketIssuer;

$issuer = new SignedTicketIssuer($signingKey);
$code = $issuer->issue(Credential::of(
    'R-1042',
    'Élise Tremblay',                        // not signed: stays on the server
    [CheckpointId::of('hall'), CheckpointId::of('workshop.3')],
    new DateTimeImmutable('2027-03-14T08:00:00-04:00'),
    new DateTimeImmutable('2027-03-14T18:00:00-04:00'),
    maxEntries: null,
));
$code->value;   // T1~k2026~AQZSLTEwNDIC…~3hWc…
```

Le code est `T1~<clé>~<charge>~<signature>` : le nom de la clé qui signe, puis la charge et sa signature en base64 sûr
pour les URL, sans remplissage, qu'un code QR, un lien et un champ de formulaire transportent sans changement. La charge
contient ce sur quoi le pointage décide, et rien d'autre :

| Champ | Écrit comme |
|---|---|
| Version | Un octet, `1` |
| Identifiant | Un octet de longueur, puis les 1 à 128 octets de l'identifiant du titre |
| Points de contrôle | Un octet de nombre, de 0 à 16, puis chaque point : un octet de longueur et ses 1 à 64 octets ; aucun les ouvre tous |
| Ouverture, fermeture | Deux nombres non signés de 64 bits gros-boutistes de secondes depuis 1970, 0 pour aucune |
| Entrées permises | Un nombre non signé de 32 bits gros-boutiste, 0 pour un nombre quelconque |

La signature couvre `phil/qr-attendance ticket v1`, un octet NUL, le nom de la clé, un octet NUL et la charge : une
signature que la même clé a faite pour autre chose ne passe jamais pour un billet.

Le libellé du titre n'est jamais écrit. Le code QR d'un billet est imprimé, photographié et transféré ; le nom du
détenteur reste sur le serveur, et un appareil qui vérifie hors ligne ne détient aucun nom. Quand le poste est en ligne
et que le personnel doit voir le nom, placez avant `SignedTicketResolver` un résolveur de l'application, qui trouve le
libellé par l'identifiant du titre.

`issue()` refuse avec `InvalidQrAttendance` un titre révoqué, plus de 16 points de contrôle, une ouverture ou une
fermeture avant 1970-01-01T00:00:01Z ou après 9999-12-31T23:59:59Z, et un code plus long que les 512 octets d'un code
de titre ; un identifiant de 128 octets et 16 points de contrôle de 64 octets n'y tiennent pas, quelques points aux
noms courts, oui.

## Au poste

`SignedTicketResolver` est un `CredentialResolver` de phil/checkin : donnez-le au poste, seul ou parmi les résolveurs
de l'application.

```php
use Phil\Checkin\CheckInDesk;
use Phil\Checkin\CredentialResolvers;
use Phil\QrAttendance\Ticket\SignedTicketResolver;

$resolver = new SignedTicketResolver([$verifyingKey], $revocations);
$desk = new CheckInDesk(new CredentialResolvers([$applicationTickets, $resolver]), $ledger, $clock);
```

Il ne lit un code que s'il commence par `T1~`, nomme une clé qu'il détient, et que sa signature tient sur la charge ;
la charge est lue après la signature, jamais avant. Tout le reste — les codes de l'application, un code signé par une
autre clé, un code altéré d'un octet — reçoit `null`, pour que le résolveur suivant soit interrogé, et le poste répond
`ScanOutcome::Unknown` quand aucun ne le connaît. Un code coûte une vérification Ed25519, environ 60 microsecondes sur
un portable.

Le poste décide ensuite comme pour tout titre : un billet pas encore ouvert ou déjà fermé est refusé, une entrée au-delà
de celles permises est refusée, l'anti-retour tient, et chaque pointage est consigné une seule fois dans le registre.

## La révocation

Une signature reste valide jusqu'à la fermeture du billet. Un billet remboursé, transféré ou déclaré volé est refusé par
une liste de révocation : le résolveur rend son titre avec le statut `CredentialStatus::Revoked`, et le poste consigne
la lecture comme `ScanOutcome::Revoked`, pour que le personnel voie pourquoi.

`RevocationList` contient les identifiants que l'application a lus, cherchés en temps constant ; implémentez
`RevocationListInterface` pour les lire ailleurs. Copiez la liste sur chaque poste qui vérifie hors ligne avant que le
réseau tombe, et rafraîchissez-la avec le manifeste : un poste qui n'a pas reçu une révocation admet le billet jusqu'à
sa synchronisation, et le registre consigne alors le conflit. Une liste que le résolveur ne peut pas lire — une
implémentation qui interroge un serveur hors d'atteinte — lève une exception, et la lecture n'admet personne : bâtissez
un poste hors ligne sur une copie `RevocationList`, jamais sur une liste lue par le réseau.

## Rotation des clés

Le nom de la première clé est écrit dans chaque code qu'elle signe. Pour remplacer une clé, émettez avec la nouvelle et
donnez les deux au résolveur, jusqu'à la fermeture du dernier billet de l'ancienne :

```php
$resolver = new SignedTicketResolver([$key2027->verifyingKey(), $key2026->verifyingKey()], $revocations);
```

Le résolveur détient de 1 à 16 clés, chaque nom une seule fois. Une clé qui a fuité est retirée de la liste aussitôt :
ses billets sont refusés, et leurs détenteurs en reçoivent de nouveaux signés par la nouvelle clé.

## Sécurité

- La clé secrète signe un billet pour n'importe qui : gardez-la sur le serveur qui émet les billets. `SigningKey` la
  tient hors des vidages, et ses paramètres hors des traces de pile.
- La clé publique ne permet à personne de signer : inscrivez-la dans la configuration d'un appareil telle que
  `VerifyingKey::toBase64()` l'écrit.
- Un billet signé est un code au porteur : qui le montre en premier entre, comme pour tout billet. Le registre consigne
  chaque entrée une seule fois, et l'anti-retour refuse un code repassé par-dessus la clôture.
