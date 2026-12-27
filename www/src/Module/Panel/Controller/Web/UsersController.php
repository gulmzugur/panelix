<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\ModuleDirectory;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class UsersController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function index(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Kullanıcılar',
                'description' => 'Devam etmek için bir hesap seçin.',
                'management' => 'Panel kullanıcıları',
                'target' => 'panelix_account_users',
                'accounts' => $directory->accounts(),
            ]);
        }

        $users = $this->entityManager->getRepository(User::class)->findBy([], ['id' => 'ASC']);

        return $this->render('web/Panel/users.html.twig', [
            'users' => $users,
        ]);
    }

    public function save(Request $request, Credentials $credentials, ?string $member = null): Response
    {
        $this->denyAccessUnlessGranted(User::ROLE_SUPER_ADMIN);
        $data = $request->request;
        $uuid = null === $member ? null : strtolower($member);
        $token = 'panel-user-'.($uuid ?? 'new');
        if (!$this->isCsrfTokenValid($token, $data->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $repo = $this->entityManager->getRepository(User::class);
        $user = $uuid ? ($repo->findOneBy(['uuid' => $uuid]) ?? throw $this->createNotFoundException()) : new User();
        if ($uuid && ($user === $this->getUser() || in_array(User::ROLE_SUPER_ADMIN, $user->getRoles(), true))) {
            throw $this->createAccessDeniedException();
        }

        $role = $data->getString('role');
        $email = $uuid ? $user->email() : Credentials::email($data->getString('email'));
        $first = trim($data->getString('firstName'));
        $last = trim($data->getString('lastName'));
        $password = $data->getString('password');
        if (!in_array($role, [User::ROLE_USER, User::ROLE_ADMIN], true)
            || $first === '' || mb_strlen($first) > 64 || mb_strlen($last) > 64
            || (!$uuid && (!Credentials::valid($password) || !$credentials->available($email)))) {
            $this->addFlash('danger', 'Adı, rolü, e-posta adresini ve şifreyi kontrol edin.');

            return $this->redirectToRoute('panelix_users', ['view' => 'details']);
        }
        if (!$uuid) {
            $user->setEmail($email);
            $user->setPassword(Credentials::hash($password));
            $this->entityManager->persist($user);
        }
        $user->setFirstName($first);
        $user->setLastName($last);
        $user->setEnabled($data->getBoolean('enabled'));
        $user->setRoles([$role]);
        $this->entityManager->flush();
        $this->addFlash('success', 'Kullanıcı kaydedildi.');

        return $this->redirectToRoute('panelix_users', ['view' => 'details']);
    }
}
