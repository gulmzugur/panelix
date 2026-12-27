<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Shared\Command\Command;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class UserDeleteCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Credentials $credentials,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('user:delete');
        $this->setDescription('Panel kullanıcısını siler.');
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

            $this->entities->remove($user);
            $this->entities->flush();

            $output->writeln('<info>'.$this->message('Kullanıcı silindi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}