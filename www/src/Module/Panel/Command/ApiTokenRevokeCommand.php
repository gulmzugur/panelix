<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Tokens;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ApiTokenRevokeCommand extends Command
{
    public function __construct(private readonly Tokens $tokenManager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('token:revoke');
        $this->setAliases(['api-token:revoke']);
        $this->setDescription('API anahtarını iptal eder.');
        $this->addOption('token', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $token = $this->tokenManager->find(trim($input->getOption('token')));

            if ($token === null) {
                throw new \RuntimeException('API anahtarı bulunamadı');
            }

            $this->tokenManager->revoke($token);

            $output->writeln('<info>'.$this->message('API anahtarı iptal edildi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
