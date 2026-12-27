<?php

declare(strict_types=1);

namespace App\Module\FileManager\Controller\Web;

use App\Module\FileManager\Service\Files;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class FileManagerController extends AbstractController
{
    public function __construct(private readonly Files $files, private readonly TranslatorInterface $translator)
    {
    }

    private function record(Domain $site, string $event, array $data): void
    {
        EventQueue::addEvent($event, $this->getUser(), [
            'account' => $site->account()->uuid(),
            'uuid' => $site->uuid(),
            'domainName' => $site->getDomainName(),
        ] + $data, meta: [
            'target' => ['type' => 'domain', 'id' => $site->id(), 'label' => $site->getDomainName()],
        ]);
    }

    private function path(Domain $site, InputBag $input, string $key = 'path'): string
    {
        $path = $input->getString($key, 'directory' === $key ? '/' : '');
        if ('' === $path) {
            throw new BadRequestHttpException('Dosya yolu eksik.');
        }

        try {
            return $this->files->resolve($site, $path);
        } catch (\InvalidArgumentException $error) {
            throw new BadRequestHttpException('Geçersiz dosya yolu.', $error);
        }
    }

    public function index(Request $request, Domain $site): Response
    {
        $path = $this->path($site, $request->query, 'directory');
        $available = true;
        try {
            $entries = $this->sortedEntries($site, $path);
        } catch (\InvalidArgumentException | \RuntimeException $exception) {
            if ($path !== rtrim($site->userHome(), '/')) {
                throw $this->createNotFoundException('Dizin açılamadı.', $exception);
            }
            $available = false;
            $entries = [];
        }

        return $this->render('web/Domain/files.html.twig', [
            'directory' => $path,
            'parent' => dirname($path),
            'entries' => $entries,
            'storageAvailable' => $available,
            'domain' => $site,
            'home' => $site->userHome(),
        ]);
    }

    public function create(Request $request, Domain $site): Response
    {
        $directory = $this->path($site, $request->request, 'directory');
        $name = trim($request->request->getString('name'));
        if (!in_array($name, ['', '.', '..'], true) && $name === basename($name) && !str_contains($name, "\0")) {
            try {
                $path = $directory.'/'.$name;
                $folder = $request->request->getBoolean('folder');
                if ($folder) {
                    $this->files->mkdir($site, $path);
                } else {
                    $this->files->create($site, $path);
                }
                $this->record($site, EventQueue::EVENT_FILE_MANAGER_CREATE, ['path' => $path, 'folder' => $folder]);
                $this->addFlash('success', $name.' oluşturuldu');
            } catch (\Exception) {
                $this->addFlash('danger', 'Bu ad kullanılıyor veya klasöre yazılamıyor.');
            }
        } else {
            $this->addFlash('danger', 'Geçersiz ad.');
        }

        return $this->redirectToRoute('panelix_domain_file_manager', ['account' => $site->account()->uuid(), 'domain' => $site->getDomainName(), 'directory' => $directory]);
    }

    private function sortedEntries(Domain $domain, string $directory): array
    {
        $entries = $this->files->list($domain, $directory);
        usort($entries, static fn ($a, $b) => ($b['isDirectory'] <=> $a['isDirectory']) ?: strnatcasecmp($a['name'], $b['name']));

        return $entries;
    }

    public function tree(Request $request, Domain $site): Response
    {
        $directory = $this->path($site, $request->query, 'directory');

        return new JsonResponse([
            'directory' => $directory,
            'entries' => $this->sortedEntries($site, $directory),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function content(Request $request, Domain $site): Response
    {
        $path = $this->path($site, $request->query);

        $entry = $this->files->stat($site, $path);

        if ($entry === null) {
            return new JsonResponse(['error' => $this->translator->trans('Dosya bulunamadı.')], 404);
        }

        if (($entry['isSymlink'] ?? false) || !($entry['isFile'] ?? true) && !$entry['isDirectory']) {
            return new JsonResponse(['error' => $this->translator->trans('Yalnızca normal dosyalar açılabilir.')], 415);
        }
        if ($entry['isDirectory']) {
            return new JsonResponse(['isDirectory' => true, 'entries' => $this->sortedEntries($site, $path)], headers: ['Cache-Control' => 'private, no-store']);
        }

        try {
            $text = $this->files->read($site, $path);
        } catch (\LengthException) {
            return new JsonResponse(['error' => $this->translator->trans('Dosya ikili, UTF-8 değil veya 2 MB sınırını aşıyor.')], 415);
        }

        return new JsonResponse([
            'path' => $path,
            'content' => $text,
            'revision' => hash('sha256', $text),
            'permissions' => $entry['permissions'],
            'owner' => $entry['owner'],
            'group' => $entry['group'],
            'size' => $entry['size'],
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function save(Request $request, Domain $site): Response
    {
        $path = $this->path($site, $request->request);
        if (!$request->request->has('content')) {
            return new JsonResponse(['error' => $this->translator->trans('Dosya içeriği eksik.')], 422);
        }
        $content = $request->request->getString('content');

        $revision = $request->request->getString('revision');
        if (!preg_match('/^[a-f0-9]{64}$/D', $revision)) {
            return new JsonResponse(['error' => $this->translator->trans('Dosya sürümü eksik.')], 428);
        }
        try {
            $this->files->save($site, $path, $content, $revision);
        } catch (\UnexpectedValueException) {
            return new JsonResponse(['error' => $this->translator->trans('Dosya başka bir işlemle değişti.')], 409);
        } catch (\LengthException) {
            return new JsonResponse(['error' => $this->translator->trans('Geçersiz metin veya dosya boyutu.')], 422);
        }

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_SAVE, ['path' => $path]);

        return new JsonResponse(['success' => true]);
    }

    public function upload(Request $request, Domain $site): Response
    {
        $directory = $this->path($site, $request->request, 'directory');
        $file = $request->files->get('file');

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return new JsonResponse(['error' => $this->translator->trans('Dosya yüklenmedi.')], 400);
        }

        $name = basename($file->getClientOriginalName());
        if (in_array($name, ['', '.', '..'], true)) {
            return new JsonResponse(['error' => $this->translator->trans('Geçersiz dosya adı.')], 400);
        }
        $path = $directory.'/'.$name;
        $this->files->create($site, $path, $file);

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_UPLOAD, ['path' => $path]);

        return new JsonResponse(['success' => true]);
    }

    public function download(Request $request, Domain $site): Response
    {
        $path = $this->path($site, $request->query);

        $entry = $this->files->stat($site, $path);
        if (!$entry || !$entry['isFile'] || ($entry['isSymlink'] ?? false)) {
            throw $this->createNotFoundException();
        }
        $response = new StreamedResponse(fn () => $this->files->stream($site, $path));
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('Content-Length', (string) $entry['size']);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', basename($path), 'download'));

        return $response;
    }

    public function copy(Request $request, Domain $site): Response
    {
        $source = $this->path($site, $request->request, 'source');
        $destination = $this->path($site, $request->request, 'destination');

        $this->files->copy($site, $source, $destination);

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_COPY, ['source' => $source, 'destination' => $destination]);

        return new JsonResponse(['success' => true]);
    }

    public function rename(Request $request, Domain $site): Response
    {
        $source = $this->path($site, $request->request, 'source');
        $destination = $this->path($site, $request->request, 'destination');

        $this->files->rename($site, $source, $destination);

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_RENAME, ['source' => $source, 'destination' => $destination]);

        return new JsonResponse(['success' => true]);
    }

    public function delete(Request $request, Domain $site): Response
    {
        $path = $this->path($site, $request->request);
        $isDirectory = $request->request->getBoolean('isDirectory', false);

        if ($path === $site->userHome()) {
            return new JsonResponse(['error' => $this->translator->trans('Site ana dizini silinemez.')], 422);
        }
        $this->files->delete($site, $path, $isDirectory);

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_DELETE, ['path' => $path]);

        return new JsonResponse(['success' => true]);
    }

    public function permissions(Request $request, Domain $site): Response
    {
        if (!$request->isMethod('POST')) {
            $path = $this->path($site, $request->query);
            $entry = $this->files->stat($site, $path);

            if ($entry === null) {
                return new JsonResponse(['error' => $this->translator->trans('Dosya bulunamadı.')], 404);
            }

            return new JsonResponse($entry, headers: ['Cache-Control' => 'private, no-store']);
        }

        $path = $this->path($site, $request->request);
        $permissions = $request->request->getString('permissions');
        $user = $request->request->getString('user');
        $recursive = $request->request->getBoolean('recursive', false);

        if ('' === $permissions && '' === $user) {
            return new JsonResponse(['error' => $this->translator->trans('İzin veya sahip belirtilmelidir.')], 422);
        }
        if ('' !== $permissions && !preg_match('/^0?[0-7]{3}$/D', $permissions)) {
            return new JsonResponse(['error' => $this->translator->trans('Geçersiz dosya izni.')], 422);
        }
        if ($user !== '' && $user !== $site->user()) {
            return new JsonResponse(['error' => $this->translator->trans('Sahip bu siteye ait olmalıdır.')], 422);
        }
        if ($permissions !== '') {
            $this->files->chmod($site, $path, $permissions);
        }

        if ($user !== '') {
            $this->files->chown($site, $path, $user, $recursive);
        }

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_PERMISSIONS, [
            'path' => $path,
            'permissions' => $permissions,
            'owner' => $user,
            'recursive' => $recursive && $user !== '',
        ]);

        return new JsonResponse(['success' => true]);
    }

    public function archive(Request $request, Domain $site): Response
    {
        $input = $request->request;
        if ($input->has('paths')) {
            $target = $this->path($site, $input, 'target');
            $this->files->zipSelection($site, $input->all('paths'), $target);
            $data = ['archive' => $target];
        } else {
            $source = $this->path($site, $input, 'source');
            if ($input->has('extractZip')) {
                $this->files->extractZip($site, $source, $input->getString('extractZip'));
                $data = ['extract' => $source];
            } elseif ($input->getBoolean('extract')) {
                $destination = $input->has('destination') ? $this->path($site, $input, 'destination') : dirname($source);
                $this->files->extract($site, $source, $destination);
                $data = ['extract' => $source];
            } else {
                $target = $input->getString('target') ?: $source.'.tar.gz';
                $data = ['source' => $source, 'archive' => $this->files->archive($site, $source, $target)];
            }
        }

        $this->record($site, EventQueue::EVENT_FILE_MANAGER_ARCHIVE, $data);

        return new JsonResponse(['success' => true]);
    }
}
