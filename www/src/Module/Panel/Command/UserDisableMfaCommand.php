<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Shared\Command\Command;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class UserDisableMfaCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Credentials $credentials,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('user:mfa:disable');
        $this->setAliases(['user:disable:mfa']);
        $this->setDescription('Çok faktörlü doğrulamayı kapatır.');
        $this->addOption('email', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $user = $this->credentials->panel($input->getOption('email'));
            if ($user === null) {
                throw new \RuntimeException('Kullanıcı bulunamadı');
            }

            $user->setMfaEnabled(false);
            $user->setMfaSecret(null);
            $user->setUsesSoftwareToken(false);
            $this->entities->flush();

            $output->writeln('<info>'.$this->message('Çok faktörlü doğrulama kapatıldı.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}