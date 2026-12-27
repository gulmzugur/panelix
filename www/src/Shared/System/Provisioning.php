<?php

declare(strict_types=1);

namespace App\Shared\System;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class Provisioning
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @template T of object
     * @param T $user
     * @param callable(T): void $create
     */
    public function register(object $user, callable $create): void
    {
        if (count($this->validator->validateProperty($user, 'userName')) > 0) {
            throw new \InvalidArgumentException('Invalid user name.');
        }

        // Sistem işlemi başlamadan önce benzersiz kullanıcı adını veritabanında ayır.
        try {
            $this->entities->getConnection()->transactional(function () use ($user, $create): void {
                $this->entities->persist($user);
                $this->entities->flush();
                $create($user);
            });
        } catch (\Throwable $error) {
            $this->entities->detach($user);
            throw $error;
        }
    }
}
