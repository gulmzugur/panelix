<?php

declare(strict_types=1);

namespace App\Shared\Twig;

use App\Module\Deploy\Entity\Deployment;
use App\Module\Mail\Entity\MailDomain;
use App\Module\Monitoring\Entity\DomainResourceUsage;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\Notifications;
use App\Module\Panel\Service\RuntimeVersion;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use App\Module\Site\Entity\Domain;
use App\Shared\Menu\Builder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    private UrlGeneratorInterface $generator;
    private Builder $menu;
    private ?EntityManagerInterface $entityManager;

    public function __construct(UrlGeneratorInterface $generator, Builder $menu, ?EntityManagerInterface $entityManager = null,
        private ?RuntimeVersion $versions = null, private ?CacheInterface $cache = null,
        private readonly ?Notifications $notifications = null,
        private readonly ?\App\Module\Panel\Service\Settings $settings = null,
    )
    {
        $this->generator = $generator;
        $this->menu = $menu;
        $this->entityManager = $entityManager;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('terminal_enabled', fn (Domain $site) => $this->settings && \App\Module\Monitoring\Controller\Web\TerminalController::siteEnabled($site, $this->settings)),
            new TwigFunction('site_context', [$this, 'siteContext']),
            new TwigFunction('runtime_choices', [$this, 'runtimeChoices']),
            new TwigFunction('page_frame', [PageFrame::class, 'forRoute']),
            new TwigFunction('theme', static fn (string $name) => Theme::CLASSES[$name] ?? $name),
            new TwigFunction('gravatar', [$this, 'gravatar']),
            new TwigFunction('px_menu', [$this->menu, 'menu']),
            new TwigFunction('px_unread_notifications', [$this, 'unreadNotifications']),
        ];
    }

    public function runtimeChoices(): array
    {
        $choices = ['php' => [], 'nodejs' => [], 'python' => [], 'go' => []];
        if (!$this->entityManager || !$this->versions) {
            return $choices;
        }
        $defaults = RuntimeVersion::defaults($this->entityManager);
        foreach ($choices as $type => $_) {
            $versions = $this->cache?->get('site_setup.'.$type, function (ItemInterface $item) use ($type) {
                $item->expiresAfter(60);

                return $this->versions->installed($type);
            }) ?? $this->versions->installed($type);
            $preferred = $defaults[$type];
            $choices[$type] = in_array($preferred, $versions, true)
                ? array_unique([$preferred, ...$versions]) : $versions;
        }

        return $choices;
    }

    public function siteContext(Domain $domain): array
    {
        $empty = ['parent' => null, 'cpu' => null, 'ram' => null, 'mail' => null, 'hasMail' => false, 'published' => null];
        if (!$this->entityManager || !$domain->id()) {
            return $empty;
        }

        $parent = null;
        $suffix = explode('.', (string) $domain->getDomainName(), 2)[1] ?? '';
        if ($suffix !== '' && $domain->account()) {
            foreach ($domain->account()->domains() as $site) {
                if (strcasecmp($site->getDomainName(), $suffix) === 0) {
                    $parent = $site->getDomainName();
                    break;
                }
            }
        }

        $usage = $this->entityManager->getRepository(DomainResourceUsage::class)
            ->findOneBy(['domain' => $domain], ['id' => 'DESC']);
        $mail = $this->entityManager->getRepository(MailDomain::class)
            ->findOneBy(['domain' => $domain->getDomainName()]);
        $deployment = $this->entityManager->getRepository(Deployment::class)
            ->findOneBy(['domain' => $domain, 'status' => Deployment::STATUS_SUCCESSFUL], ['createdAt' => 'DESC']);

        return [
            'parent' => $parent,
            'cpu' => $usage?->cpuPercent(),
            'ram' => $usage?->memoryBytes(),
            'hasMail' => $mail !== null,
            'mail' => $mail?->active() ?? false,
            'published' => $deployment?->created(),
        ];
    }

    public function gravatar($email): string
    {
        return sprintf('https://www.gravatar.com/avatar/%s/?s=35&d=mp', md5(strtolower((string)$email)));
    }

    public function unreadNotifications(?object $user): int
    {
        return $user instanceof User ? ($this->notifications?->unread($user) ?? 0) : 0;
    }
}
