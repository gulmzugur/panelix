<?php

declare(strict_types=1);

namespace App\Module\Fail2ban\Command;

use App\Module\Fail2ban\Service\Fail2ban;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'fail2ban:status', description: 'Fail2ban durumunu gösterir.')]
final class StatusCommand extends Command
{
    public function __construct(private readonly Fail2ban $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('jail', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $jail = $input->getOption('jail');

        if ($jail !== null) {
            $status = $this->client->status($jail);

            if ($status === null) {
                $output->writeln('<error>'.$this->message('Jail kullanılamıyor.').'</error>');

                return self::FAILURE;
            }

            $output->writeln(sprintf('Jail: %s', $status['jail']));
            $output->writeln(sprintf($this->message('  Anlık başarısız deneme: %d'), $status['currentlyFailed']));
            $output->writeln(sprintf($this->message('  Toplam başarısız deneme: %d'), $status['totalFailed']));
            $output->writeln(sprintf($this->message('  Anlık engel: %d'), $status['currentlyBanned']));
            $output->writeln(sprintf($this->message('  Toplam engel: %d'), $status['totalBanned']));

            if ($status['bannedIps'] !== []) {
                $output->writeln($this->message('  Engellenen IP adresleri: ').implode(', ', $status['bannedIps']));
            }

            return self::SUCCESS;
        }

        $overview = $this->client->overview();

        if (!$overview['available']) {
            $output->writeln('<error>'.$this->message('Bu sunucuda Fail2ban kullanılamıyor.').'</error>');

            return self::FAILURE;
        }

        $output->writeln(sprintf($this->message('Jail sayısı (%d), etkin engel toplamı: %d'), count($overview['jails']), $overview['totalCurrentlyBanned']));

        foreach ($overview['jails'] as $status) {
            $output->writeln(sprintf(
                $this->message('  %-24s başarısız(anlık/toplam): %d/%d  engel(anlık/toplam): %d/%d'),
                $status['jail'],
                $status['currentlyFailed'],
                $status['totalFailed'],
                $status['currentlyBanned'],
                $status['totalBanned']
            ));
        }

        return self::SUCCESS;
    }
}
