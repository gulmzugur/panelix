<?php

declare(strict_types=1);

namespace App\Module\Account\Command;

use App\Module\Account\Entity\Account;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AccountAddCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('account:add');
        $this->setDescription('Hesap oluşturur ve UUID değerini gösterir.');
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('disk', null, InputOption::VALUE_OPTIONAL, 'Disk kotası (MB)');
        $this->addOption('bandwidth', null, InputOption::VALUE_OPTIONAL, 'Aylık trafik sınırı (MB)');
        $this->addOption('domains', null, InputOption::VALUE_OPTIONAL, 'En fazla alan adı sayısı');
        $this->addOption('mailboxes', null, InputOption::VALUE_OPTIONAL, 'En fazla posta kutusu sayısı');
        $this->addOption('databases', null, InputOption::VALUE_OPTIONAL, 'En fazla veritabanı sayısı');
        $this->addOption('containers', null, InputOption::VALUE_OPTIONAL, 'En fazla konteyner sayısı');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $name = trim($input->getOption('name'));
            if (mb_strlen($name) > 120) {
                throw new \InvalidArgumentException($this->message('Hesap adı en fazla 120 karakter olabilir.'));
            }

            $account = new Account();
            $account->setName($name);
            $account->setDiskQuotaBytes($this->quota($input, 'disk', 1048576));
            $account->setBandwidthLimitBytes($this->quota($input, 'bandwidth', 1048576));
            $account->setMaxDomains($this->quota($input, 'domains'));
            $account->setMaxMailboxes($this->quota($input, 'mailboxes'));
            $account->setMaxDatabases($this->quota($input, 'databases'));
            $account->setMaxContainers($this->quota($input, 'containers'));

            $this->entities->persist($account);
            $this->entities->flush();
            $output->writeln(sprintf('<info>'.$this->message('Hesap oluşturuldu. UUID %s').'</info>', $account->uuid()));

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }

    private function quota(InputInterface $input, string $name, int $scale = 1): ?int
    {
        if (!$input->hasParameterOption('--'.$name)) {
            return null;
        }

        $max = 1 === $scale ? 2147483647 : intdiv(PHP_INT_MAX, $scale);
        $value = filter_var($input->getOption($name), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $max],
        ]);
        if (false === $value) {
            throw new \InvalidArgumentException(sprintf($this->message('Geçersiz kota --%s'), $name));
        }

        return $value * $scale;
    }
}
