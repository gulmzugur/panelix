<?php

declare(strict_types=1);

namespace App\Module\WebServer\Service;

use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Entity\VhostTemplate;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final class Templates
{
    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    public function find(string $name): ?VhostTemplate
    {
        return $this->entities->getRepository(VhostTemplate::class)->findOneBy(['name' => trim($name)]);
    }

    public function get(?string $name, ?string $uuid): VhostTemplate
    {
        if (($name === null) === ($uuid === null)) {
            throw new \InvalidArgumentException('Yalnızca --name veya --uuid seçeneklerinden birini belirtin.');
        }

        if ($uuid !== null) {
            $uuid = Uuid::parse($uuid);
            if ($uuid === null) {
                throw new \InvalidArgumentException('Şablon UUID değeri geçersiz.');
            }
            $template = $this->entities->getRepository(VhostTemplate::class)->findOneBy(['uuid' => $uuid]);
        } else {
            $template = $this->find($name);
        }

        return $template ?? throw new \RuntimeException('Şablon bulunamadı.');
    }

    /** @return list<VhostTemplate> */
    public function all(): array
    {
        return $this->entities->getRepository(VhostTemplate::class)->findBy([], ['name' => 'ASC']);
    }

    public function add(string $name, string $type, string $path): VhostTemplate
    {
        $template = $this->read($name, $type, $path);
        $this->entities->persist($template);
        $this->entities->flush();

        return $template;
    }

    /** @return list<VhostTemplate> */
    public function import(string $directory): array
    {
        if (!is_dir($directory) || !is_readable($directory)) {
            throw new \InvalidArgumentException('Şablon dizini okunamıyor.');
        }

        $templates = [];
        foreach (new \DirectoryIterator($directory) as $file) {
            if ($file->isLink() || !$file->isFile() || $file->getExtension() !== 'conf') {
                continue;
            }
            $name = $file->getBasename('.conf');
            $key = strtolower(trim($name));
            if (isset($templates[$key])) {
                throw new \InvalidArgumentException('Bu şablon adı zaten kullanılıyor.');
            }
            $templates[$key] = $this->read($name, VhostTemplate::NAME_GENERIC, $file->getPathname());
        }

        ksort($templates);
        foreach ($templates as $template) {
            $this->entities->persist($template);
        }
        $this->entities->flush();

        return array_values($templates);
    }

    public function delete(VhostTemplate $template): void
    {
        if (!$template->custom() || $this->entities->getRepository(Domain::class)->count(['vhostTemplate' => $template->name()])) {
            throw new \RuntimeException('Yerleşik veya bir siteye atanmış şablonlar silinemez.');
        }

        $this->entities->remove($template);
        $this->entities->flush();
    }

    public static function supportsHosts(string $content): bool
    {
        // Ignore comments and quoted values before checking each virtual host.
        $directives = preg_replace('~#[^\r\n]*|"[^"]*"|\x27[^\x27]*\x27~', ' ', $content);
        if ($directives === null || preg_match('/(?:^|[;{}])\s*server_name\s/m', $directives)) {
            return false;
        }

        $blocks = preg_split('/(?:^|[;}])\s*server\s*\{/m', $directives);
        if (!$blocks || count($blocks) < 2) {
            return false;
        }

        foreach (array_slice($blocks, 1) as $block) {
            if (preg_match_all('/(?:^|[;{}])\s*\{\{server_name\}\}(?=\s|}|$)/', $block) !== 1) {
                return false;
            }
        }

        return true;
    }

    public static function supportsProtection(string $content): bool
    {
        // A marker in a comment or quoted directive does not apply protection rules.
        return preg_match('/^(?:[^#\x22\x27\r\n]*?(?:[;{}]|\{\{[a-z_]+\}\}))?[ \t]*\{\{settings\}\}[ \t]*(?=[#}\r\n]|$)/m', $content) === 1;
    }

    private function read(string $name, string $type, string $path): VhostTemplate
    {
        $name = trim($name);
        if (!preg_match('/^[\pL\pN][\pL\pN_. -]{0,63}$/uD', $name) || $this->find($name)) {
            throw new \InvalidArgumentException('Şablon adı geçersiz veya zaten kullanılıyor.');
        }
        $type = strtolower(trim($type));
        if (!in_array($type, ['generic', 'php', 'static', 'reverse-proxy', 'nodejs', 'python', 'go'], true)) {
            throw new \InvalidArgumentException('Şablon türü tanınmıyor.');
        }
        $content = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if ($content === false || trim($content) === '' || str_contains($content, "\0")) {
            throw new \InvalidArgumentException('Şablon dosyası boş veya okunamıyor.');
        }

        if (!self::supportsHosts($content)) {
            throw new \InvalidArgumentException('Her server bloğunda sabit alan adı yerine {{server_name}} kullanın.');
        }

        if (!self::supportsProtection($content)) {
            throw new \InvalidArgumentException('Site koruma kuralları için şablona {{settings}} ekleyin.');
        }

        $template = new VhostTemplate();
        $template->setName($name);
        $template->setType($type === 'generic' ? VhostTemplate::NAME_GENERIC : $type);
        $template->setTemplate($content);
        $template->setIsCustom(true);

        return $template;
    }
}
