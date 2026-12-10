<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use Phil\LiveChat\Exception\InvalidLimit;

/**
 * The bounds of the live chat: how many chats wait at most, how many one agent answers at once, how many times a
 * transcript is sent, after how long without a message an open chat closes, how long a closed chat is kept, and how
 * many messages a transcript holds.
 */
final readonly class LiveChatLimits
{
    public const int QUEUE_SIZE = 100;

    public const int AGENT_CHATS = 5;

    public const int TRANSCRIPTS = 3;

    public const int IDLE_SECONDS = 1800;

    public const int RETENTION_DAYS = 30;

    public const int TRANSCRIPT_MESSAGES = 500;

    /**
     * @throws InvalidLimit when a limit is not positive
     */
    public function __construct(
        public int $queueSize = self::QUEUE_SIZE,
        public int $agentChats = self::AGENT_CHATS,
        public int $transcripts = self::TRANSCRIPTS,
        public int $idleSeconds = self::IDLE_SECONDS,
        public int $retentionDays = self::RETENTION_DAYS,
        public int $transcriptMessages = self::TRANSCRIPT_MESSAGES,
    ) {
        $limits = [
            'queueSize' => $queueSize,
            'agentChats' => $agentChats,
            'transcripts' => $transcripts,
            'idleSeconds' => $idleSeconds,
            'retentionDays' => $retentionDays,
            'transcriptMessages' => $transcriptMessages,
        ];

        foreach ($limits as $name => $value) {
            if ($value < 1) {
                throw InvalidLimit::of($name);
            }
        }
    }
}
