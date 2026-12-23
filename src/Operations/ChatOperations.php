<?php

declare(strict_types=1);

namespace PWApi\Operations;

use PWApi\Protocol\Daemon;

class ChatOperations extends Operations
{
    public const CHAT_CHANNEL_SYSTEM = 8;
    public const CHAT_CHANNEL_BROADCAST = 9;

    public function chatBroadCast(string $msg, int $channel = self::CHAT_CHANNEL_BROADCAST, int $srcroleid = 0, int $emotion = 0): void
    {
        $this->send('ChatBroadCast', ['channel' => $channel, 'emotion' => $emotion, 'srcroleid' => $srcroleid, 'msg' => $msg], Daemon::GPROVIDER);
    }

    public function privateChat(int $dstroleid, string $dst_name, string $msg, int $channel, int $srcroleid = 0, string $src_name = ''): void
    {
        $this->send('PrivateChat', ['channel' => $channel, 'src_name' => $src_name, 'srcroleid' => $srcroleid, 'dst_name' => $dst_name, 'dstroleid' => $dstroleid, 'msg' => $msg], Daemon::GPROVIDER);
    }
}
