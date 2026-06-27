<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Supabase REST API Client
 *
 * Replaces PDO/PostgreSQL with HTTP calls to Supabase PostgREST.
 * Uses the service_role key for full server-side access (safe — this is PHP, not client JS).
 * Works on any host (local, Vercel) — no TCP port 5432, no DNS issues, pure HTTPS.
 */

require_once __DIR__ . '/../config.php';

// ---------------------------------------------------------------------------
// Core HTTP engine
// ---------------------------------------------------------------------------

/**
 * Low-level HTTP request to Supabase.
 * Throws RuntimeException on curl error or HTTP 4xx/5xx.
 */
function _sb_http(string $method, string $url, array $extra_headers = [], ?string $body = null): mixed {
    $headers = array_merge([
        'apikey: '               . SUPABASE_SERVICE_KEY,
        'Authorization: Bearer ' . SUPABASE_SERVICE_KEY,
        'Content-Type: application/json',
        'Accept: application/json',
    ], $extra_headers);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if ($curl_err) {
        error_log("Supabase curl error on $method $url: $curl_err");
        throw new RuntimeException("Network error connecting to Supabase: $curl_err");
    }

    $data = json_decode($response, true);

    if ($http_code >= 400) {
        $msg = is_array($data)
            ? ($data['message'] ?? $data['hint'] ?? $data['details'] ?? $response)
            : $response;
        error_log("Supabase $http_code on $method $url: $msg");
        throw new RuntimeException("Supabase API error ($http_code): $msg");
    }

    return $data ?? [];
}

// ---------------------------------------------------------------------------
// Public CRUD helpers
// ---------------------------------------------------------------------------

/**
 * SELECT rows from a table.
 *
 * @param string $table  PostgREST table name
 * @param array  $params PostgREST filter params.
 *   Examples:
 *     ['matric_no' => 'eq.22/10001']
 *     ['select' => '*,departments(*)', 'status' => 'eq.pending']
 *     ['order' => 'created_at.desc', 'limit' => '25', 'offset' => '0']
 * @return array  Array of row arrays
 */
function sb_get(string $table, array $params = []): array {
    $url = SUPABASE_URL . '/rest/v1/' . $table;
    if ($params) $url .= '?' . http_build_query($params);
    $result = _sb_http('GET', $url);
    return is_array($result) ? $result : [];
}

/**
 * SELECT one row. Returns the row or null.
 */
function sb_get_one(string $table, array $params = []): ?array {
    $params['limit'] = 1;
    $rows = sb_get($table, $params);
    return $rows[0] ?? null;
}

/**
 * INSERT row(s) and return the inserted row(s).
 * Pass a single associative array for one row, or an array of arrays for bulk.
 *
 * @return array  Inserted row(s) — always an array; use [0] for single inserts
 */
function sb_insert(string $table, array $data): array {
    $url    = SUPABASE_URL . '/rest/v1/' . $table;
    $result = _sb_http('POST', $url, ['Prefer: return=representation'], json_encode($data));
    return is_array($result) ? $result : [];
}

/**
 * INSERT one row and return the created row or null.
 */
function sb_insert_one(string $table, array $data): ?array {
    $rows = sb_insert($table, $data);
    return $rows[0] ?? null;
}

/**
 * UPDATE rows matching $filters. Returns updated rows.
 *
 * @param array $filters PostgREST column filters, e.g. ['user_id' => 'eq.UUID']
 * @param array $data    Column => value pairs to update
 */
function sb_update(string $table, array $filters, array $data): array {
    $url    = SUPABASE_URL . '/rest/v1/' . $table . '?' . http_build_query($filters);
    $result = _sb_http('PATCH', $url, ['Prefer: return=representation'], json_encode($data));
    return is_array($result) ? $result : [];
}

/**
 * UPDATE one row. Returns the updated row or null.
 */
function sb_update_one(string $table, array $filters, array $data): ?array {
    $rows = sb_update($table, $filters, $data);
    return $rows[0] ?? null;
}

/**
 * DELETE rows matching $filters. Returns nothing (throws on error).
 *
 * @param array $filters PostgREST column filters, e.g. ['user_id' => 'eq.UUID']
 */
function sb_delete(string $table, array $filters): void {
    $url = SUPABASE_URL . '/rest/v1/' . $table . '?' . http_build_query($filters);
    _sb_http('DELETE', $url);
}

/**
 * Call a Supabase Database Function (stored procedure) via RPC.
 * Returns the function result (scalar, object, or array of rows).
 */
function sb_rpc(string $fn, array $params = []): mixed {
    $url = SUPABASE_URL . '/rest/v1/rpc/' . $fn;
    return _sb_http('POST', $url, [], json_encode($params));
}

// ---------------------------------------------------------------------------
// Shared application helpers
// ---------------------------------------------------------------------------

/**
 * Log an action to the audit_logs table.
 * Fails silently to avoid interrupting primary operations.
 */
function log_audit(string $user_id, string $action, ?string $affected_table = null, ?string $affected_record_id = null): void {
    try {
        $payload = [
            'user_id'        => $user_id,
            'action'         => $action,
            'affected_table' => $affected_table,
        ];
        if ($affected_record_id !== null) {
            $payload['affected_record_id'] = $affected_record_id;
        }
        sb_insert('audit_logs', $payload);
    } catch (Exception $e) {
        error_log("Audit log insert failed: " . $e->getMessage());
    }
}
