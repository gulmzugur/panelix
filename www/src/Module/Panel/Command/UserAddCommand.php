<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Entity\User;
use App\Shared\Command\Command;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

final class UserAddCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Credentials $credentials,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('user:add');
        $this->setDescription('Panel kullanıcısı oluşturur. Gizli parola istemi için --password seçeneğini atlayın.');
        $this->addOption('email', null, InputOption::VALUE_REQUIRED);
        $this->addOption('first', null, InputOption::VALUE_REQUIRED);
        $this->addOption('last', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_REQUIRED);
        $this->addOption('role', null, InputOption::VALUE_OPTIONAL, 'Rol', 'admin');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($input->getOption('password') === null && $input->isInteractive()) {
                $question = new Question($this->message('Parola: '));
                $question->setHidden(true);
                $question->setHiddenFallback(false);
                $input->setOption('password', $this->getHelper('question')->ask($input, $output, $question));
            }
            $this->validateInput($input);
            $email = Credentials::email($input->getOption('email'));
            if (!$this->credentials->available($email)) {
                throw new \InvalidArgumentException($this->message('E-posta adresi geçersiz veya kullanılamıyor.'));
            }

            $first = trim($input->getOption('first'));
            $last = trim($input->getOption('last'));
            if (mb_strlen($first) > 64 || mb_strlen($last) > 64) {
                throw new \InvalidArgumentException($this->message('Ad ve soyad en fazla 64 karakter olabilir.'));
            }
            $role = match (strtolower(trim((string) $input->getOption('role')))) {
                'super-admin' => User::ROLE_SUPER_ADMIN,
                'admin' => User::ROLE_ADMIN,
                'user' => User::ROLE_USER,
                default => throw new \InvalidArgumentException($this->message('Rol admin, super-admin veya user olmalı.')),
            };

            $user = new User();
            $user->setEmail($email);
            $user->setFirstName($first);
            $user->setLastName($last);
            $user->setRoles([$role]);
            $user->setPassword(Credentials::hash($input->getOption('password')));
            $this->entities->persist($user);
            $this->entities->flush();

            $output->writeln('<info>'.$this->message('Kullanıcı eklendi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
