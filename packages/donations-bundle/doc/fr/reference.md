<!-- phil-dev source-sha256=091bd2a3061d830d6287033b56cbeb37753e3b50b1d4d1bc66f13c9e6d3eec56 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\DonationsBundle\PhilDonationsBundle` | Le bundle : sa configuration `phil_donations` et ses services. |
| `Phil\DonationsBundle\Domain\Frequency` | Une fois, ou chaque mois. |
| `Phil\DonationsBundle\Domain\Fund\Fund` | Ce à quoi on donne : bornes dans une devise, montants suggérés, dons mensuels, pourboires, objectif. |
| `Phil\DonationsBundle\Domain\Fund\TipPolicy` | Le pourboire suggéré à la plateforme, zéro en premier. |
| `Phil\DonationsBundle\Domain\Fund\FundingGoal` | Un solde ou le budget d'une année, un montant de départ et des paliers, comme jalons de `phil/milestones`. |
| `Phil\DonationsBundle\Domain\Fund\GoalBasis` | `balance` ou `annual_budget`. |
| `Phil\DonationsBundle\Domain\Fund\GoalStanding` | Où en est un objectif : recueilli, cible, pourcentage, barre, reste, pour une page ou un message. |
| `Phil\DonationsBundle\Domain\Fund\ProgressBar` | La largeur d'une barre, logarithmique sous 30 %, puis linéaire. |
| `Phil\DonationsBundle\Domain\Donation\Donation` | Un don reçu, avec son hommage, son message, son anonymat et ses remboursements. |
| `Phil\DonationsBundle\Domain\Donation\DonationLine` | L'identifiant vendable de la ligne d'un don : fonds, fréquence, engagement. |
| `Phil\DonationsBundle\Domain\Donation\Tribute` | Un don fait au nom de quelqu'un, et l'adresse pour l'en aviser. |
| `Phil\DonationsBundle\Domain\Donation\TributeKind` | En hommage ou en mémoire. |
| `Phil\DonationsBundle\Domain\Donation\Pledge` | Un engagement mensuel : son jour, sa prochaine échéance, ses prélèvements. |
| `Phil\DonationsBundle\Domain\Donation\PledgeStatus` | Actif, en pause ou annulé. |
| `Phil\DonationsBundle\Domain\Contract\FundRepository` | Les fonds. |
| `Phil\DonationsBundle\Domain\Contract\DonationRepository` | Les dons, et ce qu'un fonds a recueilli. |
| `Phil\DonationsBundle\Domain\Contract\PledgeRepository` | Les engagements : les actifs d'un fonds, ceux qui sont dus, ceux d'un donateur. |
| `Phil\DonationsBundle\Domain\Event\DonationReceived` | Un don enregistré, par identifiants, avec son heure ; un `Phil\Ddd\Event\DomainEvent`. |
| `Phil\DonationsBundle\Domain\Exception\DonationRefused` | Un fonds, un objectif, un don ou un engagement refusé, avec la raison. |
| `Phil\DonationsBundle\Application\ConfiguredFunds` | Les fonds de la configuration. |
| `Phil\DonationsBundle\Application\Goals` | L'état de l'objectif d'un fonds, compté d'après les magasins. |
| `Phil\DonationsBundle\Application\Pledges` | Les engagements dus, et la pause, la reprise et l'annulation d'un donateur. |
| `Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables` | Ce que sont un don et un pourboire pour le commerce : ce qui se vend et ses options. |
| `Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases` | Enregistre les dons d'une commande payée. |
| `Phil\DonationsBundle\Infrastructure\Commerce\DonationRefunds` | Retire un remboursement des dons de sa commande. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations` | Les dons dans `phil_donation`. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges` | Les engagements dans `phil_donation_pledge`. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables` | Les deux tables, ajoutées à un schéma. |
| `Phil\DonationsBundle\Infrastructure\Doctrine\SchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations` | Les dons en mémoire. |
| `Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges` | Les engagements en mémoire. |
| `Phil\DonationsBundle\Domain\Fund\Share` | La part d'un montant que représente une partie d'un tout. |
| `Phil\DonationsBundle\Domain\Event\DonationRefunded` | Une partie d'un don rendue, avec le numéro de son reçu fiscal. |
| `Phil\DonationsBundle\Application\Donor` | Qui a fait un don : courriel, nom, langue, adresse postale. |
| `Phil\DonationsBundle\Application\Port\DonorDirectory` | Qui sont les donateurs ; l'application l'implémente. |
| `Phil\DonationsBundle\Application\Port\PledgeBilling` | Prend en charge les prélèvements mensuels d'un engagement. |
| `Phil\DonationsBundle\Application\Message\SendThankYou` | Remercie le donateur d'un don. |
| `Phil\DonationsBundle\Application\Message\SendTributeNotice` | Avise la personne que le donateur a nommée. |
| `Phil\DonationsBundle\Application\Message\IssueTaxReceipt` | Émet le reçu fiscal d'un don. |
| `Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt` | Émet un seul reçu fiscal pour les dons d'un donateur dans une année. |
| `Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharge` | Un mois d'un engagement prélevé par un autre module. |
| `Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharges` | Reconnaît les lignes de commande qui prélèvent un engagement. |
| `Phil\DonationsBundle\Infrastructure\Console\TaxReceiptsCommand` | `phil:donations:tax-receipts` : demande les reçus fiscaux d'une année. |
| `Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServices` | Les services qui s'appuient sur un paquet facultatif. |
| `Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServicesPass` | Laisse de côté les courriels sans Messenger, sans Mailer ou sans traducteur. |
| `Phil\DonationsBundle\Infrastructure\Mailer\DonationMail` | Écrit le remerciement et l'avis. |
| `Phil\DonationsBundle\Infrastructure\Messenger\DonationFollowUps` | Demande à un processus de travail la suite d'un don. |
| `Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler` | Envoie le remerciement. |
| `Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler` | Envoie l'avis, puis efface l'adresse. |
| `Phil\DonationsBundle\Infrastructure\Privacy\DonationsPrivacy` | Les dons dans les demandes d'accès et d'effacement. |
| `Phil\DonationsBundle\Infrastructure\Privacy\TributeAddressPurger` | Efface les adresses qu'aucun avis n'a prises. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\Charity` | L'organisme qui émet les reçus fiscaux. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\DonationPaymentReceipts` | Les reçus de paiement sans les textes d'un don. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueTaxReceiptHandler` | Émet le reçu fiscal d'un don, une seule fois. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueYearlyTaxReceiptHandler` | Émet le reçu fiscal de l'année d'un donateur, une seule fois. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptIssuer` | Écrit le reçu d'un ou de plusieurs dons d'un donateur. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients` | Qui reçoit un reçu fiscal. |
| `Phil\DonationsBundle\Infrastructure\ReceiptEmail\YearlyTaxReceipts` | Demande les reçus d'une année, un par donateur et par devise. |
| `Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionBilling` | Prélève les engagements par les abonnements. |
| `Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionCharges` | Reconnaît les mois commandés par les abonnements. |
| `Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionEndings` | Met en pause ou annule un engagement dont l'abonnement est terminé. |
