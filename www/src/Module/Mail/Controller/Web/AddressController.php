<?php

declare(strict_types=1);

namespace App\Module\Mail\Controller\Web;

use App\Module\Mail\Entity\MailAlias;
use App\Module\Mail\Entity\MailDomain;
use App\Module\Mail\Entity\Mailbox;
use App\Module\Mail\Service\MailHelperClient;
use App\Module\Mail\Service\MailPasswordHasher;
use App\Module\Mail\Service\MailValidator;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class AddressController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly MailPasswordHasher $hasher,
        private readonly MailHelperClient $helper,
    ) {
    }

    public function newMailbox(Request $request, string $domain): Response
    {
        $mail = $this->domain($domain);
        $this->authorize($request, $mail);
        $input = $request->request;
        $local = strtolower(trim($input->getString('localPart')));
        $password = $input->getString('password');
        $quota = $this->quota($request);

        if (!MailValidator::validLocalPart($local) || strlen($local.'@'.$domain) > 254 || !$this->validPassword($password) || false === $quota) {
            return $this->error($request, 'Adres, kota ve şifre alanlarını kontrol edin.');
        }
        if ($this->entities->getRepository(Mailbox::class)->count(['mailDomain' => $mail, 'localPart' => $local])) {
            return $this->error($request, 'Bu posta kutusu zaten mevcut.');
        }
        $site = $this->site($request, $domain);
        if ($site && !$site->account()?->active()) {
            return $this->error($request, 'Askıdaki hesap için posta kutusu oluşturulamaz.');
        }
        if ($site && $this->full($site)) {
            return $this->error($request, 'Hesabın posta kutusu kotası doldu.');
        }

        $box = new Mailbox();
        $box->setMailDomain($mail);
        $box->setLocalPart($local);
        $box->setPasswordHash($this->hasher->hash($password));
        $box->setQuotaBytes($quota * 1048576);
        $box->setActive($input->getBoolean('active', true));
        $this->entities->persist($box);
        $this->entities->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_ACCOUNT_ADD, $this->getUser(), ['email' => $box->email(), 'uuid' => $box->uuid()]);
        $this->addFlash('success', 'Posta kutusu oluşturuldu.');

        return $this->back($request);
    }

    public function editMailbox(Request $request, string $domain, string $mailbox): Response
    {
        $box = $this->mailbox($request, $domain, $mailbox);
        $input = $request->request;
        $password = $input->getString('password');
        $quota = $input->has('quotaGB') || $input->has('quotaMB') ? $this->quota($request) : null;
        if (false === $quota || ('' !== $password && !$this->validPassword($password))
            || ('' === $password && null === $quota && !$input->has('active'))) {
            throw new BadRequestHttpException('Geçersiz şifre veya kota.');
        }

        if ('' !== $password) {
            $box->setPasswordHash($this->hasher->hash($password));
        }
        if (null !== $quota) {
            $box->setQuotaBytes($quota * 1048576);
        }
        $box->setActive($input->getBoolean('active', $box->active()));
        $this->entities->flush();

        $data = ['email' => $box->email(), 'uuid' => $box->uuid()];
        if ('' !== $password) {
            EventQueue::addEvent(EventQueue::EVENT_MAIL_ACCOUNT_PASSWORD_UPDATE, $this->getUser(), $data);
        }
        if (null !== $quota || $input->has('active')) {
            EventQueue::addEvent(EventQueue::EVENT_MAIL_ACCOUNT_UPDATE, $this->getUser(), $data + [
                'quotaMB' => $box->quotaBytes() / 1048576,
                'active' => $box->active(),
            ]);
        }
        $this->addFlash('success', 'Posta kutusu güncellendi.');

        return $this->back($request);
    }

    public function toggleMailbox(Request $request, string $domain, string $mailbox): Response
    {
        $box = $this->mailbox($request, $domain, $mailbox);
        $box->setActive(!$box->active());
        $this->entities->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_ACCOUNT_UPDATE, $this->getUser(), [
            'email' => $box->email(), 'uuid' => $box->uuid(), 'active' => $box->active(),
        ]);
        $this->addFlash('success', 'Posta kutusu güncellendi.');

        return $this->back($request);
    }

    public function deleteMailbox(Request $request, string $domain, string $mailbox): Response
    {
        $box = $this->mailbox($request, $domain, $mailbox);
        try {
            $this->helper->purgeMailbox($domain, $box->localPart());
        } catch (\Exception) {
            return $this->error($request, 'Posta kutusu temizlenemedi. Kayıt korundu.');
        }

        $this->entities->remove($box);
        $this->entities->flush();
        EventQueue::addEvent(EventQueue::EVENT_MAIL_ACCOUNT_DELETE, $this->getUser(), ['email' => $box->email(), 'uuid' => $box->uuid()]);
        $this->addFlash('success', 'Posta kutusu silindi.');

        return $this->back($request);
    }

    public function newAlias(Request $request, string $domain): Response
    {
        $mail = $this->domain($domain);
        $this->authorize($request, $mail);
        $source = strtolower(trim($request->request->getString('sourceLocalPart')));
        $destination = trim($request->request->getString('destination'));
        $site = $this->site($request, $domain);
        if ($site && !$site->account()?->active()) {
            return $this->error($request, 'Askıdaki hesap için takma adres oluşturulamaz.');
        }
        if (!MailValidator::validLocalPart($source) || strlen($source.'@'.$domain) > 254
            || !MailValidator::validEmail($destination) || $this->loops($mail, $source, $destination)) {
            return $this->error($request, 'Kaynak ve hedef adreslerini kontrol edin.');
        }
        if ($this->entities->getRepository(MailAlias::class)->count(['mailDomain' => $mail, 'sourceLocalPart' => $source])) {
            return $this->error($request, 'Bu takma adres zaten mevcut.');
        }

        $alias = new MailAlias();
        $alias->setMailDomain($mail);
        $alias->setSourceLocalPart($source);
        $alias->setDestination($destination);
        $this->entities->persist($alias);
        $this->entities->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_ALIAS_ADD, $this->getUser(), ['domain' => $domain, 'source' => $source, 'uuid' => $alias->uuid()]);
        $this->addFlash('success', 'Takma adres oluşturuldu.');

        return $this->back($request);
    }

    public function toggleAlias(Request $request, string $domain, string $alias): Response
    {
        $record = $this->alias($request, $domain, $alias);
        $record->setActive(!$record->active());
        $this->entities->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_ALIAS_UPDATE, $this->getUser(), ['uuid' => $record->uuid(), 'active' => $record->active()]);
        $this->addFlash('success', 'Takma adres güncellendi.');

        return $this->back($request);
    }

    public function deleteAlias(Request $request, string $domain, string $alias): Response
    {
        $record = $this->alias($request, $domain, $alias);
        $this->entities->remove($record);
        $this->entities->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_ALIAS_DELETE, $this->getUser(), ['uuid' => $record->uuid()]);
        $this->addFlash('success', 'Takma adres silindi.');

        return $this->back($request);
    }

    private function domain(string $name): MailDomain
    {
        return $this->entities->getRepository(MailDomain::class)->findOneBy(['domain' => $name])
            ?? throw $this->createNotFoundException();
    }

    private function mailbox(Request $request, string $domain, string $uuid): Mailbox
    {
        $mail = $this->domain($domain);
        $box = $this->entities->getRepository(Mailbox::class)->findOneBy([
            'mailDomain' => $mail, 'uuid' => Uuid::parse($uuid) ?? throw $this->createNotFoundException(),
        ]) ?? throw $this->createNotFoundException();
        $this->authorize($request, $mail);

        return $box;
    }

    private function alias(Request $request, string $domain, string $uuid): MailAlias
    {
        $mail = $this->domain($domain);
        $alias = $this->entities->getRepository(MailAlias::class)->findOneBy([
            'mailDomain' => $mail, 'uuid' => Uuid::parse($uuid) ?? throw $this->createNotFoundException(),
        ]) ?? throw $this->createNotFoundException();
        $this->authorize($request, $mail);

        return $alias;
    }

    private function authorize(Request $request, MailDomain $mail): void
    {
        $token = 'mail-'.$request->getBaseUrl().$request->getPathInfo().'-'.$mail->uuid();
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function site(Request $request, string $domain): ?Domain
    {
        return $request->attributes->get('site')
            ?? $this->entities->getRepository(Domain::class)->findOneBy(['domainName' => $domain]);
    }

    private function loops(MailDomain $mail, string $source, string $destination): bool
    {
        $suffix = '@'.$mail->domain();
        $target = strtolower($destination);
        if (!str_ends_with($target, $suffix)) {
            return false;
        }

        $aliases = $this->entities->getRepository(MailAlias::class)->createQueryBuilder('a')
            ->select('a.sourceLocalPart', 'a.destination')
            ->where('a.mailDomain = :mail')->setParameter('mail', $mail)
            ->getQuery()->getArrayResult();
        $routes = [];
        foreach ($aliases as $alias) {
            $routes[strtolower($alias['sourceLocalPart']).$suffix] = strtolower($alias['destination']);
        }

        $seen = [$source.$suffix => true];
        while (!isset($seen[$target])) {
            if (!isset($routes[$target])) {
                return false;
            }
            $seen[$target] = true;
            $target = $routes[$target];
        }

        return true;
    }

    private function full(Domain $site): bool
    {
        $account = $site->account();
        $limit = $account?->maxMailboxes();
        if ($limit <= 0) {
            return false;
        }

        $count = $this->entities->getRepository(Mailbox::class)->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->join('m.mailDomain', 'd')
            ->join(Domain::class, 's', 'WITH', 's.domainName = d.domain')
            ->where('s.account = :account')
            ->setParameter('account', $account)
            ->getQuery()->getSingleScalarResult();

        return $count >= $limit;
    }

    private function validPassword(string $password): bool
    {
        return mb_strlen($password) >= 8 && strlen($password) <= 72 && !str_contains($password, "\0");
    }

    private function quota(Request $request): int|false
    {
        if ($request->request->has('quotaGB') && $request->request->has('quotaMB')) {
            return false;
        }

        if ($request->request->has('quotaGB')) {
            $gb = $request->request->getString('quotaGB');
            if (!preg_match('/^\d{1,6}(?:\.\d{1,10})?$/D', $gb)) {
                return false;
            }
            $mb = (float) $gb * 1024;

            return $mb === floor($mb) ? (int) $mb : false;
        }

        return filter_var($request->request->get('quotaMB', 0), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    }

    private function error(Request $request, string $message): Response
    {
        $this->addFlash('danger', $message);

        return $this->back($request);
    }

    private function back(Request $request): Response
    {
        $site = $request->attributes->get('site');
        $params = $site ? ['account' => $site->account()->uuid()] : [];
        $view = $request->request->getString('_view');
        if ('routing' === $view) {
            return $this->redirectToRoute($site ? 'panelix_account_mail_routing' : 'panelix_mail_routing', $params);
        }
        $domain = $request->attributes->getString('domain');
        if (in_array($view, ['overview', 'boxes', 'aliases', 'forward'], true)) {
            return $this->redirectToRoute($site ? 'panelix_domain_mail' : 'panelix_mail_domain', $params + [
                'domain' => $domain,
                'tab' => match ($view) {
                    'overview' => null,
                    'forward' => 'routing',
                    default => $view,
                },
            ]);
        }
        if ($request->request->getBoolean('_filtered')) {
            $params['domain'] = $domain;
        }
        if (str_contains($request->attributes->getString('_route'), '_alias_')) {
            $params['tab'] = 'aliases';
        }

        return $this->redirectToRoute($site ? 'panelix_account_mail_mailboxes' : 'panelix_mail_mailboxes', $params);
    }
}
