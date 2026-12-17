<?php

namespace App\Tarot;

use App\Kernel;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final readonly class Challenge
{
    // Distinct from the four ordinary ratings, including the two versions of "Мета шок".
    public const RESULTS = [
        'game_me' => ['button' => '🫵 Аз!', 'label' => '🫵 Ти позна', 'who' => 'човекът'],
        'game_teller' => ['button' => '🔮 Врачката!', 'label' => '🔮 Врачката позна', 'who' => 'врачката'],
        'game_both' => ['button' => '🤝 И двамата', 'label' => '🤝 И двамата', 'who' => 'и двамата'],
        'game_neither' => ['button' => '😂 Никой', 'label' => '😂 Никой', 'who' => 'никой'],
        'game_meta' => ['button' => '🌀 Мета шок', 'label' => '🌀 Мета шок', 'who' => 'мета шок'],
    ];

    public function __construct(private Connection $db, private Readings $readings, private Oracle $oracle)
    {
    }

    public static function labels(): array
    {
        return array_map(static fn ($result) => $result['label'], self::RESULTS);
    }

    public static function deadline(string $day): string
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone(Kernel::TIMEZONE)))->modify('+7 days')->format('Y-m-d');
    }

    public function pending(int $id, string $today): ?string
    {
        return $this->db->fetchOne("SELECT r.draw_date FROM tarot_reading r JOIN tarot_followup f USING (user_id, draw_date)
            WHERE r.user_id = ? AND r.draw_date BETWEEN DATE_SUB(?, INTERVAL 7 DAY) AND DATE_SUB(?, INTERVAL 1 DAY)
              AND r.question <> '' AND r.rating IS NULL AND f.prediction IS NOT NULL ORDER BY r.draw_date DESC LIMIT 1",
            [$id, $today, $today]) ?: null;
    }

    public function forDays(int $id, array $days): array
    {
        if (!$days) {
            return [];
        }
        $games = $this->db->fetchAllAssociativeIndexed('SELECT draw_date, guess, prediction, outcome, decided_at, reaction, attempts,
            COALESCE(busy_until > UTC_TIMESTAMP(), 0) AS busy
            FROM tarot_followup WHERE user_id = ? AND draw_date IN (?)', [$id, $days], [1 => ArrayParameterType::STRING]);
        foreach ($games as $day => $game) {
            $games[$day]['deadline'] = self::deadline($day);
        }

        return $games;
    }

    public function score(int $id): array
    {
        $totals = array_fill_keys(array_keys(self::RESULTS), 0);
        $counts = $this->db->fetchAllKeyValue("SELECT rating, COUNT(*) FROM tarot_reading
            WHERE user_id = ? AND question <> '' AND rating IN (?) GROUP BY rating",
            [$id, array_keys(self::RESULTS)], [1 => ArrayParameterType::STRING]);

        return array_map('intval', $counts + $totals);
    }

    /** Null verdict means a retry. The verdict survives outages and exhausted budgets. */
    public function finish(int $id, string $day, ?string $verdict, ?string $outcome): bool
    {
        $today = DailyCard::today();
        if ($day > $today || self::deadline($day) < $today || (null !== $verdict && !isset(self::RESULTS[$verdict]))) {
            return false;
        }
        $round = $this->db->transactional(function () use ($id, $day, $today, $verdict, $outcome) {
            $available = $this->readings->lockBudget($today);
            $row = $this->db->fetchAssociative("SELECT r.question, r.answer, r.rating, r.card_id, r.reversed,
                    f.guess, f.prediction, f.outcome, f.attempts, f.score_snapshot
                FROM tarot_reading r JOIN tarot_followup f USING (user_id, draw_date)
                WHERE r.user_id = ? AND r.draw_date = ? AND r.question <> '' AND r.answer IS NOT NULL
                  AND f.prediction IS NOT NULL AND f.reaction IS NULL
                  AND (f.busy_until IS NULL OR f.busy_until <= UTC_TIMESTAMP()) FOR UPDATE", [$id, $day]);
            if (!$row || $today !== DailyCard::today() || $row['attempts'] >= Readings::MAX_ATTEMPTS) {
                return false;
            }
            if (null !== $verdict) {
                if (null !== $row['rating']) {
                    return false;
                }
                $this->db->executeStatement('UPDATE tarot_reading SET rating = ? WHERE user_id = ? AND draw_date = ?', [$verdict, $id, $day]);
                $row['rating'] = $verdict;
                $row['outcome'] = $outcome;
                $counts = [];
                foreach ($this->score($id) as $key => $count) {
                    $counts[self::RESULTS[$key]['who']] = $count;
                }
                $row['score_snapshot'] = json_encode($counts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $this->db->executeStatement('UPDATE tarot_followup SET outcome = ?, decided_at = UTC_TIMESTAMP(),
                    score_snapshot = ? WHERE user_id = ? AND draw_date = ?', [$outcome, $row['score_snapshot'], $id, $day]);
            } elseif (!isset(self::RESULTS[$row['rating']])) {
                return false;
            }
            if (!$available) {
                return null !== $verdict;
            }
            $this->db->executeStatement('UPDATE tarot_followup SET attempts = attempts + 1,
                busy_until = UTC_TIMESTAMP() + INTERVAL 60 SECOND, model = ? WHERE user_id = ? AND draw_date = ?',
                [$this->oracle->model, $id, $day]);
            $this->db->executeStatement('UPDATE tarot_usage SET requests = requests + 1 WHERE draw_date = ?', [$today]);

            return $row;
        });
        if (!is_array($round)) {
            return $round;
        }

        // Release all locks before contacting OpenAI. Never resend a changed outcome or score.
        try {
            $result = $this->oracle->react($this->readings->card($round), $round, json_decode($round['score_snapshot'], true, flags: JSON_THROW_ON_ERROR));
        } catch (\Throwable) {
            $result = ['answer' => null, 'tokens' => 0];
        }
        $this->db->transactional(function () use ($id, $day, $today, $result, $round) {
            $this->db->executeStatement('UPDATE tarot_usage SET tokens = tokens + ? WHERE draw_date = ?', [$result['tokens'], $today]);
            $this->db->executeStatement('UPDATE tarot_followup SET reaction = ?, tokens = tokens + ?, busy_until = NULL
                WHERE user_id = ? AND draw_date = ? AND attempts = ? AND reaction IS NULL',
                [$result['answer'], $result['tokens'], $id, $day, 1 + $round['attempts']]);
        });

        return true;
    }
}
