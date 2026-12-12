<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

use Phil\CollabWhiteboard\Exception\AccessDenied;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Exception\WhiteboardBusy;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Operation\Operation;
use Phil\CollabWhiteboard\Point;

/**
 * Applies what participants do to their boards and tells the others. The application authenticates each participant,
 * gives them their role, and lets them read the board and subscribe to its updates.
 */
final readonly class Collaboration
{
    /** Enough for a crowded board: each retry follows an operation another participant saved in between. */
    private const int ATTEMPTS = 5;

    public function __construct(
        private WhiteboardStore $store,
        private WhiteboardUpdates $updates,
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * The board as stored, or an empty one at version 0 that is saved with its first operation.
     */
    public function open(string $boardId): Whiteboard
    {
        return $this->store->find($boardId) ?? new Whiteboard($boardId);
    }

    /**
     * @throws AccessDenied      when the participant's role does not allow the operation
     * @throws InvalidWhiteboard when the operation does not apply to the board, or takes it past a limit
     * @throws WhiteboardBusy    when the board kept changing while the operation was saved
     */
    public function apply(string $boardId, Participant $participant, Operation $operation): Change
    {
        $this->allow($participant, $operation->requiredRole());

        for ($attempt = 0; $attempt < self::ATTEMPTS; ++$attempt) {
            $board = $this->open($boardId);
            $scene = $operation->appliedTo($board->scene);
            $this->limits->check($scene);
            $next = $board->next($scene);

            if ($this->store->save($next)) {
                $change = new Change($boardId, $next->version, $participant->id, $operation);
                $this->updates->changed($change);

                return $change;
            }
        }

        throw WhiteboardBusy::after($boardId, self::ATTEMPTS);
    }

    /**
     * @throws AccessDenied      when the participant is a viewer
     * @throws InvalidWhiteboard when the point lies past the limits
     */
    public function point(string $boardId, Participant $participant, Point $at): void
    {
        $this->allow($participant, Role::Editor);
        $this->limits->checkCoordinate($at->x, $participant->id);
        $this->limits->checkCoordinate($at->y, $participant->id);

        $this->updates->pointed(new LaserPointer($boardId, $participant->id, $at));
    }

    /**
     * @throws AccessDenied      when the participant is not a facilitator
     * @throws InvalidWhiteboard when the view lies past the limits
     */
    public function present(string $boardId, Participant $participant, Viewport $viewport, FollowMode $mode): void
    {
        $this->allow($participant, Role::Facilitator);

        foreach ([$viewport->area->x, $viewport->area->y, $viewport->area->width, $viewport->area->height] as $coordinate) {
            $this->limits->checkCoordinate($coordinate, $participant->id);
        }

        $this->updates->presented(new PresenterView($boardId, $participant->id, $viewport, $mode));
    }

    private function allow(Participant $participant, Role $needed): void
    {
        if (!$participant->role->allows($needed)) {
            throw AccessDenied::for($participant, $needed);
        }
    }
}
