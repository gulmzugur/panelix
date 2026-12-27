<?php

namespace App\Tests\Unit\Shared\Security;

use App\Module\Panel\Entity\Config;
use App\Shared\Security\PanelAccess;
use App\Shared\Security\PanelLoginLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PanelAccessTest extends TestCase
{
    private function access(array $settings): PanelAccess
    {
        $row = new Config();
        $row->setConfigValue(json_encode($settings, JSON_THROW_ON_ERROR));
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturn($row);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/login');

        return new PanelAccess($em, $router);
    }

    private function event(Request $request): RequestEvent
    {
        return new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }

    public function testWebPolicyUsesCurrentClientAndRejectsOutsideNetwork(): void
    {
        $request = Request::create('/settings/save', 'POST', [
            'restricted' => '1', 'networks' => "127.0.0.1\n2001:db8::/64", 'idle' => '14400', 'attempts' => '3',
        ]);
        $policy = PanelAccess::fromRequest($request);
        $listener = $this->access($policy);
        $listener->onRequest($this->event($request));
        self::assertSame(3, $request->attributes->get('_panel_attempts'));
        $request->server->set('REMOTE_ADDR', '192.0.2.9');
        $this->expectException(AccessDeniedHttpException::class);
        $listener->onRequest($this->event($request));
    }

    public function testInvalidNetworkIsNotStored(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PanelAccess::fromRequest(Request::create('/settings/save', 'POST', [
            'networks' => '127.0.0.1/33', 'idle' => '604800', 'attempts' => '4',
        ]));
    }

    public function testIdleSessionIsInvalidated(): void
    {
        $request = Request::create('/settings');
        $session = new Session(new MockArraySessionStorage());
        $session->set('test', 1);
        $old = ['c' => time() - 18000, 'u' => time() - 17000, 'l' => 0];
        $session->getMetadataBag()->initialize($old);
        $request->setSession($session);
        $request->cookies->set($session->getName(), $session->getId());
        $event = $this->event($request);
        $this->access(['idle' => 14400])->onRequest($event);
        self::assertFalse($session->has('test'));
        self::assertSame('/login', $event->getResponse()?->headers->get('Location'));
    }

    public function testConfiguredLimitIsSharedAcrossRequests(): void
    {
        $pool = new ArrayAdapter();
        $request = Request::create('/login');
        $request->attributes->set('_panel_attempts', 2);
        $limiter = new PanelLoginLimiter($pool, 'test');
        self::assertSame(2, $limiter->peek($request)->getRemainingTokens());
        self::assertSame(1, $limiter->consume($request)->getRemainingTokens());
        $next = new PanelLoginLimiter($pool, 'test');
        self::assertSame(0, $next->consume($request)->getRemainingTokens());
        self::assertFalse($next->consume($request)->isAccepted());
    }
}
