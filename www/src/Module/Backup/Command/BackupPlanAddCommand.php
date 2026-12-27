<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupTarget;
use App\Module\Backup\Service\CronExpressionMatcher;
use App\Module\Backup\Service\Plans;
use App\Module\Site\Entity\Domain;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix backup planı oluşturma:
 * backup:plan:add --name='nightly' --minute='30' --hour='2' [--day='*'] ...
 *   --destination='local|sftp' [--local --remote]
 *   [--domain | --account] [--host --port --user --path]
 */
final class BackupPlanAddCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Accounts $accounts,
        private readonly Plans $plans,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('backup:plan:add');
        $this->setDescription('Yedekleme planı oluşturur.');
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('enabled', null, InputOption::VALUE_OPTIONAL, 'Plan etkin (1 veya 0)', '1');
        $this->addOption('minute', null, InputOption::VALUE_OPTIONAL, 'Dakika', '30');
        $this->addOption('hour', null, InputOption::VALUE_OPTIONAL, 'Saat', '2');
        $this->addOption('day', null, InputOption::VALUE_OPTIONAL, 'Ayın günü', '*');
        $this->addOption('month', null, InputOption::VALUE_OPTIONAL, 'Ay', '*');
        $this->addOption('weekday', null, InputOption::VALUE_OPTIONAL, 'Haftanın günü', '*');
        $this->addOption('destination', null, InputOption::VALUE_OPTIONAL, 'local|sftp|s3', 'local');
        $this->addOption('local', null, InputOption::VALUE_OPTIONAL, 'Alan adı başına saklanacak yerel yedek (0=sınırsız)', '3');
        $this->addOption('remote', null, InputOption::VALUE_OPTIONAL, 'Alan adı başına saklanacak uzak yedek (0=sınırsız)', '3');
        $this->addOption('domain', null, InputOption::VALUE_OPTIONAL, 'Kapsam: tek alan adı');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
        $this->addOption('host', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('port', null, InputOption::VALUE_OPTIONAL, 'SFTP portu', '22');
        $this->addOption('user', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('endpoint', null, InputOption::VALUE_OPTIONAL, "S3 endpoint (örn. https://s3.eu-central-1.amazonaws.com)");
        $this->addOption('bucket', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('region', null, InputOption::VALUE_OPTIONAL, 'S3 bölgesi', 'us-east-1');
        $this->addOption('key-id', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('secret', null, InputOption::VALUE_OPTIONAL, 'Gizli anahtar (şifreli saklanır)');
        $this->addOption('prefix', null, InputOption::VALUE_OPTIONAL, 'İsteğe bağlı nesne anahtarı öneki');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $name = trim((string)$input->getOption('name'));

            if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/', $name) !== 1) {
                throw new \InvalidArgumentException($this->message('Geçersiz plan adı (izin verilen: a-z 0-9 . _ -).'));
            }

            $repository = $this->entityManager->getRepository(BackupPlan::class);

            if ($repository->findOneBy(['name' => $name]) !== null) {
                throw new \RuntimeException('Plan adı zaten var');
            }

            $destination = mb_strtolower(trim((string)$input->getOption('destination')));

            if (!in_array($destination, [BackupPlan::DESTINATION_LOCAL, BackupPlan::DESTINATION_SFTP, BackupPlan::DESTINATION_S3], true)) {
                throw new \InvalidArgumentException('Hedef \'local\', \'sftp\' veya \'s3\' olmalı.');
            }

            $plan = new BackupPlan();
            $plan->setName($name);
            $plan->setEnabled((string)$input->getOption('enabled') === '1');
            $plan->setMinute((string)$input->getOption('minute'));
            $plan->setHour((string)$input->getOption('hour'));
            $plan->setDayOfMonth((string)$input->getOption('day'));
            $plan->setMonth((string)$input->getOption('month'));
            $plan->setDayOfWeek((string)$input->getOption('weekday'));
            $plan->setKeepLocal(max(0, (int)$input->getOption('local')));
            $plan->setKeepRemote(max(0, (int)$input->getOption('remote')));

            // --- Scope ---
            $domainName = $input->getOption('domain');
            $scoped = $input->hasParameterOption('--account');
            if ($scoped && $input->hasParameterOption('--domain')) {
                throw new \InvalidArgumentException($this->message('Hesap ve alan adı birlikte seçilemez.'));
            }

            if ($input->hasParameterOption('--domain')) {
                $site = $this->entityManager->getRepository(Domain::class)
                    ->findOneBy(['domainName' => mb_strtolower(trim((string) $domainName))])
                    ?? throw new \RuntimeException('Alan adı bulunamadı');
                $plan->select($site);
            } elseif ($scoped) {
                $plan->select($this->accounts->get((string) $input->getOption('account')));
            }

            $target = match ($destination) {
                BackupPlan::DESTINATION_SFTP => BackupTarget::sftp(
                    $name,
                    trim((string) $input->getOption('host')),
                    (int) filter_var($input->getOption('port'), FILTER_VALIDATE_INT),
                    trim((string) $input->getOption('user')),
                    (string) $input->getOption('path'),
                ),
                BackupPlan::DESTINATION_S3 => BackupTarget::s3(
                    $name,
                    trim((string) $input->getOption('endpoint')),
                    trim((string) $input->getOption('bucket')),
                    trim((string) $input->getOption('region')),
                    trim((string) $input->getOption('key-id')),
                    (string) $input->getOption('secret'),
                    (string) $input->getOption('prefix'),
                ),
                default => null,
            };

            // Schedule alanları geçerli cron sözdizimi mi — matcher'a karşı test
            $matcher = new CronExpressionMatcher();

            if (!$matcher->matches($plan->schedule(), new \DateTimeImmutable('now'))) {
                // geçerli sözdizimi ama şu ana eşleşmiyor olabilir — sözdizimi kontrolü yeterli;
                // hatalı alanlar "*" gibi ele düşer, bu yüzden ayrı alan testi yapılır
                foreach ($plan->schedule() as $field => $value) {
                    if (!$this->isFieldSyntaxValid($value)) {
                        throw new \InvalidArgumentException(sprintf($this->message('"%s" alanında geçersiz cron ifadesi: %s'), $field, $value));
                    }
                }
            }

            if ($target !== null) {
                $plan->setTarget($this->plans->register($target));
            }
            $this->entityManager->persist($plan);
            $this->entityManager->flush();

            $output->writeln(sprintf('<info>'.$this->message('Yedekleme planı eklendi: %s (UUID %s)').'</info>', $plan->name(), $plan->uuid()));

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }

    private function isFieldSyntaxValid(string $field): bool
    {
        return preg_match('/^\*+(\*\/\d+)?$/', $field) === 1
            || preg_match('/^[0-9]+([\/-][0-9]+)?([,][0-9]+([\/-][0-9]+)?)*$/', $field) === 1
            || preg_match('/^\*\/[0-9]+$/', $field) === 1;
    }
}
