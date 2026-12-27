<?php

declare(strict_types=1);

namespace App\Module\Operation\Handler;

/** İşleyiciler services.yaml içinde açıkça kaydedilir. */
final class Registry
{
    /**
     * @var array<string, Handler>
     */
    private array $handlers = [];

    /**
     * @param iterable<Handler> $handlers
     */
    public function __construct(iterable $handlers)
    {
        foreach ($handlers as $handler) {
            $this->handlers[$handler->type()] = $handler;
        }
    }

    public function handler(string $type): ?Handler
    {
        return $this->handlers[$type] ?? null;
    }

    /**
     * @return string[] kayıtlı türler
     */
    public function types(): array
    {
        return array_keys($this->handlers);
    }
}
