<!-- phil-dev source-sha256=dba125f6b3e29e7b7ca8e3ad671209f503d56df4805f1584f85d3a85f0fb9422 -->
# Vie privée

Chaque méthode de `GiftExchanges` prend l'identifiant de la personne qui agit, tel que l'application l'a authentifiée,
et donne à cette personne sa propre part de l'échange, rien d'autre.

## Qui lit quoi

| Personne | Lit | Ne lit jamais |
|---|---|---|
| Organisateur | Les participants, si l'échange est tiré, qui n'a pas encore donné d'adresse | Aucune paire, aucune adresse, aucune question |
| Donneur | Son receveur ; l'adresse de son receveur, par la poste, à partir du moment choisi ; ses propres questions et les réponses | Qui lui donne, le receveur de quelqu'un d'autre |
| Receveur | Les questions que son donneur lui a posées | Qui les a posées |

L'organisateur ne lit le tirage qu'en participant, quand il s'est inscrit parmi les participants : il apprend alors son
propre receveur, comme tout le monde.

## Les données d'une personne

`withdrawAddress()` oublie l'adresse d'un participant : son donneur lit alors `NotAvailable::noAddress()`, jusqu'à ce
qu'une autre soit donnée.

Avec [phil/privacy-bundle](https://github.com/parler-haut-interagir-librement/privacy-bundle) installé, le bundle
répond à ses demandes d'accès et d'effacement, la personne concernée étant l'identifiant du participant ou de
l'organisateur :

- l'export donne chaque échange que la personne organise ou auquel elle participe, son adresse, les questions qu'elle a
  posées et celles qu'on lui a posées, avec les réponses ; il ne nomme personne d'autre ;
- l'effacement retire son adresse, les questions qu'elle a posées et les réponses qu'elle a données.

**L'identifiant reste jusqu'à la fermeture de l'échange** : dans la liste des participants, comme organisateur, et dans
le tirage scellé, qui est une seule valeur pour tout le monde. Le rapport d'effacement le dit : `survives` pour
l'échange, `redacted` pour les participants et les questions. Sans phil/privacy-bundle, `partsOf()` et `forget()` font
de même.

## Les refus

| Refus | Quand |
|---|---|
| `AccessDenied::notOrganizer()` | Quelqu'un d'autre que l'organisateur tire, lit la vue d'ensemble ou ferme l'échange. |
| `AccessDenied::notParticipant()` | Quelqu'un hors des participants — l'organisateur qui ne participe pas compris — lit un receveur, une adresse ou des questions, donne une adresse, pose une question ou répond. |
| `AccessDenied::notYourQuestion()` | Un participant répond à une question qui ne lui a pas été posée. Une question inconnue reçoit le même refus, pour que personne n'apprenne quelles questions existent. |
| `NotAvailable::notDrawn()` | Un receveur, une adresse ou une question est demandé avant le tirage. |
| `NotAvailable::alreadyDrawn()` | L'échange est tiré de nouveau, ou deux tirages se croisent : seul le premier est gardé. |
| `NotAvailable::inPerson()` | Une adresse est donnée ou lue dans un échange en personne, qui n'en garde aucune. |
| `NotAvailable::addressNotYet()` | Un donneur lit l'adresse avant le moment choisi par l'organisateur. |
| `NotAvailable::noAddress()` | Le receveur n'a pas encore donné d'adresse. |
| `NotAvailable::tooManyQuestions()` | Un donneur a déjà posé `max_questions_per_giver` questions. |
| `NotAvailable::alreadyAnswered()` | Une question reçoit une seconde réponse, ou deux réponses se croisent : seule la première est gardée. |
| `InvalidRequest` | Un identifiant, une liste de participants ou un texte hors bornes. |
| `ExchangeNotFound` | Aucun échange n'a cet identifiant. |
| `TamperedData` | Une valeur scellée ne s'ouvre pas : changée dans le magasin, copiée d'une autre ligne, ou scellée sous un autre secret. |

Chacun met en œuvre `SecretSantaRefusal`, pour les attraper ensemble.

## Ce que protège le scellement

Le tirage, les adresses, les questions et les réponses sont scellés par XChaCha20-Poly1305 sous une clé dérivée du
secret du bundle par HKDF. Chaque valeur scellée est liée à sa place — son échange, sa ligne, son donneur
pour une question ou une réponse, et sa sorte — : copiée sur un autre participant, un autre donneur, une autre question
ou un autre échange, elle ne s'ouvre plus.

La table des questions nomme le seul donneur : le receveur vient du tirage scellé à la lecture de la question, si bien
qu'aucune colonne ne garde une paire. Qui lit la base sans le secret apprend qui participe, qui a donné une adresse et
combien de questions chaque donneur a posées, jamais qui donne à qui.

Le scellement ne protège pas contre qui détient à la fois la base et le secret : gardez le secret hors de portée de
l'organisateur quand c'est lui qui administre le serveur.

## Fermer un échange

`close()` oublie l'échange avec son tirage, ses adresses et ses questions. Lancez-le une fois les cadeaux donnés, pour
qu'aucune adresse ne reste plus longtemps que l'échange n'en a besoin.
