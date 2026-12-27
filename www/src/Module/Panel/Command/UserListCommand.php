<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Entity\User;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class UserListCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('user:list');
        $this->setDescription('Panel kullanıcılarını UUID ve rolleriyle listeler.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $users = $this->em->getRepository(User::class)->findBy([], ['email' => 'ASC']);

        $output->writeln('<info>'.$this->message('Kullanıcılar:').'</info>');

        foreach ($users as $user) {
            $output->writeln(sprintf(
                '  %s | %s %s | %s | %s',
                $user->email(),
                $user->firstName(),
                $user->lastName(),
                implode(',', $user->getRoles()),
                $user->uuid(),
            ), OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }
}