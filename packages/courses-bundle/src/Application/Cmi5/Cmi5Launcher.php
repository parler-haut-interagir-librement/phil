<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application\Cmi5;

use Closure;
use DateInterval;
use Phil\CoursesBundle\Application\ContentUrls;
use Phil\CoursesBundle\Application\Contract\Cmi5Endpoints;
use Phil\CoursesBundle\Application\Launch;
use Phil\CoursesBundle\Application\LaunchUrl;
use Phil\CoursesBundle\Domain\Cmi5\SessionState;
use Phil\CoursesBundle\Domain\Contract\LaunchSessionRepository;
use Phil\CoursesBundle\Domain\Exception\ActivityUnavailable;
use Phil\CoursesBundle\Domain\Exception\StatementRefused;
use Phil\CoursesBundle\Domain\Model\Activity;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Model\LaunchSession;
use Phil\CoursesBundle\Domain\ValueObject\LaunchSessionId;
use Phil\ElearningPackages\Cmi5\LaunchMethod;
use Psr\Clock\ClockInterface;

/**
 * Launches a cmi5 assignable unit: a session still open for that learner and unit is abandoned, and its `abandoned`
 * statement issued; a new session is opened, its `launched` statement issued; and the unit's URL — on the content
 * origin or absolute — gets the launch parameters of cmi5: `endpoint`, `fetch`, `registration`, `activityId` and
 * `actor`, the learner named by an account of the site. A unit that asks for its own window opens in one; the others
 * are framed in the activity page.
 */
final readonly class Cmi5Launcher
{
    public function __construct(
        private LaunchSessionRepository $sessions,
        private Cmi5Statements $statements,
        private Cmi5Endpoints $endpoints,
        private ContentUrls $urls,
        private Cmi5Settings $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ActivityUnavailable when the unit names no URL, the site no home page or content origin, or an erasure took
     *                             the session meanwhile
     */
    public function launch(Activity $activity, Enrollment $enrollment): Launch
    {
        $homePage = $this->settings->homePage();
        $target = $this->target($activity);
        $now = $this->clock->now();

        foreach ($this->sessions->open($enrollment->id, $activity->id) as $open) {
            $open->end(SessionState::Abandoned, $now);
            $this->sessions->save($open);
            $this->issue(PlatformStatements::abandoned(Cmi5Context::of($open, $enrollment, $activity, $homePage), $open->launchedAt, $now), $enrollment->registration, $open->id->value);
        }

        $session = new LaunchSession(LaunchSessionId::generate(), $enrollment->id, $activity->id, $now, $now->add(new DateInterval(\sprintf('PT%dS', $this->settings->sessionTtl))));
        $this->sessions->add($session);
        $context = Cmi5Context::of($session, $enrollment, $activity, $homePage);
        $url = LaunchUrl::with($target($session->id->value), [
            'endpoint' => $this->endpoints->endpoint(),
            'fetch' => $this->endpoints->fetch($session->id),
            'registration' => $enrollment->registration,
            'activityId' => $context->activityIri,
            'actor' => json_encode($context->actor(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
        ]);
        $this->issue(PlatformStatements::launched($context, $url, $now), $enrollment->registration, $session->id->value);

        return LaunchMethod::OwnWindow->value === $activity->stringSetting('launch_method') ? Launch::newWindow($url) : Launch::embedded($url);
    }

    /**
     * @param array<string, mixed> $statement
     *
     * @throws ActivityUnavailable when an erasure took the session meanwhile
     */
    private function issue(array $statement, string $registration, string $session): void
    {
        try {
            $this->statements->issue($statement, $registration, $session);
        } catch (StatementRefused) {
            throw ActivityUnavailable::because("The learner's records were erased while the activity opened: launch it again.");
        }
    }

    /**
     * The launch URL of a session, its absolute URL, or its file on the content origin under the session's signed prefix;
     * checked before any session is opened.
     *
     * @return Closure(string): string
     *
     * @throws ActivityUnavailable when the activity names no URL, or no content origin is configured
     */
    private function target(Activity $activity): Closure
    {
        $url = $activity->stringSetting('url');

        if (null !== $url) {
            return static fn (): string => $url;
        }

        $path = $activity->stringSetting('path') ?? throw ActivityUnavailable::because(\sprintf('The assignable unit "%s" names no URL.', $activity->id->value));
        $query = $activity->stringSetting('query');

        $this->urls->ensureConfigured();

        return fn (string $launch): string => $this->urls->url($activity->course, $launch, $path, $query);
    }
}
