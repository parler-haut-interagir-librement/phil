# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\VerificationMarksBundle\PhilVerificationMarksBundle` | The bundle: its configuration `phil_verification_marks` and its services. |
| `Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface` | The member signed in, and the member a verifier names. |
| `Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface` | The profile address of a subject, which a site links back to. |
| `Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface` | The TXT records of a name. |
| `Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface` | The name of the organization of a membership mark. |
| `Phil\VerificationMarksBundle\Application\Contract\ExpiredChallengesInterface` | A store that removes the expired domain challenges. |
| `Phil\VerificationMarksBundle\Application\Message\RecheckMarks` | The message that checks a batch of links and domains again. |
| `Phil\VerificationMarksBundle\Application\RecheckReport` | What a round of rechecks found. |
| `Phil\VerificationMarksBundle\Application\Exception\VerificationMarksBundleExceptionInterface` | Every exception of the bundle. |
| `Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable` | A site, a file or the records of a domain that could not be read. |
| `Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists` | A second standing mark of the same claim. |
| `Phil\VerificationMarksBundle\Application\Exception\StoredMarkUnreadable` | A row of the tables the bundle never wrote. |
| `Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore` | The store on Doctrine DBAL, which keeps a subject to fifty standing marks and purges the expired challenges. |
| `Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables` | The tables and their indexes, described once. |
| `Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks` | Reads the proofs and gives them to the library: a link, a domain, the rechecks. |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\SafeProofReader` | Reads a page or a proof file through phil/safe-http. |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\DnsGetRecordTxt` | The TXT records through `dns_get_record()`. |
| `Phil\VerificationMarksBundle\Infrastructure\Routing\RouteProfileAddresses` | The profile address from a route. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\MarksController` | The member's marks, and the forms to prove, declare and take off. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController` | The forms to grant, recognize and revoke, after a recent sign-in. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\Access` | The member signed in, and the member named in a form. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard` | The CSRF token of the forms. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\Pages` | The pages rendered in their layout. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\Refusal` | Why a form was refused: its message and its status. |
| `Phil\VerificationMarksBundle\Infrastructure\Security\TokenMemberDirectory` | The default directory, on the Symfony user. |
| `Phil\VerificationMarksBundle\Infrastructure\Twig\VerificationMarksExtension` | The functions `verification_marks()`, `is_automated_account()` and `verification_mark_organization()`. |
| `Phil\VerificationMarksBundle\Infrastructure\Organizations\OrganizationsBundleNames` | The names of the organizations of phil/organizations-bundle. |
| `Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument` | The proof file of this site's own domain, a document of phil/well-known-bundle. |
| `Phil\VerificationMarksBundle\Infrastructure\Messenger\RecheckMarksHandler` | Runs a round of rechecks on `RecheckMarks`. |
| `Phil\VerificationMarksBundle\Infrastructure\Scheduler\VerificationMarksSchedule` | The schedule `phil_verification_marks`. |
| `Phil\VerificationMarksBundle\Infrastructure\Console\RecheckCommand` | The command `phil:verification-marks:recheck`. |
| `Phil\VerificationMarksBundle\Infrastructure\Privacy\VerificationMarksPrivacy` | The module `verification_marks` of phil/privacy-bundle. |
| `Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\RequirementsPass` | Stops the build with pages and no CSRF protection or Security, or a proof file and no phil/well-known-bundle. |

## Services

| Service | Public | What it is |
|---|---|---|
| `Phil\VerificationMarks\VerificationMarks` | yes | The library's service |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks` | yes | The reads of the proofs |
| `Phil\VerificationMarks\Contract\VerificationMarksStoreInterface` | yes | Alias of the store |
| `Phil\VerificationMarks\Contract\VerifierPolicyInterface` | yes | Alias of the policy |
| `phil_verification_marks.http_client` | no | The `SafeHttpClient` of the reads |
| `Phil\VerificationMarksBundle\Infrastructure\Http\MarksController`, `VerifierController` | yes | The pages |
