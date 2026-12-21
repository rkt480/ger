<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/auth.php';
require_once dirname(__DIR__) . '/lib/storage.php';
crm_require_sales_manager();
crm_send_security_headers();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método não permitido.']);
    exit;
}
crm_require_valid_csrf();
$ids = json_decode((string) ($_POST['client_ids'] ?? ''), true);
if (!is_array($ids) || $ids === [] || count($ids) > 1000 || array_filter($ids, static fn($id) => !is_int($id) || $id < 1)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Selecione clientes válidos.']);
    exit;
}
$ids = array_values(array_unique($ids));
$user = crm_current_user();
$userId = (int) ($user['id'] ?? 0);
$resolved = 0;
try {
    $pdo = crm_db();
    crm_manager_monitor_ensure_schema($pdo);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $query = $pdo->prepare("SELECT DISTINCT a.id FROM manager_alerts a LEFT JOIN manager_groups g ON g.id = a.group_id
        WHERE a.alert_type IN ('ai_group_status', 'ai_campaign_status')
          AND a.status IN ('open', 'acknowledged', 'in_progress')
          AND COALESCE(a.client_id, g.client_id) IN ($marks)");
    $query->execute($ids);
    $alertIds = $query->fetchAll(PDO::FETCH_COLUMN);
    foreach ($alertIds as $alertId) {
        $result = crm_manager_monitor_resolve_alert($pdo, (int) $alertId, $userId > 0 ? $userId : null, 'Resolvido em lote pelo gestor.');
        if (!$result['already_resolved']) $resolved++;
    }
    echo json_encode(['ok' => true, 'resolved' => $resolved]);
} catch (Throwable $error) {
    error_log('Erro ao resolver alertas em lote: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'resolved' => $resolved, 'error' => 'Não foi possível concluir todos os alertas.']);
}
