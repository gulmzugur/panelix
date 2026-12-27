<?php

declare(strict_types=1);

namespace App\Module\Deploy\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\Git\Deployer;
use App\Module\Site\Entity\Domain;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class DeployRunCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Deployer $deployer,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('deploy:run');
        $this->setDescription('Uygulamayı dağıtır.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
        $this->addOption('commit', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('release', null, InputOption::VALUE_OPTIONAL);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $name = mb_strtolower(trim($input->getOption('domain')));
            $domain = $input->hasParameterOption('--account')
                ? $this->accounts->site((string) $input->getOption('account'), $name)
                : $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $name]);
            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $commit = $input->getOption('commit');
            $tag = $input->getOption('release');
            if (($input->hasParameterOption('--commit') && ($commit === null || $commit === ''))
                || ($input->hasParameterOption('--release') && ($tag === null || $tag === ''))
                || ($commit !== null && $tag !== null)) {
                throw new \InvalidArgumentException($this->message('Commit veya sürüm belirtin.'));
            }

            $deployment = $this->deployer->deploy($domain, 'manual', $commit, $tag);

            $output->writeln(sprintf('<info>'.$this->message('Dağıtım %s: %s').'</info>', $deployment->uuid(), $deployment->status()));

            if ($deployment->log()) {
                $output->writeln($deployment->log(), OutputInterface::OUTPUT_RAW);
            }

            return $deployment->status() === Deployment::STATUS_SUCCESSFUL ? self::SUCCESS : self::FAILURE;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}