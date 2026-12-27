<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Shared\Command\Command;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Bayat session dosyalarını temizler (cron önerilir).
 * Session dosyaları panelin kendi PHP session store'undadır (framework.yaml save_path);
 * phpMyAdmin signon da bu dosyaları okuduğu için silme eşiği maxAge ile ayarlanır.
 */
final class AppCleanupSessionsCommand extends Command
{
    public function __construct(#[Autowire('%kernel.project_dir%/var/sessions')] private readonly string $directory)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('session:cleanup');
        $this->setAliases(['app:cleanup-sessions']);
        $this->setDescription('Süresi dolan oturumları temizler.');
        $this->addOption('age', null, InputOption::VALUE_OPTIONAL, 'En uzun oturum süresi (saniye)', '604800');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $maxAge = filter_var($input->getOption('age'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$maxAge) {
                throw new \InvalidArgumentException($this->message('Oturum süresi saniye cinsinden pozitif olmalı.'));
            }
            $cutoff = time() - $maxAge;
            $removed = 0;
            foreach ([$this->directory, $this->directory.'/prod', $this->directory.'/dev'] as $directory) {
                if (!is_dir($directory) || is_link($directory)) {
                    continue;
                }
                foreach (new \DirectoryIterator($directory) as $file) {
                    if ($file->isLink() || !$file->isFile() || !str_starts_with($file->getFilename(), 'sess_')
                        || $file->getMTime() >= $cutoff) {
                        continue;
                    }
                    $handle = fopen($file->getPathname(), 'r+');
                    if (!$handle) {
                        throw new \RuntimeException('Süresi dolan oturum açılamadı.');
                    }
                    try {
                        if (flock($handle, LOCK_EX | LOCK_NB) && fstat($handle)['mtime'] < $cutoff) {
                            if (!unlink($file->getPathname())) {
                                throw new \RuntimeException('Süresi dolan oturum silinemedi.');
                            }
                            ++$removed;
                        }
                    } finally {
                        fclose($handle);
                    }
                }
            }

            $output->writeln(sprintf('<info>'.$this->message('Süresi dolan %d oturum silindi').'</info>', $removed));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}