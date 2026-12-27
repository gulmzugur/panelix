<?php

declare(strict_types=1);

namespace App\Module\Mail\Service;

/**
 * postqueue -p çıktı ayrıştırıcı.
 */
final class MailQueueParser
{
    public const MESSAGE = '[A-Za-z0-9]{6,20}';

    /**
     * @return list<array{message: string, size: int, date: string, sender: string, recipients: list<string>, reason: ?string}>
     */
    public function parse(string $queueOutput): array
    {
        $entries = [];
        $current = null;

        foreach (preg_split('/\r?\n/', $queueOutput) as $line) {
            // Postfix durum işaretleri ileti kimliğinin parçası değildir.
            if (preg_match('/^('.self::MESSAGE.')[*!#]?\s+(\d+)\s+([A-Z][a-z]{2}\s+[A-Z][a-z]{2}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(.+)$/', trim($line), $m)) {
                if ($current !== null) {
                    $entries[] = $current;
                }

                $current = [
                    'message' => $m[1],
                    'size' => (int)$m[2],
                    'date' => $m[3],
                    'sender' => $this->extractEmail($m[4]),
                    'recipients' => [],
                    'reason' => null,
                ];

                continue;
            }

            if (null !== $current && '' === trim($line)) {
                $entries[] = $current;
                $current = null;
            }

            if ($current === null) {
                continue;
            }

            if (preg_match('/^\((.+)\)$/', trim($line), $m)) {
                $current['reason'] = $m[1];

                continue;
            }

            $trimmed = trim($line);

            if ($trimmed !== '' && ctype_space($line[0]) && str_contains($trimmed, '@')) {
                $current['recipients'][] = $this->extractEmail($trimmed);
            }
        }

        if ($current !== null) {
            $entries[] = $current;
        }

        return $entries;
    }

    public function filterByEmail(array $entries, string $email): array
    {
        $email = strtolower($email);

        return array_values(array_filter($entries, function ($entry) use ($email) {
            if (strtolower($entry['sender'] ?? '') === $email) {
                return true;
            }

            foreach ($entry['recipients'] as $recipient) {
                if (strtolower($recipient) === $email) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function extractEmail(string $line): string
    {
        $line = trim($line);

        if (preg_match('/([a-zA-Z0-9._%+=-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $line, $m)) {
            return $m[1];
        }

        return preg_replace('/[<>()]/', '', explode(' ', $line)[0]);
    }
}