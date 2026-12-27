<?php

declare(strict_types=1);

namespace App\Module\Fail2ban\Command;

use App\Module\Fail2ban\Service\Fail2ban;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'fail2ban:unban', description: 'IP adresinin engelini kaldırır.')]
final class UnbanCommand extends Command
{
    public function __construct(private readonly Fail2ban $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('jail', null, InputOption::VALUE_REQUIRED);
        $this->addOption('ip', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $changed = $this->client->unban((string) $input->getOption('jail'), (string) $input->getOption('ip'));
        } catch (\InvalidArgumentException) {
            $output->writeln('<error>'.$this->message('Geçerli --jail ve --ip değerleri girin.').'</error>');

            return self::INVALID;
        } catch (\RuntimeException) {
            $output->writeln('<error>'.$this->message('Fail2ban işlemi başarısız.').'</error>');

            return self::FAILURE;
        }

        $output->writeln($changed ? '<info>'.$this->message('IP engeli kaldırıldı.').'</info>' : $this->message('Değişiklik yok.'));

        return self::SUCCESS;
    }
}
