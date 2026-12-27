<?php

declare(strict_types=1);

namespace App\Shared\System;

class Command
{
    protected ?string $name = null;
    protected ?string $command = null;
    protected ?string $description = null;
    protected ?string $output = null;
    protected ?string $runAsUser = null;

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function command(): string
    {
        return $this->command ?? throw new \LogicException('Missing command.');
    }

    public function setCommand(string $command): void
    {
        $this->command = $command;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function setOutput(?string $output): void
    {
        $this->output = $output;
    }

    public function output(): ?string
    {
        return $this->output;
    }

    public function setRunAsUser(string $userName): void
    {
        $this->runAsUser = $userName;
    }

    public function runAsUser(): ?string
    {
        return $this->runAsUser;
    }

    public function successful(): bool
    {
        return true;
    }
}
