<?php

declare(strict_types=1);

namespace PWApi\Operations;

use PWApi\Exceptions\MarshalException;

class RoleOperations extends Operations
{
    private const LAST_BUILD_WITH_SEPARATE_TABLES = 7;

    public function getRoleData(int $roleid): array
    {
        if ($this->hasSeparateTables())
        {
            return $this->getSeparateTables($roleid);
        }

        return $this->call('GetRoleData', ['id' => $roleid])['value'];
    }

    public function getRoleDataMany(array $roleids): array
    {
        if ($this->hasSeparateTables())
        {
            return array_map($this->getSeparateTables(...), $roleids);
        }

        return $this->client->callMany('GetRoleData', array_map(static fn(int $roleid): array => ['id' => $roleid], $roleids));
    }

    public function putRoleData(array $role, bool $overwrite = true): void
    {
        $key = ['id' => $role['base']['id'] ?? throw new MarshalException('GRoleData needs base.id.')];

        if ($this->hasSeparateTables())
        {
            $this->putSeparateTables($key, $role);

            return;
        }

        $this->call('PutRoleData', ['key' => $key, 'overwrite' => (int) $overwrite, 'value' => $role]);
    }

    public function getRole(int $roleid): array
    {
        return $this->call('GetRole', ['id' => $roleid])['value'];
    }

    public function getRoleBase(int $roleid): array
    {
        return $this->call('GetRoleBase', ['id' => $roleid])['value'];
    }

    public function getRoleStatus(int $roleid): array
    {
        return $this->call('GetRoleStatus', ['id' => $roleid])['value'];
    }

    public function getRolePocket(int $roleid): array
    {
        return $this->call('GetRolePocket', ['id' => $roleid])['value'];
    }

    public function getRoleEquipment(int $roleid): array
    {
        return $this->call('GetRoleEquipment', ['id' => $roleid])['equipment'];
    }

    public function getRoleStorehouse(int $roleid): array
    {
        return $this->call('GetRoleStorehouse', ['id' => $roleid])['value'];
    }

    public function getRoleTask(int $roleid): array
    {
        return $this->call('GetRoleTask', ['id' => $roleid])['value'];
    }

    public function getRoleId(string $rolename): int
    {
        return $this->call('GetRoleId', ['rolename' => $rolename])['roleid'];
    }

    public function renameRole(int $roleid, string $oldname, string $newname): void
    {
        $this->call('RenameRole', ['roleid' => $roleid, 'oldname' => $oldname, 'newname' => $newname]);
    }

    public function clearStorehousePasswd(int $roleid, string $rolename): void
    {
        $this->call('ClearStorehousePasswd', ['roleid' => $roleid, 'rolename' => $rolename]);
    }

    public function getRoleForbid(int $roleid): array
    {
        return $this->call('GetRoleForbid', ['key' => ['id' => $roleid]])['value'];
    }

    public function getFriendList(int $roleid): array
    {
        return $this->call('GetFriendList', ['id' => $roleid]);
    }

    private function hasSeparateTables(): bool
    {
        return $this->client->protocol->version->build <= self::LAST_BUILD_WITH_SEPARATE_TABLES;
    }

    private function getSeparateTables(int $roleid): array
    {
        return
        [
            'base' => $this->getRoleBase($roleid),
            'status' => $this->getRoleStatus($roleid),
            'pocket' => $this->getRolePocket($roleid),
            'equipment' => ['inv' => $this->getRoleEquipment($roleid)],
            'storehouse' => $this->getRoleStorehouse($roleid),
            'task' => $this->getRoleTask($roleid),
        ];
    }

    private function putSeparateTables(array $key, array $role): void
    {
        $this->call('PutRoleBase', ['key' => $key, 'value' => $role['base']]);
        $this->call('PutRoleStatus', ['key' => $key, 'value' => $role['status']]);
        $this->call('PutRolePocket', ['key' => $key, 'value' => $role['pocket']]);
        $this->call('PutRoleEquipment', ['key' => $key, 'equipment' => $role['equipment']['inv']]);
        $this->call('PutRoleStorehouse', ['key' => $key, 'value' => $role['storehouse']]);
        $this->call('PutRoleTask', ['key' => $key, 'value' => $role['task']]);
    }
}
