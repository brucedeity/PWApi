<?php

declare(strict_types=1);

namespace PWApi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PWApi\Exceptions\MarshalException;
use PWApi\Marshal\Marshaller;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\ServerVersion;
use PWApi\Testing\SampleValue;

final class LayoutTest extends TestCase
{
    #[DataProvider('builds')]
    public function testEveryLayoutMatchesTheBytesConfirmedByTheServerCode(int $build): void
    {
        $protocol = new Protocol(new ServerVersion($build));
        $marshaller = new Marshaller($protocol);
        $layouts = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/layouts.json'), true, 4, JSON_THROW_ON_ERROR);

        foreach ($layouts as $name => $hashes)
        {
            $expected = '';

            foreach ($hashes as $firstBuild => $hash)
            {
                $expected = $firstBuild <= $build ? $hash : $expected;
            }

            $value = SampleValue::of($protocol, $name);
            $bytes = $marshaller->marshal($name, $value);
            self::assertSame($expected, hash('xxh64', $bytes), $name);
            self::assertSame($value, $marshaller->unmarshal($name, $bytes), $name);
        }
    }

    public static function builds(): array
    {
        return array_map(static fn(int $build): array => [$build], [7, 8, 26, 27, 52, 53, 84, 85, 99, 100, 155, 156]);
    }

    public function testMembersFollowTheHandWrittenBytes(): void
    {
        $value = ['roleid' => 16, 'level' => 1, 'occupation' => 2, 'froleid' => 3, 'loginday' => 4, 'online_status' => 5, 'name' => 'a', 'nickname' => ''];
        $bytes = '00000010' . '010203' . '0004' . '05' . '026100' . '00';
        $steps = [52 => [[], ''], 53 => [['contrib_old' => 6], '00000006'], 85 => [['delayexpel' => 7, 'expeltime' => 8], '0700000008'], 100 => [['reputation' => 9, 'reincarn_times' => 10, 'gender' => 11], '000000090a0b']];

        foreach ($steps as $build => [$fields, $tail])
        {
            $value += $fields;
            $bytes .= $tail;
            self::assertSame($bytes, bin2hex((new Marshaller(new Protocol(new ServerVersion($build))))->marshal('FMemberInfo', $value)));
        }
    }

    public function testEveryTruncationIsRefused(): void
    {
        $protocol = new Protocol(new ServerVersion());
        $marshaller = new Marshaller($protocol);
        $bytes = $marshaller->marshal('RoleInfo', SampleValue::of($protocol, 'RoleInfo'));
        $refused = 0;

        for ($size = 0; $size < strlen($bytes); $size++)
        {
            try
            {
                $marshaller->unmarshal('RoleInfo', substr($bytes, 0, $size));
            }
            catch (MarshalException)
            {
                $refused++;
            }
        }

        self::assertSame(strlen($bytes), $refused);
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValuesNameTheField(array $changes, string $message): void
    {
        $marshaller = new Marshaller(new Protocol(new ServerVersion()));
        $value = array_replace_recursive($marshaller->defaults('GRoleBase'), $changes);
        $this->expectException(MarshalException::class);
        $this->expectExceptionMessage($message);
        $marshaller->marshal('GRoleBase', $value);
    }

    public static function invalidValues(): array
    {
        return
        [
            [['id' => -1], 'id.-1 does not fit in uint32'],
            [['id' => '1'], 'id.expected uint32, got string'],
            [['name' => "\xff"], 'name.expected UTF-8 text'],
            [['custom_data' => 'xyz'], 'custom_data.expected octets'],
            [['invented' => 1], 'does not have the fields invented'],
            [['forbid' => [['type' => 1]]], 'forbid[0].GRoleForbid needs the fields time, createtime, reason'],
        ];
    }

    public function testAMissingFieldIsNeverFilledSilently(): void
    {
        $marshaller = new Marshaller(new Protocol(new ServerVersion()));
        $value = $marshaller->defaults('GRoleBase');
        unset($value['spouse']);
        $this->expectExceptionMessage('GRoleBase needs the fields spouse');
        $marshaller->marshal('GRoleBase', $value);
    }

    public function testInvalidTextFromTheServerSurvivesARoundTrip(): void
    {
        $marshaller = new Marshaller(new Protocol(new ServerVersion()));
        $bytes = "\x00\x00\x00\x01\x03a\x00b";
        $value = $marshaller->unmarshal('GRoleIDandName', $bytes);

        self::assertSame(['octets' => '610062'], $value['rolename']);
        self::assertSame($bytes, $marshaller->marshal('GRoleIDandName', $value));
    }

    public function testUnreadBytesPointToTheVersion(): void
    {
        $this->expectExceptionMessage('does not match protocols_version 156');
        (new Marshaller(new Protocol(new ServerVersion())))->unmarshal('RoleId', "\x00\x00\x00\x01\x00");
    }
}
