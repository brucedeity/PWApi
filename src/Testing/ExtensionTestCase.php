<?php

declare(strict_types=1);

namespace PWApi\Testing;

use PHPUnit\Framework\TestCase;
use PWApi\Marshal\Marshaller;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\ServerExtension;
use PWApi\Protocol\ServerVersion;

abstract class ExtensionTestCase extends TestCase
{
    abstract protected function extension(): ServerExtension;

    abstract protected function builds(): array;

    final public function testEveryLayoutSurvivesARoundTripInEveryBuild(): void
    {
        foreach ($this->builds() as $build)
        {
            $protocol = $this->protocol($build);
            $marshaller = new Marshaller($protocol);

            foreach ([...$protocol->structures(), ...$protocol->messages()] as $name)
            {
                $value = SampleValue::of($protocol, $name);
                self::assertSame($value, $marshaller->unmarshal($name, $marshaller->marshal($name, $value)), "$name in $build");
            }
        }
    }

    final protected function protocol(int $build): Protocol
    {
        return new Protocol(new ServerVersion($build), $this->extension());
    }
}
