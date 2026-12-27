<?php

declare(strict_types=1);

namespace App\Module\Docker\Service;

use App\Module\Docker\Entity\DockerComposeProject;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Docker compose proje akışı.
 *
 * Her proje /opt/panelix/compose/<name>/docker-compose.yml altında yaşar;
 * up/down/restart/pull aksiyonları Docker::compose() üzerinden çalışır.
 */
final class Compose
{
    private const DIRECTORY = '/opt/panelix/compose';

    private const NAME = '/^[a-z0-9][a-z0-9_-]{0,63}$/D';
    private const ACTIONS = ['up -d', 'down', 'restart', 'pull'];

    public function __construct(
        private readonly Docker $docker,
        private readonly CommandExecutor $executor,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Compose projesi oluşturur: dizin + docker-compose.yml yazılır ve doğrulanır.
     */
    public function create(string $name, string $content, ?Domain $site = null, ?UserInterface $actor = null): DockerComposeProject
    {
        $name = strtolower(trim($name));
        if (!preg_match(self::NAME, $name) || trim($content) === '') {
            throw new \InvalidArgumentException('Invalid Compose name or configuration.');
        }

        $repository = $this->entityManager->getRepository(DockerComposeProject::class);

        if ($repository->findOneBy(['name' => $name]) !== null) {
            throw new \InvalidArgumentException(sprintf('Compose project "%s" already exists', $name));
        }

        $directory = sprintf('%s/%s', self::DIRECTORY, $name);
        $composeFile = sprintf('%s/docker-compose.yml', $directory);

        $mkdirCommand = new CreateDirectoryCommand();
        $mkdirCommand->setDirectory($directory);
        $this->executor->execute($mkdirCommand, 10);

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile($composeFile);
        $writeFileCommand->setContent($content);
        $this->executor->execute($writeFileCommand, 20);

        if (!$this->docker->validateCompose($composeFile)) {
            $this->remove($composeFile);

            throw new \InvalidArgumentException('Invalid docker-compose.yml content');
        }

        $project = new DockerComposeProject();
        $project->setName($name);
        $project->setComposeFile($composeFile);
        $project->setContent($content);

        $project->setDomain($site);

        $this->entityManager->persist($project);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_DOCKER_COMPOSE_CREATE, $actor, ['uuid' => $project->uuid(), 'name' => $name], meta: ['actor' => $actor ?? 'system']);

        return $project;
    }

    public function action(DockerComposeProject $project, string $action, ?UserInterface $actor = null): string
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException(sprintf('Invalid compose action "%s"', $action));
        }

        $output = $this->docker->compose($project->composeFile(), $action, $project->name());

        $project->setStatus(sprintf('%s: %s', $action, date('Y-m-d H:i:s')));
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_DOCKER_COMPOSE_ACTION, $actor, ['uuid' => $project->uuid(), 'name' => $project->name(), 'action' => $action], meta: ['actor' => $actor ?? 'system']);

        return $output;
    }

    public function delete(DockerComposeProject $project, ?UserInterface $actor = null): void
    {
        $this->docker->compose($project->composeFile(), 'down', $project->name());

        $file = self::DIRECTORY.'/'.$project->name().'/docker-compose.yml';
        if ($project->composeFile() === $file && preg_match(self::NAME, $project->name())) {
            $this->remove($file);
        }

        $this->entityManager->remove($project);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_DOCKER_COMPOSE_DELETE, $actor, ['uuid' => $project->uuid(), 'name' => $project->name()], meta: ['actor' => $actor ?? 'system']);
    }

    private function remove(string $file): void
    {
        $command = new DeleteFileCommand();
        $command->setFile($file);
        $this->executor->execute($command, 10);
    }
}
