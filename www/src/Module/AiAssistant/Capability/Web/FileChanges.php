<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Web;

use App\Module\FileManager\Service\Files;
use App\Module\Site\Entity\Domain;

final class FileChanges
{
    public function __construct(private readonly Files $files)
    {
    }

    public static function path(Domain $site, string $name, ?array $web = null): string
    {
        $root = trim((string) ($web['root'] ?? $site->root()), '/');
        if ($root !== '' && !preg_match('#^[a-zA-Z0-9_-][a-zA-Z0-9_.-]*(?:/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*$#D', $root)) {
            throw new \DomainException('Site kök dizini doğrulanamadı.');
        }
        $prefix = '';
        if ($web) {
            $host = $web['host'];
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || !str_ends_with($host, '.'.$site->getDomainName())) {
                throw new \DomainException('Alt alan adı doğrulanamadı.');
            }
            $prefix = $host.'/';
        }
        return $prefix.'htdocs/'.($root === '' ? '' : $root.'/').$name;
    }

    public static function valid(string $name): bool
    {
        return strlen($name) <= 180 && (bool) preg_match('~^(?:[\w-]+/){0,5}[\w-]+\.(?:txt|md|json|html|css)$~D', $name);
    }

    public function preview(Domain $site, array $step, ?array $web = null): array
    {
        $path = self::path($site, $step['name'], $web);
        $before = $this->files->read($site, $path, 32768);
        if ($step['op'] === 'move' && $this->files->stat($site, self::path($site, $step['type'], $web))) {
            throw new \DomainException('Hedef zaten var.');
        }
        $after = $step['text'];
        if ($step['op'] === 'edit' && $step['title'] !== '') {
            if (substr_count($before, $step['title']) !== 1) {
                throw new \DomainException('Değiştirilecek bölüm tam bir kez bulunmalıdır.');
            }
            $after = str_replace($step['title'], $after, $before);
        }
        if ($step['op'] === 'edit' && str_ends_with($path, '.json')) {
            json_decode($after, true, 64, JSON_THROW_ON_ERROR);
        }
        return compact('before', 'after', 'path');
    }

    public function apply(Domain $site, array $step, array $snapshot, array &$undo, ?array $web = null): string
    {
        if ($snapshot !== $this->preview($site, $step, $web)) {
            throw new \DomainException('Dosya önizlemeden sonra değişti.');
        }
        ['path' => $path, 'before' => $before, 'after' => $after] = $snapshot;
        if ($step['op'] === 'read') {
            return $path."\n".$before;
        }
        if ($step['op'] === 'edit') {
            $this->files->save($site, $path, $after, hash('sha256', $before));
            $undo[] = fn () => $this->files->save($site, $path, $before, hash('sha256', $after));
        } elseif ($step['op'] === 'move') {
            $dest = self::path($site, $step['type'], $web);
            $this->files->rename($site, $path, $dest);
            if ($this->files->stat($site, $path) || $this->files->read($site, $dest) !== $before) {
                throw new \RuntimeException();
            }
            $undo[] = function () use ($site, $dest, $path, $before): void {
                if ($this->files->read($site, $dest) !== $before) {
                    throw new \RuntimeException();
                }
                $this->files->rename($site, $dest, $path);
                if ($this->files->read($site, $path) !== $before) {
                    throw new \RuntimeException();
                }
            };
        } else {
            // The confirmed snapshot is already persisted in the encrypted chat.
            $this->files->delete($site, $path);
            $undo[] = fn () => $this->files->create($site, $path, $before);
        }
        return 'Tamamlandı · '.$path;
    }

    public function write(Domain $site, array $step, array &$undo, ?array $web): void
    {
        $path = self::path($site, $step['name'], $web);
        if ($step['op'] === 'folder') {
            $this->files->mkdir($site, $path);
            if (!$this->files->stat($site, $path)) {
                throw new \RuntimeException();
            }
            return;
        }
        $content = $step['text'];
        if ($step['op'] === 'page') {
            $content = LandingPage::render($step, $web['host'] ?? $site->getDomainName());
        }
        $this->files->create($site, $path, $content);
        $undo[] = $this->undoCreation($site, $path, $content);
        if ($this->files->read($site, $path) !== $content) {
            throw new \DomainException('Dosya oluşturuldu fakat içerik doğrulanamadı.');
        }
    }

    public function undoCreation(Domain $site, string $path, string $content): \Closure
    {
        return function () use ($site, $path, $content): void {
            if ($this->files->read($site, $path) !== $content) {
                throw new \DomainException('Dosya değişti.');
            }
            $this->files->delete($site, $path);
        };
    }
}
