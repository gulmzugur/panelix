<?php

declare(strict_types=1);

namespace App\Module\Docker\Service;

use App\Module\Docker\Entity\DockerContainer;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class Containers
{
    public function __construct(
        private readonly Docker $docker,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array{name: string, image: string, ports?: array, volumes?: array,
     *     env?: array, restart?: ?string, command?: ?string} $options
     */
    public function create(array $options, ?Domain $site = null, ?UserInterface $actor = null): DockerContainer
    {
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D', $options['name'])) {
            throw new \InvalidArgumentException('Invalid container name.');
        }
        if ('' === trim($options['image']) || strlen($options['image']) > 255) {
            throw new \InvalidArgumentException('Invalid image name.');
        }
        $restart = $options['restart'] ?? DockerContainer::RESTART_NO;
        if (!in_array($restart, [DockerContainer::RESTART_NO, DockerContainer::RESTART_ALWAYS, DockerContainer::RESTART_UNLESS_STOPPED], true)) {
            throw new \InvalidArgumentException('Invalid restart policy.');
        }

        $repository = $this->entityManager->getRepository(DockerContainer::class);

        if ($repository->findOneBy(['name' => $options['name']]) !== null) {
            throw new \InvalidArgumentException(sprintf('Container "%s" already exists', $options['name']));
        }

        if (!$this->docker->available()) {
            throw new \RuntimeException('Docker is not available on this server');
        }

        $containerId = $this->docker->createContainer([
            'name' => $options['name'],
            'image' => $options['image'],
            'ports' => $options['ports'] ?? [],
            'volumes' => $options['volumes'] ?? [],
            'env' => $options['env'] ?? [],
            'restart' => $restart,
            'command' => $options['command'] ?? null,
        ]);

        $container = new DockerContainer($containerId);
        try {
            $container->setName($options['name']);
            $container->setImage($options['image']);
            $container->setPorts($this->serializePairs($options['ports'] ?? []));
            $container->setEnv($this->serializePairs($options['env'] ?? [], '='));
            $container->setVolumes($this->serializePairs($options['volumes'] ?? []));
            $container->setRestartPolicy($restart);

            $container->setDomain($site);

            $this->entityManager->persist($container);
            $this->entityManager->flush();
        } catch (\Throwable $failure) {
            // Compensate only for the engine ID returned by this creation.
            try {
                $this->docker->deleteContainer($containerId);
            } catch (\RuntimeException) {
                throw new \RuntimeException('Container registration and cleanup failed for '.$containerId, 0, $failure);
            }

            throw $failure;
        }

        EventQueue::addEvent(EventQueue::EVENT_DOCKER_CONTAINER_CREATE, $actor, ['uuid' => $container->uuid(), 'name' => $options['name'], 'image' => $options['image']], meta: ['actor' => $actor ?? 'system']);

        return $container;
    }

    public function action(DockerContainer $container, string $action, ?UserInterface $actor = null): void
    {
        $this->docker->containerAction($container->containerId(), $action);

        EventQueue::addEvent(EventQueue::EVENT_DOCKER_CONTAINER_ACTION, $actor, ['uuid' => $container->uuid(), 'name' => $container->name(), 'action' => $action], meta: ['actor' => $actor ?? 'system']);
    }

    public function delete(DockerContainer $container, ?UserInterface $actor = null): void
    {
        $this->docker->deleteContainer($container->containerId(), true);

        $this->entityManager->remove($container);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_DOCKER_CONTAINER_DELETE, $actor, ['uuid' => $container->uuid(), 'name' => $container->name()], meta: ['actor' => $actor ?? 'system']);
    }

    public function sync(array $containers, array $live): void
    {
        $changed = false;
        foreach ($containers as $container) {
            $state = $live[$container->containerId()]['state'] ?? 'missing';
            if ($state !== $container->status()) {
                $container->setStatus($state);
                $changed = true;
            }
        }
        if ($changed) {
            $this->entityManager->flush();
        }
    }

    public static function pairs(string $text, string $separator = ':'): array
    {
        $pairs = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$key, $value] = array_pad(explode($separator, trim($line), 2), 2, null);
            $key = trim($key);
            if ($key === '' || $value === null || isset($pairs[$key])) {
                throw new \InvalidArgumentException('Invalid or duplicate mapping.');
            }
            if ($separator === '=' && !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $key)) {
                throw new \InvalidArgumentException('Invalid environment variable name.');
            }
            if ($separator === ':' && trim($value) === '') {
                throw new \InvalidArgumentException('Empty mapping.');
            }
            $pairs[$key] = $value;
        }

        return $pairs;
    }

    private function serializePairs(array $pairs, string $separator = ':'): string
    {
        $lines = [];

        foreach ($pairs as $key => $value) {
            $lines[] = $key.$separator.$value;
        }

        return implode("\n", $lines);
    }
}