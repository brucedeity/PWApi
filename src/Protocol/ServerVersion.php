<?php

declare(strict_types=1);

namespace PWApi\Protocol;

use InvalidArgumentException;

final readonly class ServerVersion
{
    public const FIRST_BUILD = 7;
    public const LAST_OFFICIAL_BUILD = 156;

    public function __construct(public int $build = self::LAST_OFFICIAL_BUILD)
    {
        if ($build < self::FIRST_BUILD)
        {
            throw new InvalidArgumentException(sprintf('protocols_version %d is older than %d, the first supported build.', $build, self::FIRST_BUILD));
        }
    }

    public function isOfficial(): bool
    {
        return $this->build <= self::LAST_OFFICIAL_BUILD;
    }

    public function client(): string
    {
        if (!$this->isOfficial())
        {
            return 'custom';
        }

        $client = '';

        foreach (require __DIR__ . '/../../data/client-versions.php' as $firstBuild => $version)
        {
            if ($firstBuild <= $this->build)
            {
                $client = $version;
            }
        }

        return $client;
    }
}
