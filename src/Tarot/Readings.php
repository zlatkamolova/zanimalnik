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

    public function find(int $user, string $day): array|false
    {
        return $this->db->fetchAssociative('SELECT *, COALESCE(busy_until > UTC_TIMESTAMP(), 0) AS busy
            FROM tarot_reading WHERE user_id = ? AND draw_date = ?', [$user, $day]);
    }

    public function available(string $day): bool
    {
        return $this->oracle->enabled() && $this->limit > (int) $this->db->fetchOne(
            'SELECT requests FROM tarot_usage WHERE draw_date = ?', [$day]);
    }

    /** Null question means an explicit retry. Never replace the original draw or question. */
    public function submit(int $user, string $day, ?string $question): void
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
                $inserted = $this->db->executeStatement('INSERT INTO tarot_reading
                    (user_id, draw_date, card_id, reversed, question, model, created_at, attempts)
                    SELECT id, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 0 FROM users WHERE id = ?',
                    [$day, random_int(0, 77), random_int(0, 1), $question, $this->oracle->model, $user]);
                if (!$inserted) {
                    return false;
                }
            } elseif (!$row || $row['busy'] || null !== $row['answer'] || $row['attempts'] >= self::MAX_ATTEMPTS) {
                return false;
            }
            $this->db->executeStatement('UPDATE tarot_reading SET attempts = attempts + 1,
                busy_until = UTC_TIMESTAMP() + INTERVAL 60 SECOND, model = ?
                WHERE user_id = ? AND draw_date = ?', [$this->oracle->model, $user, $day]);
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
            $this->db->executeStatement('UPDATE tarot_reading SET answer = ?, tokens = tokens + ?, busy_until = NULL
                WHERE user_id = ? AND draw_date = ? AND attempts = ?',
                [$result['answer'], $result['tokens'], $user, $day, $reading['attempts']]);
        });
    }
}
