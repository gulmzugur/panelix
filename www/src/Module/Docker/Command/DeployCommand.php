<?php

declare(strict_types=1);

namespace App\Module\Docker\Command;

use App\Module\Docker\Entity\DockerComposeProject;
use App\Module\Docker\Service\Compose;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'docker:compose:deploy', description: 'Compose projesini yönetir.')]
final class DeployCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Compose $compose,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('action', null, InputOption::VALUE_REQUIRED, 'up -d|down|restart|pull', 'up -d');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $project = $this->entityManager
                ->getRepository(DockerComposeProject::class)
                ->findOneBy(['name' => (string) $input->getOption('name')]);

            if ($project === null) {
                throw new \RuntimeException('Compose projesi bulunamadı');
            }

            $projectOutput = $this->compose->action($project, (string) $input->getOption('action'));

            $output->writeln('<info>'.$this->message('Compose işlemi tamamlandı').'</info>');

            if (trim($projectOutput) !== '') {
                $output->writeln($projectOutput, OutputInterface::OUTPUT_RAW);
            }
        } catch (\InvalidArgumentException $error) {
            return $this->writeErrorAndExit($output, $error);
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Docker işlemi başarısız. Servisi ve kaynağı kontrol edin.').'</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}