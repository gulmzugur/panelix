<?php

declare(strict_types=1);

namespace App\Module\Docker\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Docker\Entity\DockerComposeProject;
use App\Module\Docker\Entity\DockerContainer;
use App\Module\Docker\Service\Compose;
use App\Module\Docker\Service\Containers;
use App\Module\Docker\Service\Docker;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class DockerController extends AbstractController
{
    private const FAILURE = 'Docker işlemi tamamlanamadı. Ayarları ve servis durumunu kontrol edin.';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Docker $docker,
        private readonly Containers $containers,
        private readonly Compose $compose,
    ) {
    }

    public function index(Request $request, ModuleDirectory $directory, ?Account $owner = null): Response
    {
        if (null === $owner && $request->query->get('view') === 'directory') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Docker',
                'description' => 'Devam etmek için bir hesap seçin.',
                'management' => 'Docker sunucusu',
                'target' => 'panelix_account_docker',
                'accounts' => $directory->accounts(),
            ]);
        }

        $inventory = $this->docker->listContainers();
        $available = $inventory !== null;
        $live = array_column($inventory ?? [], null, 'id');
        if ($owner) {
            $containers = $this->entityManager->createQuery('SELECT c, d FROM '.DockerContainer::class.' c JOIN c.domain d WHERE d.account = :account ORDER BY c.name')
                ->setParameter('account', $owner)->getResult();
            $projects = $this->entityManager->createQuery('SELECT p, d FROM '.DockerComposeProject::class.' p JOIN p.domain d WHERE d.account = :account ORDER BY p.name')
                ->setParameter('account', $owner)->getResult();
            $states = [];
            $images = $networks = $volumes = [];
            $running = 0;
            foreach ($containers as $container) {
                $uuid = $container->uuid();
                $info = $live[$container->containerId()] ?? [];
                $states[$uuid] = $info['state'] ?? null;
                if ($states[$uuid] === 'running') {
                    ++$running;
                }
                $images[$container->image()][] = $container->name();
                foreach (['networks', 'volumes'] as $kind) {
                    foreach ($info[$kind] ?? [] as $name) {
                        if ($kind === 'networks') {
                            $networks[$name][] = $container->name();
                        } else {
                            $volumes[$name][] = $container->name();
                        }
                    }
                }
            }
            $section = $request->query->getString('section', 'overview');
            if (!in_array($section, ['overview', 'containers', 'images', 'compose', 'networks', 'volumes', 'logs'], true)) {
                throw $this->createNotFoundException();
            }

            return $this->render('web/Docker/account.html.twig', [
                'account' => $owner, 'dockerScope' => true, 'available' => $available,
                'version' => $available ? $this->docker->version() : null,
            ] + compact('section', 'containers', 'states', 'running', 'images', 'projects', 'networks', 'volumes'));
        }
        $containers = $this->entityManager->getRepository(DockerContainer::class)->findBy([], ['name' => 'ASC']);
        if ($available) {
            $this->containers->sync($containers, $live);
        }

        return $this->render('web/Docker/index.html.twig', [
            'available' => $available,
            'version' => $available ? $this->docker->version() : null,
            'containers' => $containers,
            'composeCount' => $this->entityManager->getRepository(DockerComposeProject::class)->count([]),
            'networks' => $available ? $this->docker->listNetworks() : [],
            'volumes' => $available ? $this->docker->listVolumes() : [],
            'images' => $available ? $this->docker->listImages() : [],
        ]);
    }

    public function newContainer(Request $request, ?Account $owner = null): Response
    {
        $site = $this->site($request, $owner);
        $input = $request->request;

        try {
            $this->containers->create([
                'name' => trim($input->getString('name')),
                'image' => trim($input->getString('image')),
                'ports' => Containers::pairs($input->getString('ports')),
                'volumes' => Containers::pairs($input->getString('volumes')),
                'env' => Containers::pairs($input->getString('env'), '='),
                'restart' => $input->getString('restartPolicy', 'no'),
                'command' => $input->getString('command'),
            ], $site, $this->getUser());

            $this->addFlash('success', 'Konteyner oluşturuldu.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->listing($owner);
    }

    public function container(string $container, ?Account $owner = null): Response
    {
        $instance = $this->resource(DockerContainer::class, $container, $owner);
        $inspect = $this->docker->inspectContainer($instance->containerId());
        $stats = $this->docker->containerStats($instance->containerId());

        return $this->render('web/Docker/container.html.twig', [
            'container' => $instance,
            'owner' => $owner,
            'inspect' => $inspect !== null ? ['state' => $inspect['State'] ?? null, 'networkSettings' => ($inspect['NetworkSettings'] ?? [])['Ports'] ?? null] : null,
            'stats' => $stats,
        ]);
    }

    public function containerAction(string $container, string $action, ?Account $owner = null): Response
    {
        $instance = $this->resource(DockerContainer::class, $container, $owner);

        try {
            $this->containers->action($instance, $action, $this->getUser());
            $this->addFlash('success', sprintf('Container %s: %s', $instance->name(), $action));
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->listing($owner);
    }

    public function deleteContainer(string $container, ?Account $owner = null): Response
    {
        $instance = $this->resource(DockerContainer::class, $container, $owner);

        try {
            $this->containers->delete($instance, $this->getUser());
            $this->addFlash('success', 'Konteyner silindi.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->listing($owner);
    }

    public function containerLogs(Request $request, string $container, ?Account $owner = null): Response
    {
        $instance = $this->resource(DockerContainer::class, $container, $owner);
        $tailLines = min(2000, max(10, (int)$request->query->get('tail', 200)));

        return $this->render('web/Docker/container_logs.html.twig', [
            'container' => $instance,
            'owner' => $owner,
            'tailLines' => $tailLines,
            'logs' => $this->docker->containerLogs($instance->containerId(), $tailLines),
        ]);
    }

    public function images(): Response
    {
        return $this->render('web/Docker/images.html.twig', [
            'images' => $this->docker->listImages(),
            'available' => $this->docker->available(),
        ]);
    }

    public function pullImage(Request $request): Response
    {
        $image = $request->request->getString('image');

        try {
            $this->docker->pullImage($image);
            EventQueue::addEvent(EventQueue::EVENT_DOCKER_IMAGE_ACTION, $this->getUser(), ['image' => $image, 'action' => 'pull']);
            $this->addFlash('success', 'İmaj indirildi.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute('panelix_docker_images');
    }

    public function deleteImage(string $image): Response
    {

        try {
            $this->docker->deleteImage($image);
            EventQueue::addEvent(EventQueue::EVENT_DOCKER_IMAGE_ACTION, $this->getUser(), ['image' => $image, 'action' => 'delete']);
            $this->addFlash('success', 'İmaj silindi.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute('panelix_docker_images');
    }

    public function compose(): Response
    {
        return $this->render('web/Docker/compose.html.twig', [
            'projects' => $this->entityManager->getRepository(DockerComposeProject::class)->findAll(),
            'available' => $this->docker->available(),
        ]);
    }

    /**
     * Ağlar — liste ve inceleme; bu sürümde
     * temel hedef listeleme, sistem ağları ayrı etiketlenir.
     */
    public function networks(): Response
    {
        $networks = $this->docker->listNetworks();

        // Sistem ağları (bridge/host/none) ayrı etiketlenir
        foreach ($networks as &$network) {
            $network['system'] = in_array($network['name'] ?? '', ['bridge', 'host', 'none'], true);
        }

        unset($network);

        return $this->render('web/Docker/networks.html.twig', [
            'available' => $this->docker->available(),
            'networks' => $networks,
        ]);
    }

    /**
     * Volume'lar — kalıcı veri taşıdıkları
     * için silme/prune bu ekranda sunulmaz; listeleme ve kullanım bilgisi.
     */
    public function volumes(): Response
    {
        return $this->render('web/Docker/volumes.html.twig', [
            'available' => $this->docker->available(),
            'volumes' => $this->docker->listVolumes(),
        ]);
    }

    public function newCompose(Request $request, ?Account $owner = null): Response
    {
        $site = $this->site($request, $owner);

        try {
            $this->compose->create(
                $request->request->getString('name'),
                $request->request->getString('content'),
                $site,
                $this->getUser(),
            );
            $this->addFlash('success', 'Compose projesi oluşturuldu.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->listing($owner, 'compose');
    }

    public function deleteCompose(string $project, ?Account $owner = null): Response
    {
        $compose = $this->resource(DockerComposeProject::class, $project, $owner);

        try {
            $this->compose->delete($compose, $this->getUser());
            $this->addFlash('success', 'Compose projesi silindi.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->listing($owner, 'compose');
    }

    public function composeAction(string $project, string $action, ?Account $owner = null): Response
    {
        $compose = $this->resource(DockerComposeProject::class, $project, $owner);

        try {
            $this->compose->action($compose, 'up' === $action ? 'up -d' : $action, $this->getUser());
            $this->addFlash('success', sprintf('Compose %s: %s', $compose->name(), $action));
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->listing($owner, 'compose');
    }

    private function listing(?Account $owner, string $section = 'containers'): Response
    {
        if ($owner) {
            return $this->redirectToRoute('panelix_account_docker', ['account' => $owner->uuid(), 'section' => $section]);
        }

        return $this->redirectToRoute('compose' === $section ? 'panelix_docker_compose' : 'panelix_docker');
    }

    private function site(Request $request, ?Account $owner): ?Domain
    {
        $uuid = $request->request->getString('domain');
        if ($request->request->has('domainId')) {
            throw $this->createNotFoundException();
        }
        if (null === $owner && '' === $uuid) {
            return null;
        }

        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            throw $this->createNotFoundException();
        }

        $criteria = ['uuid' => $uuid];
        if (null !== $owner) {
            $criteria['account'] = $owner;
        }

        return $this->entityManager->getRepository(Domain::class)->findOneBy($criteria)
            ?? throw $this->createNotFoundException();
    }

    /**
     * @template T of DockerContainer|DockerComposeProject
     * @param class-string<T> $type
     * @return T
     */
    private function resource(string $type, string $uuid, ?Account $owner): DockerContainer|DockerComposeProject
    {
        $query = $this->entityManager->getRepository($type)->createQueryBuilder('resource')
            ->where('resource.uuid = :uuid')
            ->setParameter('uuid', Uuid::parse($uuid) ?? throw $this->createNotFoundException());
        if ($owner) {
            $query->join('resource.domain', 'site')->andWhere('site.account = :owner')->setParameter('owner', $owner);
        }

        return $query->getQuery()->getOneOrNullResult() ?? throw $this->createNotFoundException();
    }
}
