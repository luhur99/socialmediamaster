<?php
/**
 * services/AuditLog.php
 * Append-only audit log for all OpenClaw actions.
 */

function write_audit(
    array   $api_key,
    string  $action,
    string  $result,
    ?string $resource_id   = null,
    ?string $resource_type = null,
    array   $payload       = []
): string {
    $db = get_db();
    $id = uuid4();

    $db->prepare(
        'INSERT INTO openclaw_audit_logs
         (id, workspace_id, api_key_id, action, resource_id, resource_type, payload_summary, result, ip_address, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    )->execute([
        $id,
        $api_key['workspace_id'],
        $api_key['id'],
        $action,
        $resource_id,
        $resource_type,
        json_encode($payload, JSON_UNESCAPED_UNICODE),
        $result,
        get_client_ip(),
    ]);

    return $id;
}
