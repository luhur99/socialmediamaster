<?php
/**
 * api/analytics.php — GET /api/analytics
 * Requires scope: analytics:read
 */

$api_key      = authenticate_api_key(['analytics:read']);
$db           = get_db();
$workspace_id = $api_key['workspace_id'];
$today        = (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$this_month   = date('Y-m') . '%';

// Carousels by status
$stmt = $db->prepare(
    'SELECT status, COUNT(*) as cnt FROM carousels WHERE workspace_id = ? GROUP BY status'
);
$stmt->execute([$workspace_id]);
$by_status = [];
foreach ($stmt->fetchAll() as $row) {
    $by_status[$row['status']] = (int)$row['cnt'];
}

// Total generated
$stmt = $db->prepare('SELECT COUNT(*) FROM carousels WHERE workspace_id = ?');
$stmt->execute([$workspace_id]);
$total_carousels = (int)$stmt->fetchColumn();

// Monthly cost
$stmt = $db->prepare(
    'SELECT COALESCE(SUM(used_usd), 0) FROM openclaw_budget_usage
     WHERE workspace_id = ? AND date_wib LIKE ?'
);
$stmt->execute([$workspace_id, $this_month]);
$monthly_cost = (float)$stmt->fetchColumn();

// Today's cost & requests for this API key
$stmt = $db->prepare(
    'SELECT COALESCE(used_usd, 0), COALESCE(request_count, 0)
     FROM openclaw_budget_usage
     WHERE workspace_id = ? AND api_key_id = ? AND date_wib = ?'
);
$stmt->execute([$workspace_id, $api_key['id'], $today]);
$today_row = $stmt->fetch() ?: [0, 0];

// Approval rate
$approved      = $by_status['approved']  ?? 0;
$rejected      = $by_status['rejected']  ?? 0;
$total_reviewed = $approved + $rejected;
$approval_rate = $total_reviewed > 0 ? round($approved / $total_reviewed * 100, 1) : null;

json_response([
    'carousels_by_status' => $by_status,
    'total_generated'     => $total_carousels,
    'approval_rate_pct'   => $approval_rate,
    'cost' => [
        'today_usd'               => (float)$today_row[0],
        'this_month_usd'          => $monthly_cost,
        'today_requests'          => (int)$today_row[1],
        'daily_budget_limit_usd'  => (float)$api_key['daily_budget_usd'],
    ],
]);
