# Extension points

The bundle is in its `0.x` releases: the ports, the events and the services below may change in a minor release, said
in the changelog. They are meant to be stable from `1.0`.

## `ActivityType`

A type of activity, in `Phil\CoursesBundle\Application\Contract`: the name an activity keeps, the settings it checks,
whether the learner marks it done, and where the learner goes to take it. A service implementing it is collected with
the tag `phil_courses.activity_type`, added by autoconfiguration. The bundle has `page`, `link`, `scorm`, `cmi5` and
`xapi`.

```php
final readonly class WorkshopActivity implements ActivityType
{
    public function __construct(private UrlGeneratorInterface $urls) {}

    public function name(): string
    {
        return 'workshop';
    }

    public function settings(array $settings): array
    {
        return ['room' => (string) ($settings['room'] ?? '')];
    }

    public function completesManually(): bool
    {
        return true;
    }

    public function launch(Activity $activity, Enrollment $enrollment): Launch
    {
        return Launch::newWindow($this->urls->generate('app_workshop', ['room' => $activity->stringSetting('room')], UrlGeneratorInterface::ABSOLUTE_URL));
    }
}
```

A type whose content reports its own outcome answers `false` to `completesManually()`, and calls
`Enrollments::record()` when the outcome comes.

## `CurrentLearner`

Who takes the courses in the request, or null. `SecurityCurrentLearner` reads Symfony Security's user identifier and
refuses one that holds an `@`; an application whose users sign in with their e-mail address names its own service in
`phil_courses.current_learner`, returning a `LearnerId` of a stable identifier.

## `ContentStorage`

Where the files of the imported packages are kept: `write()`, `exists()`, `read()` and `removeDirectory()`, on
relative paths the import checked. `FilesystemContentStorage` writes to `phil_courses.storage.directory`; an
application names its own in `phil_courses.storage.service`, an object storage for instance. The content origin then
serves the files from there, through `ContentController`, which checks the signed prefix of each request first.

## `LearningRecordStore`

Where the cmi5 statements and state documents are kept: `store()`, `state()`, `saveState()` and `deleteState()`.
`DbalLearningRecordStore` keeps them through DBAL. `HttpLearningRecordStore`, enabled by `phil_courses.cmi5.remote_lrs`,
sends the statements to a remote xAPI store and keeps the state documents local, in `DbalLearningRecordStore`: the
port names no agent, which the State resource of xAPI asks for. An adapter of
the application, named in `phil_courses.cmi5.lrs`, keeps them elsewhere; it receives statements the bundle has
already checked against the rules of cmi5, with their `id` set. An adapter that cannot keep a statement throws
`RecordStoreUnavailable`: the xAPI endpoint answers `503`, and a `satisfied` statement it refused is issued again
later.

`store()` and `saveState()` receive the launch session that writes, null for a statement of the platform outside a launch.
`DbalLearningRecordStore` locks it, and throws `StatementRefused`, answered `403`, once an erasure has deleted it: an
adapter that keeps the records in the application's database does the same.

The privacy module reads and erases the statements and state documents of a learner's registrations in
`DbalLearningRecordStore`, with `statementsOf()`, `statesOf()` and `erase()`. With `HttpLearningRecordStore`, whose
`endpoint` names the remote store, or an adapter of the application, an access request says that store keeps them, and
an erasure reports it as surviving: see [cmi5](cmi5.md#privacy).

## `XapiPackageReader`

Reads the `tincan.xml` of an xAPI package into an `XapiPackage` — the course's IRI, title and description, its
`XapiLaunchable` activities and the notes of the reading —, or throws `PackageRefused`. The import asks the service
named in `phil_courses.import.xapi_reader` for an archive that holds `tincan.xml` and neither `cmi5.xml` nor
`imsmanifest.xml`; by default, `ElearningXapiPackageReader`, the adapter of the reader of phil/elearning-packages.
An application names its own service to read the packages of a tool that phil/elearning-packages does not read. See
[xAPI activities](xapi-activities.md#importing-an-xapi-package).

## `LearningPathRepository`, `EquivalenceRepository` and `CatalogueRepository`

The stores of the learning paths, their steps and their enrollments, of the groups of equivalent courses, and of the
catalogues and their entries, aliased by their ports to `DbalLearningPathRepository`, `DbalEquivalenceRepository` and
`DbalCatalogueRepository`, public, so that an application replaces them by aliasing the port to its own service. See
[learning paths](learning-paths.md), [equivalent courses](equivalent-courses.md) and [catalogues](catalogues.md).
`addEnrollment()` keeps a new enrollment in a path; `saveEnrollment()` changes one, and never writes an erased one again.

## `LearnerUnits`

The units of an organization whose catalogues reach a learner — the units they belong to and the units above them —,
in `Phil\CoursesBundle\Application\Contract`: `units(LearnerId $learner)`, a list of opaque unit identifiers, the
ones a unit catalogue names. With phil/organizations-bundle registered, `OrganizationsLearnerUnits` answers it from
`UnitTree::unitIdsOf()` in each organization the learner is a member of, the units above included unless
`phil_courses.catalogues.units_below` is false; an application names its own service in
`phil_courses.catalogues.learner_units`. Without one, the learners see the public catalogues only. See
[Catalogues](catalogues.md#public-and-unit-catalogues).

## `TrainingCosts` and `TrainingUnits`

What the [training reports](training-reports.md) of phil/reporting-bundle read of a completion besides its hours, in
`Phil\CoursesBundle\Application\Contract`: `TrainingCosts::cost(TranscriptEntry $entry)`, a `TrainingCost` in minor
units of `phil_courses.reporting.currency`, named in `phil_courses.reporting.costs`; and
`TrainingUnits::unitOf(LearnerId $learner)`, the identifier of the learner's unit or `null`, named in
`phil_courses.reporting.units`. With phil/organizations-bundle registered, `OrganizationsTrainingUnits` answers the
second from `UnitTree::unitIdsOf()`. `Infrastructure\Reporting\CoursesTrainingSource` is the `TrainingSource` of
phil/reporting-bundle that reads them; an application aliases that port to a service of its own to replace it.

## `CourseCheckout`

Where a learner pays for a course a catalogue sells: `checkout(CatalogueEntry $entry, LearnerId $learner)` adds
`$entry->sellable()` to the learner's cart and answers an address of the site itself, which the page redirects to; an
address of another site is refused. The application implements it on its store — with phil/commerce-bundle, an order
whose customer is the learner's identifier — and names it in `phil_courses.catalogues.checkout`. See
[Catalogues](catalogues.md#courses-sold-through-philcommerce-bundle).

```php
final readonly class StoreCheckout implements CourseCheckout
{
    public function __construct(private Carts $carts, private OrderModifier $orders, private ClockInterface $clock, private UrlGeneratorInterface $urls) {}

    public function checkout(CatalogueEntry $entry, LearnerId $learner): string
    {
        $cart = $this->carts->of($learner->value);
        $this->orders->add($cart, SellableReference::fromValue($entry->sellable()), 1, PricingContext::of(1, $this->clock->now()));

        return $this->urls->generate('app_cart');
    }
}
```

`Carts` is the application's: the store keeps no cart of its own for a customer.

## `AssigneeMembers`

The members of a group or a unit of an organization a course is assigned to: `supports(AssigneeKind $kind)` and
`members(AssigneeKind $kind, string $assignee)`, the stable identifiers of the learners, read lazily. Autoconfigured
with the tag `phil_courses.assignee_members`; the first service that supports a kind answers. See
[mandatory training](mandatory-training.md#groups-and-units).

## `TrainingNotifier`

Tells a person about an assigned course: `notify(TrainingNotice $notice, string $recipient, Obligation $obligation)`.
`NotificationsTrainingNotifier` sends a notification of phil/notifications-bundle, identifiers only, when that bundle
is registered; an application names its own in `phil_courses.training.notifier`.

## `AssignmentRepository` and `TranscriptRepository`

The stores of the assignments and obligations, and of the transcripts and credits, aliased by their ports to
`DbalAssignmentRepository` and `DbalTranscriptRepository`. `AssignmentRepository::actionable()` reads the obligations a
run acts on a page at a time, after the key of the last one of the page before; `TranscriptRepository::completedBetween()`
reads the completions of every learner in a span of time row by row, the oldest first, for the training reports;
`removeOf()` on both serves the privacy module. `AssignmentRepository::replaceObligation()` saves an obligation only
while its row still holds the cycle and the reminders given — not completed for a reminder, completed for a renewal —,
atomically, and says whether it did. The notices an obligation owes are kept with it: `claimNotices()` takes them for one
run, and `returnNotices()` gives back those that could not be sent, which `actionable()` reads again.

## `PackageOpener` and `PackageArchive`

Opening a package for reading: the contracts of phil/elearning-packages. `ZipPackageOpener` reads ZIP archives through
PHP's zip extension within the limits of the import; an application that receives packages in another form aliases
`Phil\ElearningPackages\Contract\PackageOpener` to its own service, whose archive keeps the same checks. `read()`
receives the most a manifest may hold as its second argument, and refuses a larger file before it reads it.

`Phil\ElearningPackages\PackageReader` is a service with the limits and the language of `phil_courses.import`: an
upload form checks a package with it before the import.

## `Completions` and `CourseCompletions`

`Completions::completion(CourseId $course, LearnerId $learner)` answers whether a learner completed a course: a
`Completion` — the enrollment, the course, the learner and the moment, in UTC — or null. It follows the rule that raises
`CourseCompleted`, and a completion stays once reached. With the groups of equivalent courses, a learner who did not
complete the course itself is answered the earliest completion of an equivalent course, whose `course` names it. Another
part of the application that keeps its own model — certificates, badges, a report — asks it rather than reading the
stores. `Completions::completed()` answers for a list of courses at once, by course identifier, with the same rule.
`LearningPaths::completion()` answers the same for a learning path, with the learner's enrollment in it.

With phil/certificates-bundle 0.2 or later, which declares the `CourseCompletions` port, the bundle registers
`CertificatesCourseCompletions` and aliases the port to it. phil/certificates-bundle then asks it for the completion of
a course, by the course's identifier in this bundle and the learner's identifier, and receives the identifier of the
enrollment that completed it, or null. A certificate course names a learning path by `path:` and its identifier, and
receives the identifier of the learner's enrollment in the completed path. The answer is the enrollment's identifier,
followed by `:` and the cycle from the second one on: a course completed again after its renewal is another completion,
and is awarded another certificate. An identifier this bundle cannot hold names no completion. A badge is issued by a listener of the application on `PathCompleted` or `CourseCompleted`.

## `Cmi5Endpoints`

The absolute URLs of the xAPI endpoint and of a session's fetch URL. `RoutedCmi5Endpoints` generates them from the
routes of `config/cmi5_routes.php`.

## `CourseRepository`, `EnrollmentRepository` and `LaunchSessionRepository`

The stores of the courses and of the enrollments, aliased by their ports to the DBAL stores. `CourseRepository` keeps
the blocks of a cmi5 course with `saveBlock()` and `blocks()`; `LaunchSessionRepository` keeps a new session with `add()`
and its changes with `save()`, which never writes an erased session again, and gives and removes the cmi5
launch sessions of enrollments with `ofEnrollments()` and `removeOfEnrollments()`, for the privacy module;
`EnrollmentRepository` notes the `satisfied`
statements an enrollment has with `satisfactions()`, `claimSatisfaction()` — which says false when the satisfaction
was noted already, so that two requests at once issue one statement — and `releaseSatisfaction()`, starts a
completed enrollment again with `restart()`, once for two renewals at the same moment, notes each imported result with
`claimImport()` and `releaseImport()`, and erases a learner's enrollments and everything under them with `removeOf()`.
`RetryRequestRepository::ofEnrollments()` and `forgetDecider()` serve the same privacy module. An application that replaces a store implements
them.

## `ScormAttemptRepository`

Where the SCORM attempts and their tracking data are kept: `add()` for an attempt that begins, `save()` for its changes
— which throws `AttemptRefused` once the attempt is erased, or when `ScormAttempt::follows()` says another request ended
its session or opened the next —, `find()`, `latest()` — the learner's last attempt at an activity —, `ofEnrollments()`
and `removeOfEnrollments()`, which the privacy module reads and erases through. `DbalScormAttemptRepository` keeps them
through DBAL, with the seconds the sessions of each attempt ran by the server's clock; an application that keeps them
elsewhere aliases the port to its own service, and keeps `elapsed` and `sessionOpenedAt`, which the time limits are
counted from.

## Events

The events of [the course model](course-model.md#events) are dispatched through the PSR-14 dispatcher, and carry
identifiers only: a listener reads the rest from the stores. A listener sends the reminder of a release, awards a
certificate on `CourseCompleted`, tells a teacher of a `RetryRequested`, or follows a learner's path through the
blocks of a cmi5 course on `BlockSatisfied`. `ScormSessionEnded` is dispatched at the end of each session of a SCORM
activity, with whether its attempt ended. The mandatory training dispatches `TrainingAssigned`, `ObligationOverdue`,
`ObligationRenewed`, `EnrollmentRenewed` and `CreditsGranted`; see [mandatory training](mandatory-training.md#events).
The learning paths dispatch `LearnerEnrolledInPath` and `PathCompleted`; see [learning paths](learning-paths.md#events).

## Services

Every entry point is a public service named by its class: `Courses`, `Enrollments`, `Availabilities`, `Learning`,
`Completions`, `SecondChances`, `CourseImporter`, `ResultImporter`, `Cmi5Statements`, `Cmi5Tokens`, `Cmi5Launcher`,
`ActivityTypes`, `ScormRuntime`, `ScormTokens`, `XapiLauncher`, `XapiStatements`, `Assignments`, `Transcripts`,
`TrainingRun`, `LearningPaths`, `Equivalences`, `Catalogues`, and the controllers of the pages,
`SecondChancesController`, `ScormController`, `ScormFrameController`, `TrainingController` and `CatalogueController`
among them.
The stores are aliased by their ports: `CourseRepository`, `EnrollmentRepository`, `RetryRequestRepository`,
`LaunchSessionRepository`, `ScormAttemptRepository`, `AssignmentRepository`, `TranscriptRepository`,
`LearningPathRepository`, `EquivalenceRepository`, `CatalogueRepository`.
