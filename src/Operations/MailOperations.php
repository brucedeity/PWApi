<?php

declare(strict_types=1);

namespace PWApi\Operations;

use PWApi\Protocol\Daemon;

class MailOperations extends Operations
{
    private const MST_WEB = 3;

    public function sysSendMail(int $receiver, string $title, string $context, array $attach_obj = [], int $attach_money = 0): void
    {
        $values =
        [
            'tid' => random_int(1, 0x7fffffff),
            'sysid' => self::MST_WEB,
            'sys_type' => self::MST_WEB,
            'receiver' => $receiver,
            'title' => $title,
            'context' => $context,
            'attach_obj' => $this->fields('GRoleInventory', $attach_obj),
            'attach_money' => $attach_money,
        ];

        $this->request('SysSendMail', $values, Daemon::GDELIVERYD, ['tid']);
    }

    public function dbGetMailList(int $roleid): array
    {
        return $this->call('DBGetMailList', ['id' => $roleid])['maillist'];
    }

    public function dbGetMail(int $roleid, int $mail_id): array
    {
        return $this->call('DBGetMail', ['roleid' => $roleid, 'mail_id' => $mail_id]);
    }
}
