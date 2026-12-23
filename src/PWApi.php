<?php

declare(strict_types=1);

namespace PWApi;

use InvalidArgumentException;
use PWApi\Operations\ChatOperations;
use PWApi\Operations\FactionOperations;
use PWApi\Operations\GameMasterOperations;
use PWApi\Operations\MailOperations;
use PWApi\Operations\Operations;
use PWApi\Operations\RoleOperations;
use PWApi\Operations\UserOperations;

final readonly class PWApi
{
    private const OFFICIAL_OPERATIONS =
    [
        'role' => RoleOperations::class,
        'user' => UserOperations::class,
        'faction' => FactionOperations::class,
        'mail' => MailOperations::class,
        'chat' => ChatOperations::class,
        'gameMaster' => GameMasterOperations::class,
    ];

    public Client $client;
    public RoleOperations $role;
    public UserOperations $user;
    public FactionOperations $faction;
    public MailOperations $mail;
    public ChatOperations $chat;
    public GameMasterOperations $gameMaster;
    private array $operations;

    public function __construct(Config $config)
    {
        $this->client = new Client($config);
        $classes = self::OFFICIAL_OPERATIONS;

        foreach ($config->extensions as $extension)
        {
            foreach ($extension->operations() as $name => $class)
            {
                if (!is_a($class, $classes[$name] ?? Operations::class, true))
                {
                    throw new InvalidArgumentException("$class cannot provide the operations $name.");
                }

                $classes[$name] = $class;
            }
        }

        $this->operations = array_map(fn(string $class): Operations => new $class($this->client), $classes);
        $this->role = $this->operations['role'];
        $this->user = $this->operations['user'];
        $this->faction = $this->operations['faction'];
        $this->mail = $this->operations['mail'];
        $this->chat = $this->operations['chat'];
        $this->gameMaster = $this->operations['gameMaster'];
    }

    public static function fromArray(array $settings): self
    {
        return new self(Config::fromArray($settings));
    }

    public function operations(string $name): Operations
    {
        return $this->operations[$name] ?? throw new InvalidArgumentException("There are no operations called $name.");
    }
}
