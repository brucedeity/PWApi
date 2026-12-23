<?php

declare(strict_types=1);

namespace PWApi\Marshal;

use PWApi\Exceptions\MarshalException;

final class Text
{
    private const WIRE_ENCODING = 'UTF-16LE';
    private const RAW_KEY = 'octets';

    public static function decode(string $octets): string|array
    {
        if (!mb_check_encoding($octets, self::WIRE_ENCODING))
        {
            return [self::RAW_KEY => bin2hex($octets)];
        }

        return (string) mb_convert_encoding($octets, 'UTF-8', self::WIRE_ENCODING);
    }

    public static function encode(mixed $text): string
    {
        if (is_array($text) && array_keys($text) === [self::RAW_KEY] && is_string($text[self::RAW_KEY]) && preg_match('/^(?:[0-9a-f]{2})*$/iD', $text[self::RAW_KEY]) === 1)
        {
            return (string) hex2bin($text[self::RAW_KEY]);
        }

        if (!is_string($text) || !mb_check_encoding($text, 'UTF-8'))
        {
            throw new MarshalException('expected UTF-8 text.');
        }

        return (string) mb_convert_encoding($text, self::WIRE_ENCODING, 'UTF-8');
    }
}
