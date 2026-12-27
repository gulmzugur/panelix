<?php

declare(strict_types=1);

namespace App\Module\Docker\Command;

use App\Module\Docker\Service\Containers;
use App\Module\Site\Entity\Domain;
use App\Shared\Command\Command;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'docker:container:create', description: 'Docker konteyneri oluşturur.')]
final class CreateCommand extends Command
{
    public function __construct(
        private readonly Containers $containers,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('image', null, InputOption::VALUE_REQUIRED);
        $this->addOption('ports', null, InputOption::VALUE_REQUIRED, 'Virgülle ayrılmış host:container listesi');
        $this->addOption('volumes', null, InputOption::VALUE_REQUIRED, 'Virgülle ayrılmış host:container listesi');
        $this->addOption('container-env', null, InputOption::VALUE_REQUIRED, 'Virgülle ayrılmış KEY=value listesi');
        $this->addOption('restart', null, InputOption::VALUE_REQUIRED, 'no|always|unless-stopped', 'no');
        $this->addOption('command', null, InputOption::VALUE_REQUIRED);
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Site UUID (v4)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if (trim((string) $input->getOption('name')) === '' || trim((string) $input->getOption('image')) === '') {
                throw new \InvalidArgumentException($this->message('--name ve --image seçeneklerini girin.'));
            }
            $site = null;
            if ($input->hasParameterOption('--domain')) {
                $uuid = Uuid::parse((string) $input->getOption('domain'));
                if ($uuid === null) {
                    throw new \InvalidArgumentException($this->message('--domain için site UUID değeri gerekli.'));
                }
                $site = $this->entityManager->getRepository(Domain::class)->findOneBy(['uuid' => $uuid])
                    ?? throw new \InvalidArgumentException($this->message('Site bulunamadı.'));
            }

            $container = $this->containers->create([
                'name' => (string) $input->getOption('name'),
                'image' => (string) $input->getOption('image'),
                'ports' => Containers::pairs(str_replace(',', "\n", (string) $input->getOption('ports'))),
                'volumes' => Containers::pairs(str_replace(',', "\n", (string) $input->getOption('volumes'))),
                'env' => Containers::pairs(str_replace(',', "\n", (string) $input->getOption('container-env')), '='),
                'restart' => (string) $input->getOption('restart'),
                'command' => $input->getOption('command'),
            ], $site);

            $output->writeln(sprintf('<info>'.$this->message('Konteyner oluşturuldu: %s (%s)').'</info>', $container->name(), $container->uuid()));
        } catch (\InvalidArgumentException $error) {
            return $this->writeErrorAndExit($output, $error);
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Docker işlemi başarısız. Servisi ve kaynağı kontrol edin.').'</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}