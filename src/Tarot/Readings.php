<?php

namespace App\Tarot;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Readings
{
    public const MAX_ATTEMPTS = 4;
    public const RATINGS = [
        'no' => '😂 Нито дума!',
        'partly' => '🤔 Има нещо вярно.',
        'yes' => '😳 Плашещо точно!',
        'meta' => '🌀 Мета шок.',
    ];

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

    public function guestsReady(): bool
    {
        // Code is deployed a few minutes before the hosting cron runs migrations.
        return (bool) $this->db->fetchOne("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tarot_guest_reading'");
    }

    public function forgetGuests(): void
    {
        $this->db->executeStatement("DELETE FROM tarot_reading WHERE draw_date < ? AND question = ''", [DailyCard::today()]);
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
            FROM $table WHERE $column = ? AND draw_date = ? AND question <> ''", [$id, $day]);
    }

    // A deleted or transferred question leaves just a daily quota marker until cleanup.
    public function spent(int|GuestPass $user, string $day): bool
    {
        [$table, $column, $id] = $this->owner($user);

        return (bool) $this->db->fetchOne("SELECT 1 FROM $table WHERE $column = ? AND draw_date = ?", [$id, $day]);
    }

    public function transfer(GuestPass $guest, int $user, string $day): bool
    {
        return $this->db->transactional(function () use ($guest, $user, $day) {
            if ($day !== DailyCard::today() || $this->spent($user, $day)) {
                return false;
            }
            $copied = $this->db->executeStatement("INSERT INTO tarot_reading
                (user_id, draw_date, card_id, reversed, question, answer, model, tokens, created_at, attempts)
                SELECT ?, draw_date, card_id, reversed, question, answer, model, tokens, created_at, attempts
                FROM tarot_guest_reading WHERE browser_hash = ? AND draw_date = ? AND question <> ''
                    AND (busy_until IS NULL OR busy_until <= UTC_TIMESTAMP()) FOR UPDATE",
                [$user, $guest->browser, $day]);
            if (!$copied) {
                return false;
            }
            $this->erase($guest, $day);

            return true;
        });
    }

    public function erase(int|GuestPass $user, string $day): void
    {
        [$table, $column, $id] = $this->owner($user);
        if ($day < DailyCard::today()) {
            $this->db->delete($table, [$column => $id, 'draw_date' => $day]);

            return;
        }

        // Do not release today's slot, including when a provider call is still in flight.
        $fields = [
            'question' => '', 'answer' => null, 'card_id' => 0, 'reversed' => 0, 'attempts' => 0,
            'busy_until' => null, 'tokens' => 0, 'model' => '', 'created_at' => $day.' 00:00:00',
        ];
        if (is_int($user)) {
            $fields += ['personal_note' => null, 'rating' => null];
        }
        $this->db->update($table, $fields, [$column => $id, 'draw_date' => $day]);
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
            $row = null === $question ? $this->find($user, $day) : false;
            if (null !== $question) {
                if ($this->spent($user, $day)) {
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
            $reserved = $this->db->executeStatement("UPDATE $table SET attempts = attempts + 1,
                busy_until = UTC_TIMESTAMP() + INTERVAL 60 SECOND, model = ?
                WHERE $column = ? AND draw_date = ? AND question <> ''", [$this->oracle->model, $id, $day]);
            if (!$reserved) {
                // A concurrent deletion or transfer can invalidate a pending retry.
                return false;
            }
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
                WHERE $column = ? AND draw_date = ? AND attempts = ? AND question <> ''",
                [$result['answer'], $result['tokens'], $id, $day, $reading['attempts']]);
        });
    }
}
