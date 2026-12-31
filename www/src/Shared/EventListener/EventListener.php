<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\Notifications;
use App\Module\Panel\Entity\Event;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * EventQueue'da biriken audit kayıtlarını response sonrası yazar.
 */
final class EventListener
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(TerminateEvent|ConsoleTerminateEvent $event): void
    {
        $queuedEvents = EventQueue::queuedEvents();

        if (count($queuedEvents) === 0) {
            return;
        }

        try {
            foreach ($queuedEvents as $queuedEvent) {
                $eventEntity = new Event();
                $eventEntity->setEvent($queuedEvent['event']);
                $eventEntity->setPayload($queuedEvent['payload']);
                $eventEntity->setUserName($queuedEvent['user']);
                $eventEntity->setRemoteAddress($queuedEvent['address']);

                $actor = $queuedEvent['actor'] ?? null;

                if ($actor !== null) {
                    $eventEntity->setActorType($actor['type']);
                    $eventEntity->setActorId($actor['id'] ?? null);
                }

                $target = $queuedEvent['target'] ?? null;

                if ($target !== null) {
                    $eventEntity->setTargetType($target['type'] ?? null);
                    $eventEntity->setTargetId($target['id'] ?? null);
                    $eventEntity->setTargetLabel($target['label'] ?? null);
                }

                $eventEntity->setBeforeState($queuedEvent['before'] ?? null);
                $eventEntity->setAfterState($queuedEvent['after'] ?? null);
                $eventEntity->setCorrelationId($queuedEvent['correlation'] ?? null);
                $eventEntity->setResult($queuedEvent['result'] ?? null);

                $this->entityManager->persist($eventEntity);
            }

            $this->entityManager->flush();
            foreach ($queuedEvents as $item) {
                Notifications::publish($this->entityManager->getConnection(), $item['event'], $item['payload'], $item['result'] ?? null);
            }
        } catch (\Exception $e) {
            // audit yazımı isteği bloklamaz
        } finally {
            EventQueue::clear();
        }
    }
}