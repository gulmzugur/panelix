<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Tokens;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class ApiTokenListCommand extends Command
{
    public function __construct(private readonly Tokens $tokenManager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('token:list');
        $this->setAliases(['api-token:list']);
        $this->setDescription('API anahtarlarını listeler.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $tokens = $this->tokenManager->list();

            if ($tokens === []) {
                $output->writeln($this->message('API anahtarı yok.'));

                return self::SUCCESS;
            }

            foreach ($tokens as $token) {
                $expires = $token->expires() instanceof \DateTimeInterface ? $token->expires()->format('Y-m-d') : $this->message('hiçbir zaman');
                $lastUsed = $token->lastUsed() instanceof \DateTimeInterface ? $token->lastUsed()->format('Y-m-d H:i') : $this->message('hiçbir zaman');

                $output->writeln(sprintf(
                    $this->message('%s  %s  %s  kullanıcı: %s  bitiş: %s  son kullanım: %s'),
                    $token->uuid(),
                    $token->revoked() ? 'revoked' : 'issued',
                    $token->description(),
                    $token->user()?->email() ?? '-',
                    $expires,
                    $lastUsed
                ), OutputInterface::OUTPUT_RAW);
            }

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
