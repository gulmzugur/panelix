<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\YamlFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

final class DomainRoutesTest extends TestCase
{
    private RouteCollection $routes;

    protected function setUp(): void
    {
        $loader = new YamlFileLoader(new FileLocator(dirname(__DIR__, 4).'/config'));
        $this->routes = $loader->load('routes.yaml');
    }

    public function testSiteToolsKeepTheSelectedAccountAndDomain(): void
    {
        $context = new RequestContext();
        $generator = new UrlGenerator($this->routes, $context);
        $matcher = new UrlMatcher($this->routes, $context);

        foreach (['nginx_settings' => 'nginx', 'advanced_settings' => 'advanced', 'settings' => 'settings', 'mail' => 'mail'] as $key => $path) {
            foreach (['one.example', 'shop.two.example'] as $domain) {
                $params = ['account' => '17b32125-607c-4c35-ab17-2100eab29af4', 'domain' => $domain];
                $name = 'panelix_domain_'.$key;
                $url = $generator->generate($name, $params);
                self::assertSame('/account/'.$params['account'].'/domain/'.$domain.'/'.$path, $url);
                $match = $matcher->match($url);
                self::assertSame($name, $match['_route']);
                self::assertSame('domain', $match['_scope']);
                self::assertSame($domain, $match['domain']);
                self::assertSame($params['account'], $match['account']);
            }
        }
    }

    public function testSiteMailChangesRequireAdminPost(): void
    {
        foreach (['new', 'enable', 'disable', 'delete'] as $action) {
            $route = $this->routes->get('panelix_domain_mail_'.$action);
            self::assertNotNull($route);
            self::assertSame('domain', $route->getDefault('_scope'));
            self::assertTrue($route->getDefault('_admin'));
            self::assertSame(['POST'], $route->getMethods());
            self::assertSame('/account/{account}/domain/{domain}/mail/'.$action, $route->getPath());
        }
    }
}
