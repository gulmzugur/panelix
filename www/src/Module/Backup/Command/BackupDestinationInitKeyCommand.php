<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Shared\Command\Command;

use App\Module\Backup\Service\Scheduler;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix sftp hedefi için SSH anahtarı üretir/numaralandırır:
 * backup:key:init — public key'i uzak hesabın
 * ~/.ssh/authorized_keys dosyasına eklenir.
 */
class BackupDestinationInitKeyCommand extends Command
{
    private $planManager;

    public function __construct(Scheduler $planManager)
    {
        parent::__construct();
        $this->planManager = $planManager;
    }

    protected function configure(): void
    {
        $this->setName('backup:key:init');
        $this->setAliases(['backup:destination:init-key']);
        $this->setDescription('SFTP için SSH anahtarı oluşturur.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $publicKey = $this->planManager->ensureKey();

            if ($publicKey === '') {
                $output->writeln('<info>'.$this->message('SSH anahtarı zaten var.').'</info>');
                $output->writeln($this->message('Açık anahtar (/opt/panelix/.ssh/id_ed25519.pub):'));

                $catCommand = new \App\Shared\System\Command\CatFileCommand();
                $catCommand->setFile('/opt/panelix/.ssh/id_ed25519.pub');
                (new \App\Shared\System\CommandExecutor())->execute($catCommand, 10);
                $output->writeln((string)$catCommand->output());
            } else {
                $output->writeln('<info>'.$this->message('SSH anahtarı oluşturuldu. Bu açık anahtarı uzak hesaba ekleyin:').'</info>');
                $output->writeln(trim($publicKey));
            }

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
