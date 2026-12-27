<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Docker\Service\Docker;
use App\Module\Mail\Service\MailHelperClient;
use App\Module\WebServer\Command\NginxConfigTestCommand;
use App\Shared\Command\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class TestCommand extends Command
{
    public function __construct(
        private readonly Connection $db,
        private readonly CommandExecutor $commands,
        private readonly Docker $docker,
        private readonly MailHelperClient $mail,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('test');
        $this->setDescription('Panelin durumunu denetler.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failures = 0;

        // 1. DB bağlantısı
        try {
            $this->db->fetchOne('SELECT 1');
            $output->writeln('<info>DB: ok</info>');
        } catch (\Exception $e) {
            $output->writeln('<error>DB: '.$this->message($e->getMessage()).'</error>');
            $failures++;
        }

        // 2. nginx config
        try {
            $testCommand = new NginxConfigTestCommand();
            $this->commands->execute($testCommand, 20);

            if (!$testCommand->successful()) {
                throw new \RuntimeException('Yapılandırma geçersiz');
            }
            $output->writeln('<info>nginx: ok</info>');
        } catch (\Exception $e) {
            $output->writeln('<error>nginx: '.$this->message($e->getMessage()).'</error>');
            $failures++;
        }

        // 3. Docker
        $output->writeln($this->docker->available() ? '<info>docker: ok</info>' : '<comment>'.$this->message('docker: kullanılamıyor').'</comment>');

        // 4. Mail helper
        try {
            $status = $this->mail->serverStatus();
            $output->writeln($status !== null ? '<info>mail-helper: ok</info>' : '<comment>'.$this->message('mail-helper: kullanılamıyor').'</comment>');
        } catch (\Exception $e) {
            $output->writeln('<comment>'.$this->message('mail-helper: kullanılamıyor').'</comment>');
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
