<?php

declare(strict_types=1);

namespace App\Module\Docker\Command;

use App\Module\Docker\Entity\DockerContainer;
use App\Module\Docker\Service\Containers;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'docker:container:delete', description: 'Docker konteynerini siler.')]
final class DeleteCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Containers $containers,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $container = $this->entityManager
                ->getRepository(DockerContainer::class)
                ->findOneBy(['name' => (string) $input->getOption('name')]);

            if ($container === null) {
                throw new \RuntimeException('Konteyner bulunamadı');
            }

            $this->containers->delete($container);

            $output->writeln(sprintf('<info>'.$this->message('Konteyner silindi: %s').'</info>', $container->name()));
        } catch (\InvalidArgumentException $error) {
            return $this->writeErrorAndExit($output, $error);
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Docker işlemi başarısız. Servisi ve kaynağı kontrol edin.').'</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}