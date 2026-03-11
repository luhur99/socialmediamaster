<?php
/**
 * services/BudgetGuard.php
 * Daily budget tracking per API key (WIB timezone).
 */

function _today_wib(): string {
    return (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
}

/**
 * Atomically checks the daily budget and records the cost in a single transaction,
 * preventing the TOCTOU race condition of separate check+write calls.
 */
function check_and_record_budget(array $api_key, float $cost): void {
    $db          = get_db();
    $daily_limit = (float)$api_key['daily_budget_usd'];
    $today       = _today_wib();

    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'SELECT id, used_usd FROM openclaw_budget_usage
             WHERE workspace_id = ? AND api_key_id = ? AND date_wib = ?
             FOR UPDATE'
        );
        $stmt->execute([$api_key['workspace_id'], $api_key['id'], $today]);
        $row  = $stmt->fetch();
        $used = $row ? (float)$row['used_usd'] : 0.0;

        if ($used + $cost > $daily_limit) {
            $db->rollBack();
            abort(402,
                "Daily budget of \${$daily_limit} reached. Used: \${$used}. Resets tomorrow WIB.",
                'budget_exceeded'
            );
        }

        if ($row) {
            $db->prepare(
                'UPDATE openclaw_budget_usage
                 SET used_usd = used_usd + ?, request_count = request_count + 1
                 WHERE workspace_id = ? AND api_key_id = ? AND date_wib = ?'
            )->execute([$cost, $api_key['workspace_id'], $api_key['id'], $today]);
        } else {
            $db->prepare(
                'INSERT INTO openclaw_budget_usage (id, workspace_id, api_key_id, date_wib, used_usd, request_count)
                 VALUES (?, ?, ?, ?, ?, 1)'
            )->execute([uuid4(), $api_key['workspace_id'], $api_key['id'], $today, $cost]);
        }

        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function check_budget(array $api_key, float $required_cost): void {
    $db          = get_db();
    $daily_limit = (float)$api_key['daily_budget_usd'];
    $today       = _today_wib();

    $stmt = $db->prepare(
        'SELECT COALESCE(SUM(used_usd), 0) FROM openclaw_budget_usage
         WHERE workspace_id = ? AND api_key_id = ? AND date_wib = ?'
    );
    $stmt->execute([$api_key['workspace_id'], $api_key['id'], $today]);
    $used = (float)$stmt->fetchColumn();

    if ($used + $required_cost > $daily_limit) {
        abort(402,
            "Daily budget of \${$daily_limit} reached. Used: \${$used}. Resets tomorrow WIB.",
            'budget_exceeded'
        );
    }
}

function record_cost(array $api_key, float $cost): void {
    $db    = get_db();
    $today = _today_wib();

    $stmt = $db->prepare(
        'SELECT id FROM openclaw_budget_usage
         WHERE workspace_id = ? AND api_key_id = ? AND date_wib = ?'
    );
    $stmt->execute([$api_key['workspace_id'], $api_key['id'], $today]);
    $existing = $stmt->fetch();

    if ($existing) {
        $db->prepare(
            'UPDATE openclaw_budget_usage
             SET used_usd = used_usd + ?, request_count = request_count + 1
             WHERE workspace_id = ? AND api_key_id = ? AND date_wib = ?'
        )->execute([$cost, $api_key['workspace_id'], $api_key['id'], $today]);
    } else {
        $db->prepare(
            'INSERT INTO openclaw_budget_usage (id, workspace_id, api_key_id, date_wib, used_usd, request_count)
             VALUES (?, ?, ?, ?, ?, 1)'
        )->execute([uuid4(), $api_key['workspace_id'], $api_key['id'], $today, $cost]);
    }
}
