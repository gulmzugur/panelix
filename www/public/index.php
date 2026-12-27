<?php

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static function (array $context): Kernel {
    $kernel = new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
    $customEnvFile = sprintf('%s/.env.custom', getenv('HOME'));

    if (file_exists($customEnvFile)) {
        (new Dotenv())->bootEnv($customEnvFile);
    }

    return $kernel;
};
