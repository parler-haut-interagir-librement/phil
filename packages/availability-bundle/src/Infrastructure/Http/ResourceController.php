<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Http;

use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Infrastructure\Form\ProfileInput;
use Phil\AvailabilityBundle\Infrastructure\Form\ProfileType;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The person a resource is, the calendars of holidays it follows and the holidays it works on, for a manager.
 */
final readonly class ResourceController
{
    public function __construct(
        private Pages $pages,
        private ProfileRepository $profiles,
        private HolidayFeeds $feeds,
        private FormFactoryInterface $forms,
    ) {
    }

    public function __invoke(Request $request, string $resource): Response
    {
        $this->pages->enter(AvailabilityVoter::MANAGE);
        $entered = $this->pages->resource($resource);
        $profile = $this->profiles->get($entered->id) ?? new ResourceProfile($entered);
        $labels = $this->feeds->labels();
        $input = ProfileInput::of($profile);
        // A feed taken out of the configuration is no choice any more.
        $input->calendars = array_values(array_intersect($input->calendars, array_keys($labels)));

        $form = $this->forms->create(ProfileType::class, $input, ['calendars' => $labels, 'person_message' => $this->pages->message('error.person')])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $profile->linkTo($input->person);
                $profile->follow($input->calendars, $input->workedNames());
                $this->profiles->save($profile);

                return $this->pages->redirect('phil_availability_resource', ['resource' => $entered->id, 'saved' => 'resource']);
            } catch (InvalidStoredValue) {
                $this->pages->refuse($form, 'error.resource', ['max' => ResourceProfile::MAX_WORKED]);
            }
        }

        return $this->pages->render('resource', ['resource' => $entered, 'saved' => Pages::saved($request, ['resource'])], $form);
    }
}
