<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Shared\Command\Command;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class UserResetPasswordCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Credentials $credentials,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('user:password:reset');
        $this->setAliases(['user:reset:password']);
        $this->setDescription('Kullanıcı parolasını sıfırlar.');
        $this->addOption('email', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $user = $this->credentials->panel($input->getOption('email'));
            if ($user === null) {
                throw new \RuntimeException('Kullanıcı bulunamadı');
            }

            $user->setPassword(Credentials::hash($input->getOption('password')));
            $this->entities->flush();

            $output->writeln('<info>'.$this->message('Parola güncellendi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}