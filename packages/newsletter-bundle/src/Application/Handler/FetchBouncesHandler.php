<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Handler;

use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Bounces\BounceOutcome;
use Phil\NewsletterBundle\Application\Contract\BounceMailbox;
use Phil\NewsletterBundle\Application\Message\FetchBounces;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reads the bounce mailbox: each unread message handled, then marked so that it is not read again — set aside, never
 * deleted, when it is left for an operator to review.
 *
 * With a `LockFactory`, the mailbox is read under a lock: a reading while another holds it — the command next to the
 * schedule, a message delivered again to a second worker — handles nothing, since both would read the same unread
 * messages and count each soft bounce twice.
 */
#[AsMessageHandler]
final readonly class FetchBouncesHandler
{
    public const string LOCK = 'phil_newsletter.bounce_mailbox';

    private const float LOCK_TTL = 300.0;

    public function __construct(
        private BounceMailbox $mailbox,
        private BounceHandler $bounces,
        private ?LockFactory $locks = null,
    ) {
    }

    /**
     * @return int how many messages were handled
     */
    public function __invoke(FetchBounces $message): int
    {
        $lock = $this->locks?->createLock(self::LOCK, self::LOCK_TTL);

        if ($lock instanceof LockInterface && !$lock->acquire()) {
            return 0;
        }

        try {
            return $this->read(max(1, $message->limit), $lock);
        } finally {
            $lock?->release();
        }
    }

    private function read(int $limit, ?LockInterface $lock): int
    {
        $handled = 0;

        foreach ($this->mailbox->unread($limit) as $id => $raw) {
            $lock?->refresh();
            if (\in_array(BounceOutcome::Review, $this->bounces->handleMessage($raw), true)) {
                $this->mailbox->setAside((string) $id);
            } else {
                $this->mailbox->acknowledge((string) $id);
            }
            ++$handled;
        }

        return $handled;
    }
}
