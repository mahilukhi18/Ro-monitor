<?php
defined('AQUA') or exit;

/**
 * Keeps one open alert per problem. A problem that continues raises the count
 * on its alert instead of adding a new one for every reading.
 */
class AlertBook
{
    private array $open = [];
    private array $changed = [];

    public function __construct(private int $purifierId)
    {
        foreach (rows("SELECT * FROM alerts WHERE purifier_id = ? AND status = 'open'", [$purifierId]) as $a) {
            $this->open[$a['type']] = $a;
        }
    }

    public function raise(string $type, string $severity, string $message, string $time): void
    {
        if (isset($this->open[$type])) {
            $this->open[$type] = [
                'severity' => $severity,
                'message' => $message,
                'last_seen_at' => max($time, $this->open[$type]['last_seen_at']),
                'occurrences' => $this->open[$type]['occurrences'] + 1,
            ] + $this->open[$type];
            $this->changed[$type] = true;
            return;
        }
        q(
            'INSERT INTO alerts (purifier_id, type, severity, message, created_at, last_seen_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$this->purifierId, $type, $severity, $message, $time, $time]
        );
        $this->open[$type] = [
            'id' => (int) db()->lastInsertId(), 'severity' => $severity, 'message' => $message,
            'last_seen_at' => $time, 'occurrences' => 1,
        ];
    }

    /** Close the alert because the readings went back to normal. */
    public function clear(string $type, string $time, string $by = 'Automatic'): void
    {
        if (!isset($this->open[$type])) {
            return;
        }
        $this->flush();
        q("UPDATE alerts SET status = 'resolved', resolved_at = ?, resolved_by = ? WHERE id = ?", [$time, $by, $this->open[$type]['id']]);
        unset($this->open[$type]);
    }

    public function flush(): void
    {
        foreach (array_keys($this->changed) as $type) {
            $a = $this->open[$type];
            q(
                'UPDATE alerts SET severity = ?, message = ?, last_seen_at = ?, occurrences = ? WHERE id = ?',
                [$a['severity'], $a['message'], $a['last_seen_at'], $a['occurrences'], $a['id']]
            );
        }
        $this->changed = [];
    }

    /** Compare one reading with the limits set for the purifier. */
    public function checkReading(array $p, array $r): void
    {
        $time = $r['recorded_at'];
        $rules = [
            'high_output' => [
                $r['output_tds'] > $p['output_limit'], 'critical',
                sprintf('Output TDS is %.0f ppm, above the %.0f ppm limit.', $r['output_tds'], $p['output_limit']),
            ],
            'high_input' => [
                $r['input_tds'] > $p['input_limit'], 'warning',
                sprintf('Input TDS is %.0f ppm, above the %.0f ppm limit.', $r['input_tds'], $p['input_limit']),
            ],
            'low_reduction' => [
                $r['reduction_pct'] < $p['min_reduction'], 'warning',
                sprintf('The RO stage removed only %.0f%% of TDS. The minimum set is %.0f%%.', $r['reduction_pct'], $p['min_reduction']),
            ],
            'uv_off' => [
                !$r['uv_on'] && $r['litres'] > 0, 'critical',
                'The simulated UV lamp is OFF while water is being used.',
            ],
        ];
        foreach ($rules as $type => [$broken, $severity, $message]) {
            if ($broken) {
                $this->raise($type, $severity, $message, $time);
            } elseif ($type !== 'uv_off' || $r['uv_on']) {
                $this->clear($type, $time);
            }
        }
    }
}

function open_alert_count(): int
{
    $sql = "SELECT COUNT(*) FROM alerts a JOIN purifiers p ON p.id = a.purifier_id WHERE a.status = 'open'";
    return (int) (is_admin() ? value($sql) : value("$sql AND p.user_id = ?", [current_user()['id']]));
}
