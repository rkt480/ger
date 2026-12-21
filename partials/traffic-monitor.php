<?php
declare(strict_types=1);
$pdo = crm_db();
crm_manager_ads_ensure_schema($pdo);
$userId = (int) (crm_current_user()['id'] ?? 0);
$monitor = crm_manager_monitor_read_dashboard($pdo);
$clients = array_values(array_filter($monitor['clients'], static fn(array $c): bool => (int) ($c['manager_user_id'] ?? 0) === $userId));
$clientId = $isClientPage ? (int) ($_GET['id'] ?? 0) : 0;
if ($isClientPage && !in_array($clientId, array_map(static fn(array $c): int => (int) $c['id'], $clients), true)) {
    crm_forbid('Cliente não atribuído a você.');
}
$reports = $pdo->prepare('SELECT r.* FROM manager_campaign_reports r INNER JOIN manager_clients c ON c.id = r.client_id WHERE c.active = 1 AND c.manager_user_id = :uid ORDER BY r.updated_at DESC, r.id DESC');
$reports->execute(['uid' => $userId]);
$reportsByClient = [];
foreach ($reports->fetchAll(PDO::FETCH_ASSOC) as $report) {
    $id = (int) $report['client_id'];
    if (!isset($reportsByClient[$id])) $reportsByClient[$id] = $report;
}
$alerts = $pdo->prepare("SELECT a.client_id, a.title, a.description FROM manager_alerts a INNER JOIN manager_clients c ON c.id = a.client_id WHERE c.active = 1 AND c.manager_user_id = :uid AND a.alert_type = 'ai_campaign_status' AND a.status IN ('open','acknowledged','in_progress') ORDER BY a.created_at DESC");
$alerts->execute(['uid' => $userId]);
$alertsByClient = [];
foreach ($alerts->fetchAll(PDO::FETCH_ASSOC) as $alert) $alertsByClient[(int) $alert['client_id']][] = $alert;
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>Monitoramento de tráfego | Gerencial</title>
<link rel="stylesheet" href="./assets/crm.css?v=traffic1"/><link rel="stylesheet" href="./assets/design-refresh.css?v=traffic1"/>
</head><body><main class="workspace traffic-monitor">
<header class="app-header"><div><p class="eyebrow">Gestor de tráfego</p><h1><?= $isClientPage ? 'Relatórios do cliente' : 'Meus clientes' ?></h1><p>Monitoramento de campanhas dos clientes atribuídos a você.</p></div>
<nav><?php if ($isClientPage): ?><a href="manager-dashboard.php">Voltar à carteira</a><?php endif; ?><a href="logout.php">Sair</a></nav></header>
<div class="traffic-client-list">
<?php if ($clients === []): ?><p>Nenhum cliente atribuído. Solicite a atribuição ao administrador.</p><?php endif; ?>
<?php foreach ($clients as $client): $id = (int) $client['id']; if ($isClientPage && $id !== $clientId) continue; $report = $reportsByClient[$id] ?? null; ?>
<article class="automation-card traffic-client"><header><h2><?= htmlspecialchars((string) $client['name']) ?></h2><a class="portfolio-open" href="manager-client.php?id=<?= $id ?>">Ver relatórios</a></header>
<?php if ($report): ?>
<h3>Último relatório de campanha</h3><p><?= htmlspecialchars((string) $report['date_from']) ?> a <?= htmlspecialchars((string) $report['date_to']) ?></p>
<p><?= nl2br(htmlspecialchars((string) ($report['report_summary'] ?? ''))) ?></p>
<?php $metrics = json_decode((string) ($report['metrics_json'] ?? '[]'), true); ?>
<?php if (is_array($metrics)): foreach ($metrics as $campaign): if (!is_array($campaign)) continue; ?>
<details><summary><?= htmlspecialchars((string) ($campaign['campaign_name'] ?? $campaign['name'] ?? 'Campanha')) ?></summary>
<?php foreach ($campaign as $key => $value): if (!is_scalar($value)) continue; ?><p><strong><?= htmlspecialchars((string) $key) ?></strong> <?= htmlspecialchars((string) $value) ?></p><?php endforeach; ?>
</details><?php endforeach; endif; ?>
<?php else: ?><p>Nenhum relatório de campanha disponível ainda.</p><?php endif; ?>
<h3>Alertas de campanha</h3>
<?php if (empty($alertsByClient[$id])): ?><p>Nenhum alerta ativo.</p><?php else: ?><ul><?php foreach ($alertsByClient[$id] as $alert): ?><li><strong><?= htmlspecialchars((string) $alert['title']) ?></strong><p><?= htmlspecialchars((string) ($alert['description'] ?? '')) ?></p></li><?php endforeach; ?></ul><?php endif; ?>
</article>
<?php endforeach; ?>
</div></main></body></html>
