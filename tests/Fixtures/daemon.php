<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use PWApi\Marshal\CompactUINT;
use PWApi\Marshal\Marshaller;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\ServerVersion;

const UNSOLICITED = "\x05\x03abc";

$behaviour = $argv[1];
$protocol = new Protocol(new ServerVersion());
$marshaller = new Marshaller($protocol);
$getRoleBase = $protocol->call('GetRoleBase')->type;
$getUserRoles = $protocol->call('GetUserRoles')->type;
$server = stream_socket_server('tcp://127.0.0.1:0');
fwrite(STDOUT, stream_socket_get_name($server, false) . "\n");

$frame = static fn(int $type, string $body): string => CompactUINT::encode($type) . CompactUINT::encode(strlen($body)) . $body;

$answer = static function (int $type, string $body) use ($protocol, $marshaller, $getRoleBase, $getUserRoles, $frame): string
{
    if ($type === $getRoleBase)
    {
        $xid = unpack('N', $body)[1] & 0x7fffffff;
        $id = unpack('N', $body, 4)[1];
        $result = ['retcode' => $id === 404 ? 60 : 0, 'value' => [...$marshaller->defaults('GRoleBase'), 'id' => $id, 'name' => "Role$id"]];

        return $frame($type, pack('N', $xid) . $marshaller->marshal('RoleBaseRes', $result));
    }

    if ($type === $getUserRoles)
    {
        $xid = unpack('N', $body)[1] & 0x7fffffff;
        $result = ['retcode' => 0, 'roles' => [['m_int' => 1024, 'm_octets' => bin2hex(mb_convert_encoding('Ação', 'UTF-16LE', 'UTF-8'))]]];

        return $frame($type, pack('N', $xid) . $marshaller->marshal('GetUserRolesRes', $result));
    }

    if ($type === $protocol->message('SysSendMail')->type)
    {
        $mail = $marshaller->unmarshal('SysSendMail', $body);
        $reply = $protocol->message('SysSendMail_Re')->type;

        return $frame($reply, $marshaller->marshal('SysSendMail_Re', ['retcode' => 0, 'tid' => 1 + $mail['tid'] % 7])) . $frame($reply, $marshaller->marshal('SysSendMail_Re', ['retcode' => $mail['receiver'] === 404 ? 217 : 0, 'tid' => $mail['tid']]));
    }

    if ($type === $protocol->message('GMListOnlineUser')->type)
    {
        $list = $marshaller->unmarshal('GMListOnlineUser', $body);
        $user = [...$marshaller->defaults('GMPlayerInfo'), 'userid' => $list['handler'] + 1];
        $reply = ['retcode' => 0, 'gmroleid' => 0, 'localsid' => $list['localsid'], 'handler' => $list['handler'] < 2 ? $list['handler'] + 1 : -1, 'userlist' => [$user]];

        return $frame($protocol->message('GMListOnlineUser_Re')->type, $marshaller->marshal('GMListOnlineUser_Re', $reply));
    }

    return '';
};

while (($client = @stream_socket_accept($server, 30)) !== false)
{
    $bytes = $behaviour === 'greeting' ? UNSOLICITED : '';
    fwrite($client, $bytes);
    $input = '';
    $pending = [];

    while (($chunk = fread($client, 65536)) !== false && $chunk !== '')
    {
        $input .= $chunk;

        while (true)
        {
            $offset = 0;
            $type = CompactUINT::decode($input, $offset);
            $size = $type === null ? null : CompactUINT::decode($input, $offset);

            if ($size === null || strlen($input) - $offset < $size)
            {
                break;
            }

            $body = substr($input, $offset, $size);
            $input = substr($input, $offset + $size);
            $reply = $answer($type, $body);

            switch ($behaviour)
            {
                case 'answer':
                case 'greeting':
                    fwrite($client, UNSOLICITED . $reply);
                    break;
                case 'bytes':
                    foreach (str_split($reply) as $byte)
                    {
                        fwrite($client, $byte);
                        usleep(200);
                    }
                    break;
                case 'reversed':
                    $pending[] = $reply;
                    if (count($pending) === 8)
                    {
                        fwrite($client, implode('', array_reverse($pending)));
                        $pending = [];
                    }
                    break;
                case 'silent':
                    break;
                case 'chatter':
                    for ($count = 0; $count < 40 && @fwrite($client, UNSOLICITED) !== false; $count++)
                    {
                        usleep(50000);
                    }
                    break;
                case 'half':
                    fwrite($client, substr($reply, 0, 10));
                    break 3;
                case 'huge':
                    fwrite($client, "\x05\xe0\x7f\xff\xff\xff");
                    break;
                case 'stale':
                    fwrite($client, $reply);
                    usleep(20000);
                    break 3;
            }
        }
    }

    fclose($client);
}
