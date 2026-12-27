<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Module\Panel\Entity\Config;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Panel dili: Config tablosundaki panel_language değerinden (Ayarlar >
 * Genel > Dil) seçilir. Sunucu genelinde tek dil vardır; tr/en dışındaki
 * değerler defaultLocale'e düşer. Config okunamazsa (kurulum öncesi,
 * migration'sız DB) sessizce varsayılana döner.
 */
class LocaleListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LocaleSwitcher $switcher,
        private readonly TranslatorInterface $translator,
        private readonly string $defaultLocale = 'tr',
    ) {
    }

    public function console(?string $locale, bool $settings): TranslatorInterface
    {
        if (!in_array($locale, ['tr', 'en'], true)) {
            $locale = $settings ? $this->readConfigLocale() : null;
        }
        $this->switcher->setLocale($locale ?? $this->defaultLocale);

        return $this->translator;
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $locale = $event->getRequest()->cookies->get('panelix_locale');
        if (!in_array($locale, ['tr', 'en'], true)) {
            $locale = $this->readConfigLocale();
        }
        $event->getRequest()->setLocale($locale ?? $this->defaultLocale);
    }

    private function readConfigLocale(): ?string
    {
        try {
            $config = $this->entityManager
                ->getRepository(Config::class)
                ->findOneBy(['configKey' => 'panel_language']);
        } catch (\Throwable) {
            return null;
        }

        $value = $config?->configValue();

        return in_array($value, ['tr', 'en'], true) ? $value : null;
    }

    public static function getSubscribedEvents(): array
    {
        // LocaleAwareListener (translator'ı request locale'iyle senkron eder)
        // 15 öncelikte çalışır — ondan ÖNCE locale belirlenmiş olmalı.
        return [KernelEvents::REQUEST => [['onKernelRequest', 16]]];
    }
}
