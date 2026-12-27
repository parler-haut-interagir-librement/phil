<!-- phil-dev source-sha256=3a4976cd0df580af68a3fbabc0e534ecbd12e200a652d4ccc6753775f290dc83 -->
# Enregistrer les entrées

## Codes

Un `CredentialCode` est ce qu'un appareil a lu : la charge utile d'un code scanné, ou un numéro tapé au guichet. C'est
de l'UTF-8 valide sans caractères de contrôle, de 1 à 512 octets, pris tel quel : l'appareil retire le saut de ligne
d'un lecteur. Quiconque détient un code entre : la bibliothèque le traite donc comme un secret. Aucun enregistrement ne
l'inscrit, aucun message d'exception ne le nomme, et un appareil hors ligne ne reçoit que `fingerprint($key)`, son
HMAC-SHA256 sous une clé du manifeste. Un numéro tapé au guichet ne convient qu'à l'enregistrement en ligne : un
manifeste hors ligne exige par défaut des codes de 64 bits (voir [Hors ligne](offline.md)).

## Titres d'accès

Un `Credential` est ce que l'application dit qu'un code représente :

| Partie | Sens |
|---|---|
| `id` | L'identifiant de l'application, de 1 à 128 caractères ASCII imprimables : ce que nomment les enregistrements. |
| `label` | Ce que voit le personnel — un nom, une catégorie de billet —, ou null. |
| `checkpoints` | Les `CheckpointId` qu'il ouvre ; aucun les ouvre tous. |
| `validFrom`, `validUntil` | Quand il ouvre et ferme, chacun facultatif, à la seconde. |
| `maxEntries` | Combien de fois il fait entrer son détenteur : une par défaut, null sans limite. |
| `status` | `CredentialStatus::Active` ou `Revoked` : un billet remboursé, une inscription annulée. |

```php
$pass = Credential::of('reg-4411', 'Élise Tremblay', [CheckpointId::of('hall'), CheckpointId::of('stage')], $friday, $sunday, null);
```

## La politique d'admission

`AdmissionPolicy` décide d'une lecture selon le titre d'accès, sa fréquentation, le point de contrôle, la direction et
l'instant, dans cet ordre :

1. un titre révoqué donne `Revoked` ;
2. un point de contrôle qu'il n'ouvre pas donne `WrongCheckpoint` ;
3. une sortie donne `CheckedOut` quand le détenteur est à l'intérieur ou que sa présence est
   [à vérifier](#une-présence-à-vérifier), `NotInside` sinon ;
4. une entrée avant l'ouverture, moins la fenêtre anticipée, donne `NotYetValid` ;
5. une entrée après la fermeture donne `Expired` ;
6. une entrée d'un détenteur déjà à l'intérieur sous anti-retour, sauf si sa présence est à vérifier, ou d'un titre
   dont les entrées sont épuisées, donne `AlreadyAdmitted` ;
7. toute autre entrée donne `Admitted`.

`earlySeconds` (de 0 à 86 400, aucune par défaut) fait entrer les gens avant l'ouverture, quand les portes ouvrent tôt.
`antiPassback` (actif par défaut) refuse une deuxième entrée tant que le détenteur n'est pas sorti, de sorte qu'un code
repassé par-dessus la clôture ne fait entrer personne d'autre ; désactivé, un titre sans limite entre aussi souvent
qu'il est scanné.

La décision est pure : les mêmes entrées donnent le même résultat, au guichet comme sur un appareil hors ligne, dont le
script suit le même ordre.

## Fréquentation

`Attendance` est la situation d'un titre d'accès : ses `entries`, si son détenteur est `inside`, `lastEntryAt`, et une
`version` qui compte les admissions et les sorties inscrites. Un enregistrement `Admitted` ajoute une entrée et place le
détenteur à l'intérieur ; un enregistrement `CheckedOut` le fait sortir ; un refus ne change ni les
entrées ni sa présence à l'intérieur.

### Une présence à vérifier

`inside` suit l'ordre dans lequel les passages ont été **inscrits**, et un journal tenu hors ligne peut arriver en
retard : une personne entre, sort par une porte hors ligne, revient par une autre, et sa sortie n'est synchronisée
qu'ensuite. Elle est sur le site, et `inside` est faux. `toVerify` est alors vrai : le dernier passage inscrit a été
fait hors ligne, et l'heure des lectures le contredit. Il est vrai aussi quand son retour a été refusé `AlreadyAdmitted`
avant l'arrivée de la sortie, et quand une entrée arrive après une sortie plus récente.

Il est vrai aussi quand une personne à l'intérieur s'est vu refuser sa sortie, en ligne ou hors ligne, parce que son
titre est révoqué ou n'ouvre pas cette porte : elle est peut-être partie quand même, et `exitRefusedAt` garde l'heure.
Son entrée ou sa sortie suivante lève le doute ; un titre révoqué n'en a plus, et sa présence reste à vérifier.

Personne n'est retenu pour ce doute : l'anti-retour laisse entrer une personne dont la présence est à vérifier, dans la
limite de ses entrées, et `ScanResult::$toConfirm` est alors vrai, pour que le poste avertisse l'équipe, qui regarde qui
est entré. Une lecture rejouée ne le redit pas.

La librairie ne tranche pas en triant les lectures : l'horloge d'un appareil peut être fausse. Une liste tenue pour la
sécurité des personnes sur un site garde toute personne `inside` **ou** `toVerify`, marquée « à vérifier », et l'équipe
va voir. La lecture suivante faite en ligne lève le doute, dans un sens ou dans l'autre.

Deux horloges qui ne s'accordent pas peuvent cacher la contradiction : quand la sortie est datée d'après le retour, rien
ne dit qu'il y a quelque chose à vérifier. Gardez les appareils à l'heure du réseau.

## Les passes de plusieurs jours

Une passe de fin de semaine ou de festival fait entrer son détenteur plusieurs jours. `Report\PassReport` dit ce
qu'elles sont devenues : les jours où chaque passe est entrée, combien sont entrées chaque jour, et combien sont
entrées aucun jour, un, deux… ou tous les jours — qui a utilisé la passe entière, et qui aurait pu acheter une journée.

```php
use Phil\Checkin\Report\PassReport;

$report = PassReport::of($passIds, ['2026-07-10', '2026-07-11', '2026-07-12'], new DateTimeZone('America/Toronto'), $ledger->admissionsOf($passIds));

$report->daysByPass;         // ['P-1' => ['2026-07-10', '2026-07-12'], 'P-2' => [], …]
$report->passesByDay();      // ['2026-07-10' => 412, …]
$report->passesByDaysCome(); // [0 => 31, 1 => 120, 2 => 207, 3 => 642]
$report->everyDay();         // the passes that came every day
$report->never();            // those that never came
$report->admissionsOutside;  // their admissions on no day of the report
```

Une passe est entrée un jour quand elle a été admise au moins une fois ce jour-là, à n'importe quel point de contrôle,
dans le fuseau horaire donné — celui de l'événement, pour qu'une admission à 23 h 30 compte pour sa soirée. Une
admission faite hors ligne compte comme le détenteur l'a vécue à la porte. Les refus, les sorties et les titres d'accès
qui ne sont pas des passes sont laissés de côté. Les passes sont des identifiants de titres d'accès, y compris celles
jamais lues ; les jours sont de 1 à 31 dates. Les enregistrements viennent d'un registre qui implémente
`Contract\AdmissionHistory`, comme `InMemoryCheckInLedger` et le registre Doctrine de `phil/checkin-bundle`, ou de
toute autre source.

## Le guichet

`CheckInDesk::scan()` résout le code, lit la fréquentation, décide et inscrit un `CheckIn`, refus compris : le personnel
peut voir qui a été refoulé et pourquoi. Un code inconnu n'inscrit rien.

```php
$result = $desk->scan($code, CheckpointId::of('hall'), DeviceId::of('door-1'), Direction::In, ScanId::of($fromDevice));
```

Le `ScanResult` donne le `outcome`, le `credential`, l'`attendance` une fois inscrite — `lastEntryAt` dit quand est
entré un détenteur refusé comme déjà admis —, le `checkIn` et `replayed`.

### Une lecture, une inscription

Un appareil tire un `ScanId` pour chaque lecture et l'envoie avec le code. Une lecture renvoyée sous le même identifiant
— une nouvelle tentative après une réponse perdue sur un réseau faible — n'est pas décidée de nouveau : le guichet
répond avec l'enregistrement inscrit la première fois, `replayed` étant activé. La lecture doit être la même : son code
représente le titre d'accès inscrit, au même point de contrôle, depuis le même appareil, dans la même direction. Toute
autre lecture sous un identifiant déjà inscrit — un code inconnu, un autre titre d'accès, une autre porte — reçoit
`Collision` : rien n'est inscrit, et ni le résultat ni l'enregistrement inscrits sous l'identifiant ne sont rendus,
de sorte qu'un identifiant deviné ou aperçu ne fait entrer personne et ne révèle l'entrée de personne. L'appareil
renvoie la lecture sous un nouvel identifiant. Sans identifiant, le guichet en tire un.

### Deux portes, une entrée

Une admission ou une sortie porte sa séquence, soit un de plus que la version de la fréquentation sur laquelle elle a
été décidée, et le registre ne l'inscrit que si cette version est toujours la dernière. Quand deux appareils scannent en
même temps le même billet à entrée unique, l'un inscrit en premier ; l'inscription de l'autre est refusée, et le guichet
décide de nouveau sur la nouvelle fréquentation — cette fois `AlreadyAdmitted`. Après trois refus de suite, il lève
`LedgerContention`, et la lecture peut être renvoyée sous le même identifiant.

## Profils d'appareil

Un `DeviceProfile` ferme la liste de ce qu'un appareil peut faire à un point de contrôle, en cas de `DeviceAction` ;
une action qu'aucun profil ne liste est refusée, quoi que l'appareil demande :

| Profil | `CheckIn` | `CheckOut` | `WorkOffline` | `ShowHolder` | `SearchByName` |
|---|---|---|---|---|---|
| `Kiosk` | oui | non | non | non | non |
| `Scanner` | oui | oui | oui | oui | non |
| `Desk` | oui | oui | oui | oui | oui |

Une borne libre-service que personne ne surveille ne fait entrer les détenteurs que par leur code : quiconque se tient
devant peut essayer des codes ou des noms, alors elle ne montre aucun libellé et ne trouve personne par nom, et qui
l'emporte n'a aucun manifeste. Un lecteur de porte tenu par l'équipe fait aussi sortir, travaille hors ligne et montre
le libellé ; seul un comptoir d'accueil avec du personnel trouve un détenteur par nom.

```php
if (!$profile->allows(DeviceAction::scan($direction))) {
    // refuse the scan before the desk records anything
}
```

L'application donne à chaque appareil son profil d'après qui y est connecté, jamais d'après ce que l'appareil dit de
lui-même. Le guichet ne lit pas le profil : l'appelant le consulte avant la lecture, et `OfflineSync::apply()` le prend
pour rejeter les lectures d'un journal qu'il ne permet pas. `phil/checkin-bundle` fait les deux pour ses points de
terminaison.
