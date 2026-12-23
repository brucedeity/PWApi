<?php

declare(strict_types=1);

namespace PWApi\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PWApi\Marshal\CompactUINT;

final class CompactUINTTest extends TestCase
{
    #[DataProvider('values')]
    public function testValuesFollowTheServerEncoding(int $value, string $bytes): void
    {
        $offset = 0;
        self::assertSame($bytes, bin2hex(CompactUINT::encode($value)));
        self::assertSame($value, CompactUINT::decode((string) hex2bin($bytes), $offset));
        self::assertSame(strlen($bytes) / 2, $offset);

        $offset = 0;
        self::assertNull(CompactUINT::decode(substr((string) hex2bin($bytes), 0, -1), $offset));
        self::assertSame(0, $offset);
    }

    public static function values(): array
    {
        return [[0, '00'], [0x7f, '7f'], [0x80, '8080'], [0x3fff, 'bfff'], [0x4000, 'c0004000'], [0x1fffffff, 'dfffffff'], [0x20000000, 'e020000000'], [0xffffffff, 'e0ffffffff']];
    }

    public function testValuesOutOfRangeAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CompactUINT::encode(0x100000000);
    }
}
