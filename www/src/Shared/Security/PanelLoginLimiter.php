<?php

declare(strict_types=1);

namespace App\Shared\Security;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Security\Http\RateLimiter\DefaultLoginRateLimiter;

final class PanelLoginLimiter implements PeekableRequestRateLimiterInterface
{
    public function __construct(
        #[Autowire(service: 'cache.app')] private CacheItemPoolInterface $cache,
        #[Autowire('%kernel.secret%')] private string $secret,
    ) {
    }

    private function limiter(Request $request): DefaultLoginRateLimiter
    {
        $limit = $request->attributes->getInt('_panel_attempts', PanelAccess::DEFAULTS['attempts']);
        $storage = new CacheStorage($this->cache);
        $locks = new LockFactory(new FlockStore());
        $options = ['policy' => 'fixed_window', 'interval' => '1 minute'];

        return new DefaultLoginRateLimiter(
            new RateLimiterFactory(['id' => 'panel_ip_'.$limit, 'limit' => 5 * $limit] + $options, $storage, $locks),
            new RateLimiterFactory(['id' => 'panel_user_'.$limit, 'limit' => $limit] + $options, $storage, $locks),
            $this->secret,
        );
    }

    public function peek(Request $request): RateLimit
    {
        return $this->limiter($request)->peek($request);
    }

    public function consume(Request $request): RateLimit
    {
        return $this->limiter($request)->consume($request);
    }

    public function reset(Request $request): void
    {
        $this->limiter($request)->reset($request);
    }
}
