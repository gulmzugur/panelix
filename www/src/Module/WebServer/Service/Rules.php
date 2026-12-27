<?php

declare(strict_types=1);

namespace App\Module\WebServer\Service;

use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Entity\BlockedBot;
use App\Module\WebServer\Entity\BlockedIp;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final class Rules
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Vhosts $vhosts,
    ) {
    }

    public function add(Domain $site, string $kind, string $value): bool
    {
        $value = trim($value);
        if ($kind === 'ip') {
            if (!filter_var($value, FILTER_VALIDATE_IP)) {
                return false;
            }
            $value = inet_ntop(inet_pton($value));
            if ($site->blockedIps()->exists(static fn ($key, BlockedIp $rule) => $rule->ip() === $value)) {
                return false;
            }
            $rule = new BlockedIp();
            $rule->setIp($value);
            $site->addBlockedIp($rule);
        } elseif ($kind === 'bot') {
            if (!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $value)
                || $site->blockedBots()->exists(static fn ($key, BlockedBot $rule) => strcasecmp($rule->botName(), $value) === 0)) {
                return false;
            }
            $rule = new BlockedBot();
            $rule->setBotName($value);
            $site->addBlockedBot($rule);
        } else {
            throw new \InvalidArgumentException('Unknown protection rule.');
        }

        $rule->setDomain($site);
        $this->entities->persist($rule);
        $this->apply($site);

        return true;
    }

    public function remove(Domain $site, string $kind, string $uuid): bool
    {
        $class = match ($kind) {
            'ip' => BlockedIp::class,
            'bot' => BlockedBot::class,
            default => throw new \InvalidArgumentException('Unknown protection rule.'),
        };
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return false;
        }
        $rule = $this->entities->getRepository($class)->findOneBy(['domain' => $site, 'uuid' => $uuid]);
        if (!$rule) {
            return false;
        }

        if ($rule instanceof BlockedIp) {
            $site->removeBlockedIp($rule);
        } else {
            $site->removeBlockedBot($rule);
        }
        $this->entities->remove($rule);
        $this->apply($site);

        return true;
    }

    private function apply(Domain $site): void
    {
        $connection = $this->entities->getConnection();
        $connection->beginTransaction();
        try {
            $this->entities->flush();
            // Commit only after Nginx accepts the new configuration.
            $this->vhosts->update($site, null, static fn () => $connection->commit());
        } catch (\Throwable $error) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->entities->clear();

            throw $error;
        }
    }
}
