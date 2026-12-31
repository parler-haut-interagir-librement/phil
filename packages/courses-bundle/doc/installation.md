# Installation

```sh
composer require phil/courses-bundle
```

The package needs PHP 8.5 or later with the `dom`, `libxml`, `mbstring`, `sodium` and `zip` extensions, Symfony 8.2.2 or
later, and Doctrine DBAL 4.5. Symfony Flex registers the bundle, its configuration and its routes from the recipe;
without Flex, register it in `config/bundles.php`:

```php
Phil\CoursesBundle\PhilCoursesBundle::class => ['all' => true],
```

## The tables

The bundle keeps its tables through DBAL, on the connection `phil_courses.connection` names. With the ORM, the schema
listener adds them to the schema Doctrine generates, so `doctrine:migrations:diff` writes the migration that creates
them. Without the ORM, create them from `CourseTables`:

```php
$platform = $connection->getDatabasePlatform();
$tables = CourseTables::configure(Schema::editor()->create(), $platform);

foreach ($tables->toSql($platform) as $sql) {
    $connection->executeStatement($sql);
}
```

When a version of the bundle adds a table or a column, `doctrine:migrations:diff` writes the migration that adds them.
Without the ORM, `CourseTables::upgrade()` gives the statements that bring the tables of a connection up to date: the
tables it lacks created, the columns and indexes a table lacks added — nullable, so the rows already kept stay valid —,
and, on MySQL and MariaDB, the identifiers brought to [their collation](#collation-of-the-identifiers); nothing else is
changed, and nothing dropped. Run once more, it gives none. It is tested on SQLite, MySQL 8.4 and PostgreSQL 17. An
enrollment whose cmi5 units were satisfied before the upgrade receives the `satisfied` statements of its blocks and of
its course at its next outcome, as [cmi5](cmi5.md#the-satisfied-statements) explains.

```php
foreach (CourseTables::upgrade($connection) as $sql) {
    $connection->executeStatement($sql);
}
```

### Collation of the identifiers

**Identifiers compare byte by byte**, as PHP compares them: the learner `Ann` is never `ann`.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_course_enrollment`, `phil_course_obligation`, `phil_course_path_enrollment`, `phil_course_transcript` | `learner` |
| `phil_course_assignment` | `assigned_by`, `assignee` |
| `phil_course_retry` | `decided_by` |
| `phil_course_catalogue` | `unit` |
| `phil_course_state` | `state_id` |
| `phil_course_scorm_attempt` | `activity_id`, `enrollment_id`, `id` |
| `phil_course_scorm_data` | `attempt_id` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default. The other identifiers are UUIDs the bundle writes in lowercase.

`utf8mb4_bin` ignores the spaces that end a text. No learner, assignee or unit holds a space, which their identifiers
refuse. The state documents, whose identifiers the content chooses, are compared with their length: the second of two
that differ by final spaces only is refused with `400` on MySQL and MariaDB, and never replaces the first.

### Upgrading from 0.10

1. **Run the migration before the new code**, which reads the new columns. `doctrine:migrations:diff` writes it, or
   `CourseTables::upgrade()` without the ORM: the column `cycle` of `phil_course_enrollment`, the column `notices` of
   `phil_course_obligation` and its index, both columns nullable, and the table `phil_course_imported_result`. Every row
   is kept, and no notice is sent again.
2. **Erase again the people already erased.** Their enrollments, progress and requests for a second chance are still
   there; an erasure runs again without harm.
3. **Optional, once**: an enrollment renewed before this version counts as in its first cycle, so that a course already
   completed again still gives the former certificate until its next renewal. This statement gives it the cycle of its
   obligations; someone certified for the first time in their second cycle may then receive a second certificate.

   ```sql
   UPDATE phil_course_enrollment SET cycle = (
       SELECT MAX(o.cycle) FROM phil_course_obligation o
       WHERE o.course_id = phil_course_enrollment.course_id AND o.learner = phil_course_enrollment.learner)
   WHERE EXISTS (
       SELECT 1 FROM phil_course_obligation o
       WHERE o.course_id = phil_course_enrollment.course_id AND o.learner = phil_course_enrollment.learner AND o.cycle > 1);
   ```

4. A store of the application's own follows its port: `EnrollmentRepository` gains `restart()`, `removeOf()`,
   `claimImport()` and `releaseImport()`, and loses `removeProgresses()`; `RetryRequestRepository` gains
   `ofEnrollments()` and `forgetDecider()`; `AssignmentRepository` gains `claimNotices()` and `returnNotices()`, and its
   `replaceObligation()` and `actionable()` follow new conditions. See [Extension points](extension-points.md).
5. A template of the application over `transcript.html.twig` takes its day and its amounts from the new one, with the
   variable `zone` and the function `phil_courses_amount()`.
6. A `CourseCheckout` no longer adds a course that is in the cart already: see
   [Catalogues](catalogues.md#courses-sold-through-philcommerce-bundle).
7. A cron task of `phil:courses:training` now fails when a notice could not be sent; the next run sends it.
8. Do not import again a file of results imported before this version: its lines are not known.

### Upgrading from 0.9

Until 0.10, only the tables of the SCORM attempts had this collation on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings the other columns to it; run it with `doctrine:migrations:migrate`. Without the ORM,
`CourseTables::upgrade()` gives the same statements. Both were tried on MySQL 8.4 and MariaDB 11.8. The server rewrites
the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On PostgreSQL and
SQLite there is nothing to write.

Two queries to run **before** the migration:

```sql
-- State documents that differ by final spaces only, which would stop the migration: remove one of each.
SELECT activity_hash, registration, MIN(state_id) AS state_id, COUNT(*) AS documents
FROM phil_course_state
GROUP BY activity_hash, registration, state_id COLLATE utf8mb4_bin
HAVING COUNT(*) > 1;

-- Learners written in more than one way: two people, or one person to bring to one spelling.
SELECT MIN(learner) AS learner, COUNT(DISTINCT learner COLLATE utf8mb4_bin) AS spellings
FROM phil_course_enrollment
GROUP BY learner
HAVING COUNT(DISTINCT learner COLLATE utf8mb4_bin) > 1;
```

Run the second one on `phil_course_obligation`, `phil_course_path_enrollment` and `phil_course_transcript` as well.

**What the collation had already confused stays to be repaired**, for the accounts of the application whose identifiers
differ by case only:

- The second of the two to enroll in a course or a path was given the enrollment of the first: what they did there is
  kept under the name of the first, credits included. After the migration, enroll the second, and correct both records.
- The second had no obligation of their own under an assignment to a group or a unit. `Assignments::synchronize()`,
  which the daily run calls, gives it to them after the migration.
- An export of the data of one also held the other's: if it was handed over, treat it as a disclosure.
- An erasure of the data of one also erased the other's: only a backup gives it back.

## The routes

Four route files, each imported under the prefix of the application's choice:

```yaml
# config/routes/phil_courses.yaml
phil_courses:
    resource: '@PhilCoursesBundle/config/routes.php'
    prefix: /courses

phil_courses_cmi5:
    resource: '@PhilCoursesBundle/config/cmi5_routes.php'
    prefix: /cmi5

phil_courses_content:
    resource: '@PhilCoursesBundle/config/content_routes.php'
    prefix: /course-content

phil_courses_admin:
    resource: '@PhilCoursesBundle/config/admin_routes.php'
    prefix: /admin/courses
```

| File | Routes | Firewall |
|---|---|---|
| `config/routes.php` | The pages of a course: the outline, the course of the learner's language, the enrollment, the launch, the completion, the second chance, the commit endpoint of the SCORM sessions, the learner's training and transcript; the catalogues and the enrollment from a catalogue | Behind the application's firewall: the pages need a learner, and a commit names its attempt by its token. The pages of the catalogues also answer a visitor signed out, with the public catalogues: an application that shows them to everyone lets `/catalogues` through its access control |
| `config/cmi5_routes.php` | The fetch URL and the xAPI endpoint the cmi5 units and the xAPI activities talk to | Outside it: each request carries the token of its session, not the learner's cookies |
| `config/content_routes.php` | The files of the imported packages, under the signed prefix of a launch, and the frame of the SCORM run time under `_phil/scorm/` | Outside it, and answered on the content origin only: a file needs a prefix signed for its course that has not expired |
| `config/admin_routes.php` | The administration pages: the second chances, the training overdue or due soon, the transcripts of the learners | Behind the application's firewall: the pages ask for the roles `phil_courses.admin.role` and `phil_courses.training.manager_role` |

The content routes check the signed prefix of each file, as [Security](security.md#the-signed-addresses) explains. A
web server that serves the storage directory itself would hand the files to anyone who knows a course's identifier:
route the whole content origin to the application instead, and let a cache or a CDN in front of it keep the files.

## The Stimulus controller

The SCORM run time draws the Stimulus controller `phil--courses-bundle--scorm-runtime`, with AssetMapper and
symfony/stimulus-bundle: nothing is built. The bundle maps its controller under `@phil/courses-bundle`; enable it in
`assets/controllers.json`, fetched lazily, only on the pages of SCORM activities:

```json
{
    "controllers": {
        "@phil/courses-bundle": {
            "scorm-runtime": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

```sh
composer require symfony/asset-mapper symfony/stimulus-bundle
```

## The content origin

The files of an imported package hold scripts the application did not write. They are served from a content origin —
another host than the application's, best on another registrable domain — so that those scripts never run with the
application's cookies. Point a host of the content origin at the application and name it in
`phil_courses.content.base_url`. Without it, the bundle imports packages but does not launch their content.

## The tables of the SCORM attempts

`phil_course_scorm_attempt` and `phil_course_scorm_data` keep the attempts and their tracking data. They come with the
other tables, from the schema listener or `CourseTables::configure()`, and `CourseTables::upgrade()` adds them to the
tables of 0.1. Their keys use the binary collation `utf8mb4_bin` on MySQL and MariaDB when the schema is given the
platform — the schema listener and `upgrade()` always give it —; the tracking data is a `MEDIUMTEXT` there.

## The tables of the mandatory training

`phil_course_assignment` and `phil_course_obligation` keep the assignments and each learner's obligation under them;
`phil_course_transcript` and `phil_course_credits` the transcripts and the credits each course grants. They come with
the other tables, from the schema listener or `CourseTables::configure()`, and `CourseTables::upgrade()` adds them to
the tables of an earlier version; with the ORM, `doctrine:migrations:diff` writes the same migration. The bundle ships
no Doctrine entity, so its recipe carries no migration.

## The tables of the learning paths and the equivalent courses

`phil_course_path`, `phil_course_path_step` and `phil_course_path_enrollment` keep the learning paths, their steps —
the prerequisites of each as a JSON list — and the learners enrolled in them; `phil_course_equivalence` and
`phil_course_equivalent` the groups of equivalent courses and the course of each language in them, one course per
language in a group. They come with the other tables, and `CourseTables::upgrade()` creates them on MySQL, PostgreSQL
and SQLite alike for an application that runs an earlier version; with the ORM, `doctrine:migrations:diff` writes the
same migration.

## The tables of the catalogues

`phil_course_catalogue` and `phil_course_catalogue_entry` keep the catalogues and the courses each offers — the tags
of an entry as a JSON list, its price as minor units and a currency. They come with the other tables, and
`CourseTables::upgrade()` creates them for an application that runs an earlier version; with the ORM,
`doctrine:migrations:diff` writes the same migration.

## The schedule of the mandatory training

With symfony/scheduler and symfony/messenger installed, the schedule `phil_courses_training` runs the reminders and
the recertifications every day; a worker consumes it:

```sh
composer require symfony/scheduler symfony/messenger
php bin/console messenger:consume scheduler_phil_courses_training
```

Without them, `phil:courses:training` runs from cron; see [mandatory training](mandatory-training.md#the-run). The
reminders go through phil/notifications-bundle when it is registered.

## The pages

The pages extend `@PhilCourses/layout.html.twig`, or the layout `phil_courses.layout` names, which fills the blocks
`title` and `main`. They draw the recipes `Button`, `Badge`, `Input`, `Select`, `Progress` and `Textarea` of the
kit, which the Symfony UX Toolkit installs in the application:

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in button badge input select progress textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

The prices of the catalogues are written as the locale of the request writes them with `ext-intl`, with the decimals
`symfony/intl` gives each currency. The title of the overdue notice to who assigned a course is an ICU message, which
the translator formats with `ext-intl`: without it, that notice fails, unless the application writes its own
`courses.training.overdue_manager.title` in the `phil_notifications` domain.

The administration pages need Symfony Security: its authorization checker grants the role of `phil_courses.admin.role`
for the second chances and of `phil_courses.training.manager_role` for the training of the learners, and without one
the pages are refused to everyone.

The learner is the user Symfony Security signed in, named by their user identifier. An application whose users sign in
with their e-mail address names its own `CurrentLearner` in `phil_courses.current_learner`: the bundle refuses an
identifier that holds an `@`, which would travel in the cmi5 statements.

## The recipe

`recipe/0.2` registers the bundle, copies its configuration and its routes — the administration page under
`/admin/courses` —, and adds `PHIL_COURSES_CONTENT_URL` and `PHIL_COURSES_HOME_PAGE` to the environment. Its
configuration names the role of the managers who see the training of every learner. The recipe in `recipe/0.1` serves
the versions 0.1.

## The remote learning record store

To send the statements to a remote xAPI store, enable `phil_courses.cmi5.remote_lrs`, as
[cmi5](cmi5.md#a-remote-xapi-store) explains: phil/safe-http, which the bundle requires, is its client.
