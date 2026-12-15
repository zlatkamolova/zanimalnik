<?php

namespace App\Tarot;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Readings
{
    public const MAX_ATTEMPTS = 4;

    public function __construct(
        private Connection $db,
        private Oracle $oracle,
        #[Autowire('%env(int:TAROT_DAILY_LIMIT)%')] private int $limit,
        #[Autowire('%app.public_dir%')] private string $publicDir,
    ) {
    }

    public function card(array $draw): array
    {
        $id = (int) $draw['card_id'];
        $row = $this->db->fetchAssociative('SELECT * FROM tarot_meaning WHERE card_id = ? AND reversed = ?', [$id, (int) $draw['reversed']]);
        $path = 'images/tarot/'.$id.'.webp';
        $row['image'] = is_file($this->publicDir.'/'.$path) ? $path : null;

        return $row;
    }

    public function remember(int $user, string $day, array $draw): void
    {
        $this->db->executeStatement('INSERT INTO tarot_draw (user_id, draw_date, card_id, reversed)
            SELECT id, ?, ?, ? FROM users WHERE id = ? ON DUPLICATE KEY UPDATE user_id = user_id',
            [$day, $draw['card_id'], $draw['reversed'], $user]);
    }

    public function guestsReady(): bool
    {
        // Code is deployed a few minutes before the hosting cron runs migrations.
        return (bool) $this->db->fetchOne("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tarot_guest_reading'");
    }

    public function forgetGuests(): void
    {
        if ($this->guestsReady()) {
            $this->db->executeStatement('DELETE FROM tarot_guest_reading WHERE draw_date < ?', [DailyCard::today()]);
        }
    }

    public function networkUsed(GuestPass $guest, string $day): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM tarot_guest_reading WHERE draw_date = ? AND ip_hash = ?',
            [$day, $guest->network]);
    }

    // The IP hash only limits submissions. It never gives access to another browser's reading.
    private function owner(int|GuestPass $user): array
    {
        return $user instanceof GuestPass
            ? ['tarot_guest_reading', 'browser_hash', $user->browser]
            : ['tarot_reading', 'user_id', $user];
    }

    public function find(int|GuestPass $user, string $day): array|false
    {
        [$table, $column, $id] = $this->owner($user);

        return $this->db->fetchAssociative("SELECT card_id, reversed, question, answer, attempts,
            COALESCE(busy_until > UTC_TIMESTAMP(), 0) AS busy
            FROM $table WHERE $column = ? AND draw_date = ?", [$id, $day]);
    }

    public function available(string $day): bool
    {
        return $this->oracle->enabled() && $this->limit > (int) $this->db->fetchOne(
            'SELECT requests FROM tarot_usage WHERE draw_date = ?', [$day]);
    }

    /** Null question means an explicit retry. Never replace the original draw or question. */
    public function submit(int|GuestPass $user, string $day, ?string $question): void
    {
        if (!$this->available($day)) {
            return;
        }

        // Serialize reservations on the day's counter. Commit before the network call.
        $reading = $this->db->transactional(function () use ($day, $user, $question) {
            $this->db->executeStatement('INSERT INTO tarot_usage (draw_date) VALUES (?)
                ON DUPLICATE KEY UPDATE requests = requests', [$day]);
            if (DailyCard::today() !== $day || !$this->available($day)) {
                return false;
            }
            $row = $this->find($user, $day);
            if (null !== $question) {
                if ($row) {
                    return false;
                }
                if ($user instanceof GuestPass) {
                    if ($this->networkUsed($user, $day)) {
                        return false;
                    }
                    $this->db->executeStatement('INSERT INTO tarot_guest_reading
                        (browser_hash, ip_hash, draw_date, card_id, reversed, question, model, created_at, attempts)
                        VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 0)',
                        [$user->browser, $user->network, $day, random_int(0, 77), random_int(0, 1), $question, $this->oracle->model]);
                } else {
                    $inserted = $this->db->executeStatement('INSERT INTO tarot_reading
                        (user_id, draw_date, card_id, reversed, question, model, created_at, attempts)
                        SELECT id, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 0 FROM users WHERE id = ?',
                        [$day, random_int(0, 77), random_int(0, 1), $question, $this->oracle->model, $user]);
                    if (!$inserted) {
                        return false;
                    }
                }
            } elseif (!$row || $row['busy'] || null !== $row['answer'] || $row['attempts'] >= self::MAX_ATTEMPTS) {
                return false;
            }
            [$table, $column, $id] = $this->owner($user);
            $this->db->executeStatement("UPDATE $table SET attempts = attempts + 1,
                busy_until = UTC_TIMESTAMP() + INTERVAL 60 SECOND, model = ?
                WHERE $column = ? AND draw_date = ?", [$this->oracle->model, $id, $day]);
            $this->db->executeStatement('UPDATE tarot_usage SET requests = requests + 1 WHERE draw_date = ?', [$day]);

            return $this->find($user, $day);
        });
        if (!$reading) {
            return;
        }

        try {
            $result = $this->oracle->ask($this->card($reading), $reading['question']);
        } catch (\Throwable) {
            // Never log provider responses, credentials or the visitor's question.
            $result = ['answer' => null, 'tokens' => 0];
        }

        $this->db->transactional(function () use ($result, $day, $user, $reading) {
            $this->db->executeStatement('UPDATE tarot_usage SET tokens = tokens + ? WHERE draw_date = ?', [$result['tokens'], $day]);
            [$table, $column, $id] = $this->owner($user);
            $this->db->executeStatement("UPDATE $table SET answer = ?, tokens = tokens + ?, busy_until = NULL
                WHERE $column = ? AND draw_date = ? AND attempts = ?",
                [$result['answer'], $result['tokens'], $id, $day, $reading['attempts']]);
        });
    }
}
