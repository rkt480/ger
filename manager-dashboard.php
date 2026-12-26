<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/manager-ads-comparison.php';

crm_require_login();
if (crm_current_user_role() === 'trafego') {
    require __DIR__ . '/partials/traffic-monitor.php';
    exit;
}
crm_require_sales_manager();

$pdo = crm_db();
crm_manager_ads_ensure_schema($pdo);
$currentUser = crm_current_user();
$currentUserName = trim((string) ($currentUser['name'] ?? $currentUser['username'] ?? 'gestor'));
$currentUserName = $currentUserName !== '' ? $currentUserName : 'gestor';
$isClientPage = defined('MANAGER_CLIENT_PAGE') && MANAGER_CLIENT_PAGE;
$openClientPanel = is_scalar($_GET['open_panel'] ?? null) ? (string) $_GET['open_panel'] : '';
$search = trim((string) ($_GET['q'] ?? ''));
$monitor = crm_manager_monitor_read_dashboard($pdo, $search);
$adsMonitor = crm_manager_ads_read_dashboard($pdo);
crm_manager_ads_comparison_schema($pdo);
$comparisonRows = $pdo->query('SELECT client_id, comparison_json FROM manager_ads_comparisons ORDER BY date_to DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
$comparisonsByClient = [];
foreach ($comparisonRows as $comparisonRow) {
    $id = (int) $comparisonRow['client_id'];
    if (!isset($comparisonsByClient[$id])) $comparisonsByClient[$id] = json_decode((string) $comparisonRow['comparison_json'], true);
}
$clients = $monitor['clients'];
$selectedClient = null;
if ($isClientPage) {
    $requestedClientId = (int) ($_GET['id'] ?? 0);
    foreach ($clients as $candidate) {
        if ((int) $candidate['id'] === $requestedClientId) {
            $selectedClient = $candidate;
            break;
        }
    }
    if ($selectedClient === null) {
        http_response_code(404);
        exit('Cliente não encontrado.');
    }
    $clients = [$selectedClient];
}
$groups = $monitor['groups'];
$stats = $monitor['stats'];
$unassignedGroups = $monitor['unassigned_groups'];
$activeClients = crm_manager_monitor_read_active_clients($pdo);
$activeManagers = crm_manager_monitor_read_active_managers($pdo);
$teamActivity = crm_manager_monitor_read_team_activity($pdo);
$isAdmin = crm_current_user_is_admin();
$campaignAlerts = $adsMonitor['alerts'];
$campaignReports = $adsMonitor['reports'];
$adsSyncs = $adsMonitor['syncs'];
$adsDeliveries = $adsMonitor['deliveries'] ?? [];
$campaignAlertsByClient = [];
$campaignReportsByClient = [];
$syncByClient = [];

foreach ($campaignAlerts as $campaignAlert) {
    $alertClientId = (int) ($campaignAlert['client_id'] ?? 0);

    if ($alertClientId > 0) {
        $campaignAlertsByClient[$alertClientId][] = $campaignAlert;
    }
}

foreach ($campaignReports as $campaignReport) {
    $reportClientId = (int) ($campaignReport['client_id'] ?? 0);

    if ($reportClientId > 0) {
        $campaignReportsByClient[$reportClientId][] = $campaignReport;
    }
}

foreach ($adsSyncs as $adsSync) {
    $syncClientId = (int) ($adsSync['client_id'] ?? 0);

    if ($syncClientId > 0 && !isset($syncByClient[$syncClientId])) {
        $syncByClient[$syncClientId] = $adsSync;
    }
}
$managerUserKey = (int) ($currentUser['id'] ?? 0);
$managerUserKey = $managerUserKey > 0 ? (string) $managerUserKey : 'session';
$managerFeedVersion = crm_manager_monitor_feed_version($pdo);
$groupsByClient = [];

foreach ($groups as $group) {
    $clientId = (int) ($group['client_id'] ?? 0);

    if ($clientId > 0) {
        $groupsByClient[$clientId][] = $group;
    }
}

$saved = (string) ($_GET['saved'] ?? '');
$error = (string) ($_GET['error'] ?? '');
$adsTestFeedback = $_SESSION['manager_ads_test_feedback'] ?? null;
unset($_SESSION['manager_ads_test_feedback']);
$flashMessages = [
    'client' => 'Cliente cadastrado. Agora você pode vincular os grupos recebidos.',
    'client_group' => 'Cliente cadastrado e grupo vinculado com sucesso.',
    'group' => 'Grupo vinculado ao cliente.',
    'manager' => 'Gestor vinculado ao cliente.',
    'ad_accounts' => 'Contas de anúncios do cliente salvas.',
    'ads_schedule' => 'Programação do relatório salva no cliente.',
    'ads_report' => 'Dados atualizados e relatório de campanhas gerado.',
    'client_deleted' => 'Carteira excluída. Os grupos foram desvinculados e os históricos foram preservados.',
];
$errorMessages = [
    'invalid_client' => 'Informe um nome válido para o cliente.',
    'invalid_client_group' => 'Informe o nome do cliente e confirme um grupo válido.',
    'save_client' => 'Não foi possível cadastrar o cliente agora.',
    'save_client_group' => 'Não foi possível cadastrar o cliente e vincular o grupo agora.',
    'invalid_group' => 'Selecione um grupo e um cliente válidos.',
    'link_group' => 'Não foi possível vincular o grupo agora.',
    'invalid_manager' => 'Selecione um gestor ativo válido.',
    'assign_manager' => 'Não foi possível vincular o gestor agora.',
    'invalid_ad_accounts' => 'Revise os IDs das contas de anúncios informados.',
    'save_ad_accounts' => 'Não foi possível salvar as contas de anúncios agora.',
    'invalid_ads_schedule' => 'Revise a frequência, o dia e o horário da programação. Para ativá-la, vincule um gestor ao cliente.',
    'save_ads_schedule' => 'Não foi possível salvar a programação do relatório agora.',
    'delete_client' => 'Não foi possível excluir a carteira agora.',
    'delete_client_not_found' => 'Esta carteira não foi encontrada ou já foi excluída.',
    'ads_period' => 'O período selecionado não é válido para gerar o relatório.',
    'ads_sync' => 'Não foi possível concluir a atualização e o relatório. Confira as conexões de anúncios, os IDs das contas e a chave da OpenAI.',
];

$formatDate = static function (mixed $value): string {
    $value = trim((string) $value);

    if ($value === '') {
        return 'Sem atividade';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? 'Sem atividade' : date('d/m · H:i', $timestamp);
};
$formatPeriod = static function (mixed $dateFrom, mixed $dateTo): string {
    $from = strtotime((string) $dateFrom);
    $to = strtotime((string) $dateTo);

    return $from === false || $to === false ? 'Período indisponível' : date('d/m/Y', $from) . ' a ' . date('d/m/Y', $to);
};
$formatMetricNumber = static function (mixed $value, int $decimals = 0): string {
    return $value === null || $value === '' ? '—' : number_format((float) $value, $decimals, ',', '.');
};
$teamActivityLabel = static function (mixed $status): string {
    return match ((string) $status) {
        'done' => 'Feita',
        'not_done' => 'Pendente pelo prompt',
        default => 'Sem informação',
    };
};
$shortText = static function (mixed $value): string {
    $value = trim((string) $value);

    if ($value === '') {
        return 'Nenhuma mensagem armazenada ainda.';
    }

    return function_exists('mb_strimwidth')
        ? mb_strimwidth($value, 0, 104, '…', 'UTF-8')
        : substr($value, 0, 104);
};
$initials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= function_exists('mb_substr') ? mb_substr($part, 0, 1, 'UTF-8') : substr($part, 0, 1);
    }

    return strtoupper($letters !== '' ? $letters : 'C');
};
$groupMonitorStatus = static function (array $group): string {
    $analysisStatus = (string) ($group['latest_analysis_status'] ?? '');

    if ($analysisStatus === 'failed' || (int) ($group['pending_analysis'] ?? 0) > 0) {
        return 'attention';
    }

    return (int) ($group['priority_alerts'] ?? 0) > 0
        ? 'critical'
        : ((int) ($group['open_alerts'] ?? 0) > 0 ? 'attention' : 'normal');
};
$clientMonitorStatus = static function (array $client): string {
    return (int) ($client['priority_alerts'] ?? 0) > 0
        ? 'critical'
        : ((int) ($client['open_alerts'] ?? 0) > 0 ? 'attention' : 'normal');
};
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars(crm_csrf_token()) ?>" />
    <meta name="theme-color" content="#070a10" />
    <title><?= $isClientPage ? htmlspecialchars((string) $selectedClient['name']) : 'Monitoramento' ?> | Gerente</title>
    <script src="./assets/theme.js?v=20261030-clean-layout-v1"></script>
    <link rel="stylesheet" href="./assets/crm.css?v=20261221-client-list-v2" />
    <link rel="stylesheet" href="./assets/design-refresh.css?v=20261221-portfolio-v8" />
      <script src="./assets/client-portfolio.js?v=2" defer></script>
  </head>
  <body class="settings-page manager-monitor-page" data-manager-feed-version="<?= htmlspecialchars($managerFeedVersion) ?>" data-manager-user-key="<?= htmlspecialchars($managerUserKey) ?>">
    <div class="app-shell">
      <?php require __DIR__ . '/partials/sidebar.php'; ?>

      <div class="workspace">

        <header class="app-header manager-page-header">
          <div>
            <p class="eyebrow">Central de operações</p>
            <h1><?= $isClientPage ? htmlspecialchars((string) $selectedClient['name']) : 'Carteira de clientes' ?></h1>
            <p class="page-intro">Acompanhe a saúde de cada operação.</p>
          </div>
          <nav>
            <?php if ($isClientPage): ?><a href="manager-dashboard.php">Voltar à carteira</a><?php else: ?>
            <button type="button" data-open-dialog="manager-client">Novo cliente</button>
            <?php if ($isAdmin): ?><a href="commercial.php?tab=usuarios&role=gestor">Cadastrar gestor</a><?php endif; ?>
            <a href="manager-dashboard.php">Atualizar</a>
            <?php endif; ?>
          </nav>
        </header>

        <main class="dashboard manager-dashboard-layout">
          <?php if ($saved !== '' && isset($flashMessages[$saved])): ?>
            <div class="alert success"><?= htmlspecialchars($flashMessages[$saved]) ?></div>
          <?php elseif ($error !== '' && isset($errorMessages[$error])): ?>
            <div class="alert error-message"><?= htmlspecialchars($errorMessages[$error]) ?></div>
          <?php endif; ?>

          <?php if (!$isClientPage): ?>
          <div class="portfolio-legacy" hidden><section class="manager-hero manager-hero-compact" aria-label="Resumo do monitoramento">
            <div class="manager-hero-copy">
              <div class="manager-greeting"><span class="manager-live-dot" aria-hidden="true"></span> <span data-manager-greeting-label>Bom dia</span>, <?= htmlspecialchars($currentUserName) ?> <span class="manager-wave" aria-hidden="true">✦</span></div>
              <div class="manager-clock" aria-live="polite"><strong data-manager-clock>--:--</strong><span>BRT</span></div>
              <p class="manager-date" data-manager-date>Carregando data local…</p>
            </div>
            <aside class="manager-status-widget">
              <div class="manager-status-radar" aria-hidden="true">
                <span class="manager-radar-contact is-near"></span>
                <span class="manager-radar-contact is-far"></span>
                <span class="manager-radar-center"></span>
              </div>
              <p class="manager-widget-kicker">Status da operação</p>
              <strong><?= $stats['priority_alerts'] > 0 ? 'Atenção necessária' : 'Monitoramento ativo' ?></strong>
              <span><?= $stats['open_alerts'] ?> alerta<?= $stats['open_alerts'] === 1 ? '' : 's' ?> aberto<?= $stats['open_alerts'] === 1 ? '' : 's' ?></span>
            </aside>
          </section>

          <section class="manager-monitor-toolbar" aria-label="Busca e indicadores">
            <form class="manager-monitor-search" method="get" action="manager-dashboard.php" role="search">
              <span aria-hidden="true">⌕</span>
              <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Pesquisar cliente ou grupo" aria-label="Pesquisar cliente ou grupo" />
              <button type="submit">Buscar</button>
            </form>
            <div class="manager-monitor-stats">
              <span><strong><?= $stats['clients'] ?></strong> clientes</span>
              <span><strong><?= $stats['groups'] ?></strong> grupos</span>
              <span><strong><?= $stats['pending_analysis'] ?></strong> pendentes para IA</span>
              <?php if ($stats['pending_analysis'] > 0): ?><button type="button" class="manager-ai-trigger" data-manager-analyze-pending>Processar IA</button><?php endif; ?>
            </div>
          </section>

          </div>
          <?php require __DIR__ . '/partials/client-portfolio.php'; ?>
          <section class="manager-team-activity-section" aria-label="Acompanhamento mensal da equipe">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Acompanhamento da equipe · <?= htmlspecialchars(date('m/Y', strtotime($teamActivity['period_key'] . '-01'))) ?></p>
                <h2>Reuniões e relatórios por gestor</h2>
              </div>
              <span class="manager-section-count"><?= (int) $teamActivity['client_count'] ?> cliente<?= (int) $teamActivity['client_count'] === 1 ? '' : 's' ?></span>
            </header>
            <p class="manager-team-activity-note">Os estados seguem as instruções cadastradas no prompt do agente. “Sem informação” significa que ainda não há classificação; silêncio no grupo não é tratado como pendência.</p>
            <?php if ($teamActivity['managers'] === []): ?>
              <article class="manager-inline-empty">Cadastre clientes ativos e atribua gestores para acompanhar a execução neste painel.</article>
            <?php else: ?>
              <div class="manager-team-activity-grid">
                <?php foreach ($teamActivity['managers'] as $managerActivity): ?>
                  <article class="manager-team-activity-card">
                    <header class="manager-team-activity-card-header">
                      <div>
                        <p class="eyebrow">Gestor</p>
                        <h3><?= htmlspecialchars((string) $managerActivity['manager_name']) ?></h3>
                      </div>
                      <span><?= (int) $managerActivity['client_count'] ?> cliente<?= (int) $managerActivity['client_count'] === 1 ? '' : 's' ?></span>
                    </header>
                    <div class="manager-team-activity-summary">
                      <div><strong><?= (int) $managerActivity['meetings_done'] ?>/<?= (int) $managerActivity['client_count'] ?></strong><span>reuniões feitas</span></div>
                      <div><strong><?= (int) $managerActivity['reports_done'] ?>/<?= (int) $managerActivity['client_count'] ?></strong><span>relatórios enviados</span></div>
                      <div><strong><?= (int) $managerActivity['meetings_not_done'] + (int) $managerActivity['reports_not_done'] ?></strong><span>itens pendentes</span></div>
                      <div><strong><?= (int) $managerActivity['meetings_unknown'] + (int) $managerActivity['reports_unknown'] ?></strong><span>sem informação</span></div>
                    </div>
                    <?php if (is_array($managerActivity['daily_digest'] ?? null)): ?>
                      <?php
                        $dailyDigest = $managerActivity['daily_digest'];
                        $digestAction = (string) ($dailyDigest['action_type'] ?? 'suggestion');
                        $digestActionLabel = $digestAction === 'manager_follow_up' ? 'Cobrança pelo prompt' : ($digestAction === 'notify_manager' ? 'Notificação pelo prompt' : 'Sugestão');
                        $digestDeliveryStatus = (string) ($dailyDigest['delivery_status'] ?? 'not_requested');
                        $digestWhatsAppLabel = match ($digestDeliveryStatus) {
                            'sent' => 'WhatsApp enviado ' . $formatDate($dailyDigest['whatsapp_sent_at'] ?? ''),
                            'pending' => 'WhatsApp aguardando envio',
                            'sending' => 'WhatsApp em processamento',
                            'failed' => 'Falha no WhatsApp: ' . (trim((string) ($dailyDigest['whatsapp_error'] ?? '')) ?: 'erro do provedor'),
                            'generation_error' => 'Falha ao gerar a avaliação diária',
                            default => 'Somente no painel',
                        };
                        $digestEvidence = json_decode((string) ($dailyDigest['evidence'] ?? ''), true);
                        $digestEvidence = is_array($digestEvidence) ? $digestEvidence : [];
                      ?>
                      <article class="manager-team-digest is-<?= htmlspecialchars($digestDeliveryStatus) ?>">
                        <header><span><?= htmlspecialchars($digestActionLabel) ?></span><small><?= htmlspecialchars($digestWhatsAppLabel) ?></small></header>
                        <h4><?= htmlspecialchars((string) ($dailyDigest['title'] ?? 'Avaliação diária')) ?></h4>
                        <?php if (trim((string) ($dailyDigest['generation_error'] ?? '')) !== ''): ?>
                          <p><?= htmlspecialchars((string) $dailyDigest['generation_error']) ?></p>
                        <?php else: ?>
                          <p><?= nl2br(htmlspecialchars((string) ($dailyDigest['summary'] ?? ''))) ?></p>
                        <?php endif; ?>
                        <?php if ($digestEvidence !== []): ?>
                          <details><summary>Evidências da avaliação</summary><ul>
                            <?php foreach (array_slice($digestEvidence, 0, 8) as $evidence): ?>
                              <?php if (is_scalar($evidence) && trim((string) $evidence) !== ''): ?><li><?= htmlspecialchars((string) $evidence) ?></li><?php endif; ?>
                            <?php endforeach; ?>
                          </ul></details>
                        <?php endif; ?>
                      </article>
                    <?php else: ?>
                      <p class="manager-team-digest-empty">A avaliação diária aparecerá aqui após a primeira execução do worker.</p>
                    <?php endif; ?>
                    <details class="manager-team-activity-details">
                      <summary>Ver clientes e evidências</summary>
                      <div class="manager-team-activity-client-list">
                        <?php foreach ($managerActivity['clients'] as $activityClient): ?>
                          <?php
                            $meetingEvidence = json_decode((string) $activityClient['meeting_evidence'], true);
                            $reportEvidence = json_decode((string) $activityClient['report_evidence'], true);
                            $meetingEvidence = is_array($meetingEvidence) ? $meetingEvidence : [];
                            $reportEvidence = is_array($reportEvidence) ? $reportEvidence : [];
                          ?>
                          <article class="manager-team-activity-client">
                            <header><strong><?= htmlspecialchars((string) $activityClient['name']) ?></strong><small><?= htmlspecialchars($activityClient['analyzed_at'] !== '' ? 'Analisado ' . $formatDate($activityClient['analyzed_at']) : 'Ainda sem análise neste mês') ?></small></header>
                            <div class="manager-team-activity-statuses">
                              <div><span>Reunião</span><strong class="is-<?= htmlspecialchars((string) $activityClient['meeting_status']) ?>"><?= htmlspecialchars($teamActivityLabel($activityClient['meeting_status'])) ?></strong></div>
                              <div><span>Relatório</span><strong class="is-<?= htmlspecialchars((string) $activityClient['report_status']) ?>"><?= htmlspecialchars($teamActivityLabel($activityClient['report_status'])) ?></strong></div>
                            </div>
                            <?php if ($meetingEvidence !== [] || $reportEvidence !== []): ?>
                              <ul>
                                <?php foreach (array_slice(array_merge($meetingEvidence, $reportEvidence), 0, 5) as $evidence): ?>
                                  <?php if (is_scalar($evidence) && trim((string) $evidence) !== ''): ?><li><?= htmlspecialchars((string) $evidence) ?></li><?php endif; ?>
                                <?php endforeach; ?>
                              </ul>
                            <?php endif; ?>
                          </article>
                        <?php endforeach; ?>
                      </div>
                    </details>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>

          <?php endif; ?>
          <?php if ($isClientPage): ?>
          <section class="manager-client-section">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Visão por cliente</p>
                <h2><?= $isClientPage ? 'Detalhes e configurações' : 'Carteira monitorada' ?></h2>
              </div>
              <?php if (!$isClientPage): ?>
              <div class="manager-section-actions">
                <span class="manager-section-count"><?= count($clients) ?> cliente<?= count($clients) === 1 ? '' : 's' ?></span>
                <div class="manager-view-toggle" role="group" aria-label="Formato da carteira">
                  <button type="button" class="is-active" data-manager-client-view="cards" aria-pressed="true" title="Visualizar em cards">Cards</button>
                  <button type="button" data-manager-client-view="list" aria-pressed="false" title="Visualizar em lista">Lista</button>
                </div>
              </div>
              <?php endif; ?>
            </header>

            <?php if (count($clients) === 0): ?>
              <article class="manager-empty-card automation-card">
                <div class="manager-empty-icon" aria-hidden="true">✦</div>
                <div>
                  <h3><?= $search !== '' ? 'Nenhum cliente encontrado' : 'Nenhum cliente cadastrado ainda' ?></h3>
                  <p><?= $search !== '' ? 'Tente outro nome de cliente ou grupo, ou limpe a busca.' : 'Cadastre um cliente e depois vincule a ele os grupos que chegarem pelo webhook do Pilot Status.' ?></p>
                </div>
                <?php if ($search !== ''): ?><a href="manager-dashboard.php">Limpar busca</a><?php else: ?><button type="button" data-open-dialog="manager-client">Cadastrar primeiro cliente</button><?php endif; ?>
              </article>
            <?php else: ?>
              <div class="manager-client-grid <?= $isClientPage ? 'manager-client-detail' : '' ?>" data-manager-client-grid data-view-mode="cards">
                <?php foreach ($clients as $client): ?>
                  <?php
                    $clientId = (int) ($client['id'] ?? 0);
                    $clientGroups = $groupsByClient[$clientId] ?? [];
                    $clientCampaignAlerts = $campaignAlertsByClient[$clientId] ?? [];
                    $clientCampaignReports = array_slice($campaignReportsByClient[$clientId] ?? [], 0, 4);
                    $clientStatus = $clientMonitorStatus($client);
                    $clientSync = $syncByClient[$clientId] ?? null;
                    $clientDelivery = $adsDeliveries[$clientId] ?? null;
                  ?>
                  <?php if (!$isClientPage): ?>
                  <article class="manager-client-list-row">
                    <div><small>Cliente</small><a class="manager-client-name-link" href="manager-client.php?id=<?= $clientId ?>"><?= htmlspecialchars((string) $client['name']) ?></a></div>
                    <div class="manager-client-list-groups"><small>Grupos</small><span><?= htmlspecialchars($clientGroups === [] ? 'Nenhum grupo vinculado' : implode(', ', array_column($clientGroups, 'name'))) ?></span></div>
                    <div><small>Alertas</small><span><?= (int) ($client['open_alerts'] ?? 0) ?></span></div>
                    <div><small>Última atividade</small><span><?= htmlspecialchars($formatDate($client['last_message_at'] ?? '')) ?></span></div>
                    <div><small>Gestor responsável</small><span><?= htmlspecialchars(trim((string) ($client['manager_name'] ?? '')) ?: 'Não definido') ?></span></div>
                    <?php require __DIR__ . '/partials/manager-client-menu.php'; ?>
                  </article>
                  <?php endif; ?>
                  <article class="manager-client-card is-<?= htmlspecialchars($clientStatus) ?>">
                    <header class="manager-client-card-header">
                      <div class="manager-client-avatar" aria-hidden="true"><?= htmlspecialchars($initials((string) $client['name'])) ?></div>
                      <div class="manager-client-heading">
                        <p class="manager-client-status"><span></span><?= $clientStatus === 'critical' ? 'Crítico' : ($clientStatus === 'attention' ? 'Atenção' : 'Normal') ?></p>
                        <h3><?= htmlspecialchars((string) $client['name']) ?></h3>
                        <span class="manager-client-manager">Gestor: <?= htmlspecialchars(trim((string) ($client['manager_name'] ?? '')) ?: 'Não definido') ?></span>
                      </div>
                      <?php require __DIR__ . '/partials/manager-client-menu.php'; ?>
                    </header>
                    <div class="manager-client-kpis">
                      <div><strong><?= (int) ($client['group_count'] ?? 0) ?></strong><span>grupos</span></div>
                      <div><strong><?= (int) ($client['open_alerts'] ?? 0) ?></strong><span>alertas</span></div>
                      <div><strong><?= htmlspecialchars($formatDate($client['last_message_at'] ?? '')) ?></strong><span>última atividade</span></div>
                    </div>
                    <?php if ($isAdmin): ?>
                      <form class="manager-client-manager-form" method="post" action="assign-manager-client.php">
                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                        <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                        <?php if ($isClientPage): ?><input type="hidden" name="return_to_client" value="1" /><input type="hidden" name="return_panel" value="manager" /><?php endif; ?>
                        <label for="manager-client-owner-<?= $clientId ?>">Gestor responsável</label>
                        <select id="manager-client-owner-<?= $clientId ?>" name="manager_user_id">
                          <option value="">Sem gestor definido</option>
                          <?php foreach ($activeManagers as $manager): ?>
                            <option value="<?= (int) $manager['id'] ?>" <?= (int) ($client['manager_user_id'] ?? 0) === (int) $manager['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $manager['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <button type="submit">Salvar</button>
                      </form>
                      <details class="manager-ad-account-editor" <?= $isClientPage && $openClientPanel === 'accounts' ? 'open' : '' ?>>
                        <summary>
                          Contas de anúncios
                          <span><?= trim((string) ($client['meta_ads_account_ids'] ?? '')) !== '' || trim((string) ($client['google_ads_customer_ids'] ?? '')) !== '' ? 'IDs cadastrados' : 'Configurar por cliente' ?></span>
                        </summary>
                        <form method="post" action="save-manager-ad-accounts.php">
                          <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                          <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                          <?php if ($isClientPage): ?><input type="hidden" name="return_to_client" value="1" /><input type="hidden" name="return_panel" value="accounts" /><?php endif; ?>
                          <label>
                            Meta Ads account ID
                            <input type="text" name="meta_ads_account_ids" value="<?= htmlspecialchars((string) ($client['meta_ads_account_ids'] ?? '')) ?>" placeholder="Um ou mais IDs, separados por vírgula" maxlength="500" inputmode="numeric" />
                          </label>
                          <label>
                            Google Ads Customer ID
                            <input type="text" name="google_ads_customer_ids" value="<?= htmlspecialchars((string) ($client['google_ads_customer_ids'] ?? '')) ?>" placeholder="Um ou mais IDs, separados por vírgula" maxlength="500" inputmode="numeric" />
                          </label>
                          <small>As credenciais globais ficam em Configurações. Use os IDs das contas deste cliente.</small>
                          <button type="submit">Salvar contas</button>
                        </form>
                      </details>
                      <details class="manager-ad-schedule-editor" <?= $isClientPage && $openClientPanel === 'schedule' ? 'open' : '' ?>>
                        <summary>
                          Envio automático do relatório
                          <span><?= !empty($client['ads_report_schedule_enabled']) ? 'Ativo' : 'Desativado' ?></span>
                        </summary>
                        <form method="post" action="save-manager-ads-schedule.php">
                          <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                          <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                          <?php if ($isClientPage): ?><input type="hidden" name="return_to_client" value="1" /><input type="hidden" name="return_panel" value="schedule" /><?php endif; ?>
                          <label class="manager-ad-schedule-toggle">
                            <input type="checkbox" name="enabled" value="1" <?= !empty($client['ads_report_schedule_enabled']) ? 'checked' : '' ?> />
                            Ativar envio para o gestor vinculado
                          </label>
                          <label for="manager-ads-frequency-<?= $clientId ?>">Período dos dados e quando enviar</label>
                          <select id="manager-ads-frequency-<?= $clientId ?>" name="frequency">
                            <option value="daily" <?= (string) ($client['ads_report_schedule_frequency'] ?? 'weekly') === 'daily' ? 'selected' : '' ?>>Dados de ontem · enviar todos os dias</option>
                            <option value="weekly" <?= (string) ($client['ads_report_schedule_frequency'] ?? 'weekly') === 'weekly' ? 'selected' : '' ?>>Dados dos últimos 7 dias · enviar toda semana</option>
                            <option value="monthly" <?= (string) ($client['ads_report_schedule_frequency'] ?? 'weekly') === 'monthly' ? 'selected' : '' ?>>Dados do mês anterior · enviar todo mês</option>
                          </select>
                          <small>No envio diário ou semanal, os dados terminam no dia anterior. No mensal, o relatório usa o mês anterior completo. Os dias abaixo só se aplicam às opções semanal e mensal.</small>
                          <label for="manager-ads-weekday-<?= $clientId ?>">Dia da semana (para envio semanal)</label>
                          <select id="manager-ads-weekday-<?= $clientId ?>" name="weekday">
                            <?php foreach ([1 => 'Segunda-feira', 2 => 'Terça-feira', 3 => 'Quarta-feira', 4 => 'Quinta-feira', 5 => 'Sexta-feira', 6 => 'Sábado', 7 => 'Domingo'] as $weekdayValue => $weekdayLabel): ?>
                              <option value="<?= $weekdayValue ?>" <?= (int) ($client['ads_report_schedule_weekday'] ?? 1) === $weekdayValue ? 'selected' : '' ?>><?= $weekdayLabel ?></option>
                            <?php endforeach; ?>
                          </select>
                          <label for="manager-ads-day-<?= $clientId ?>">Dia do mês (para envio mensal)</label>
                          <select id="manager-ads-day-<?= $clientId ?>" name="month_day">
                            <?php for ($scheduleDay = 1; $scheduleDay <= 28; $scheduleDay++): ?>
                              <option value="<?= $scheduleDay ?>" <?= (int) ($client['ads_report_schedule_day'] ?? 1) === $scheduleDay ? 'selected' : '' ?>>Dia <?= $scheduleDay ?></option>
                            <?php endfor; ?>
                          </select>
                          <label for="manager-ads-time-<?= $clientId ?>">Horário</label>
                          <input id="manager-ads-time-<?= $clientId ?>" type="time" name="time" value="<?= htmlspecialchars(substr((string) ($client['ads_report_schedule_time'] ?? '08:00:00'), 0, 5)) ?>" required />
                          <small>O horário segue o fuso configurado no CRM. O WhatsApp lista cada campanha com o resultado adequado ao objetivo, custo por resultado e investimento. O gestor precisa ter um WhatsApp válido cadastrado e o provedor conectado.</small>
                          <button type="submit">Salvar programação</button>
                        </form>
                      </details>
                      <?php if ($isAdmin): ?>
                        <section class="manager-ad-test-send" aria-label="Envio de teste do relatório">
                          <div class="manager-ad-test-heading">
                            <strong>Envio de teste</strong>
                            <span class="manager-ad-test-badge <?= !empty($client['ads_report_test_enabled']) ? 'is-active' : '' ?>"><?= !empty($client['ads_report_test_enabled']) ? 'Ativo' : 'Desativado' ?></span>
                          </div>
                          <p>Atualiza as métricas do período escolhido e envia ao gestor. A programação automática continua como está.</p>
                          <div class="manager-ad-test-actions">
                            <form method="post" action="manager-ads-test-send.php">
                              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                              <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                              <?php if ($isClientPage): ?><input type="hidden" name="return_to_client" value="1" /><input type="hidden" name="return_panel" value="reports" /><?php endif; ?>
                              <button class="manager-ad-test-toggle" type="submit" name="action" value="<?= !empty($client['ads_report_test_enabled']) ? 'disable' : 'enable' ?>"><?= !empty($client['ads_report_test_enabled']) ? 'Desativar testes' : 'Ativar testes' ?></button>
                            </form>
                            <?php if (!empty($client['ads_report_test_enabled'])): ?>
                            <form method="post" action="manager-ads-test-send.php">
                              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                              <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                              <?php if ($isClientPage): ?><input type="hidden" name="return_to_client" value="1" /><input type="hidden" name="return_panel" value="reports" /><?php endif; ?>
                              <label for="manager-ads-test-period-<?= $clientId ?>">Período do teste</label>
                              <select id="manager-ads-test-period-<?= $clientId ?>" name="period">
                                <option value="last7">Últimos 7 dias</option>
                                <option value="yesterday">Ontem</option>
                                <option value="month_to_date">Mês atual até ontem</option>
                                <option value="previous_month">Mês anterior</option>
                              </select>
                              <button class="manager-ad-test-primary" type="submit" name="action" value="send">Enviar teste agora</button>
                            </form>
                            <?php endif; ?>
                          </div>
                          <?php if (is_array($adsTestFeedback) && (int) ($adsTestFeedback['client_id'] ?? 0) === $clientId): ?>
                            <?php $testMessages = ['enabled' => 'Testes ativados.', 'disabled' => 'Testes desativados.', 'sent' => 'Relatório de teste enviado ao gestor.', 'failed' => 'Falha no envio de teste.', 'invalid' => 'Não foi possível executar o teste.']; ?>
                            <?php if (isset($testMessages[(string) ($adsTestFeedback['status'] ?? '')])): ?><small class="manager-ad-test-feedback" role="status"><?= htmlspecialchars($testMessages[(string) $adsTestFeedback['status']]) ?><?= trim((string) ($adsTestFeedback['detail'] ?? '')) !== '' ? ' ' . htmlspecialchars((string) $adsTestFeedback['detail']) : '' ?></small><?php endif; ?>
                          <?php endif; ?>
                        </section>
                      <?php endif; ?>
                    <?php endif; ?>
                    <?php if (is_array($clientDelivery)): ?>
                      <?php if ((string) ($clientDelivery['status'] ?? '') === 'sent'): ?>
                        <span class="manager-ads-delivery-status is-success">Último relatório enviado em <?= htmlspecialchars($formatDate($clientDelivery['sent_at'] ?? '')) ?></span>
                      <?php elseif ((string) ($clientDelivery['status'] ?? '') === 'failed'): ?>
                        <span class="manager-ads-delivery-status is-error">Falha no envio: <?= htmlspecialchars((string) ($clientDelivery['error_message'] ?? 'verifique o WhatsApp do gestor')) ?></span>
                      <?php elseif ((string) ($clientDelivery['status'] ?? '') === 'processing'): ?>
                        <span class="manager-ads-delivery-status">Envio do relatório em andamento</span>
                      <?php endif; ?>
                    <?php endif; ?>
                    <div class="manager-ads-client-status">
                      <strong>Campanhas</strong>
                      <?php if (is_array($clientSync)): ?>
                        <span class="<?= (string) ($clientSync['status'] ?? '') === 'completed' ? 'is-success' : 'is-error' ?>">
                          <?= (string) ($clientSync['status'] ?? '') === 'completed' ? 'Última atualização ' . htmlspecialchars($formatDate($clientSync['finished_at'] ?? '')) : 'Falha na última atualização' ?>
                        </span>
                        <?php if ((string) ($clientSync['status'] ?? '') !== 'completed' && trim((string) ($clientSync['error_message'] ?? '')) !== ''): ?><small><?= htmlspecialchars((string) $clientSync['error_message']) ?></small><?php endif; ?>
                      <?php else: ?>
                        <span>Aguardando primeira conexão</span>
                      <?php endif; ?>
                      <?php if ($isAdmin): ?>
                        <form method="post" action="sync-manager-ads.php">
                          <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                          <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                          <?php if ($isClientPage): ?><input type="hidden" name="return_to_client" value="1" /><input type="hidden" name="return_panel" value="reports" /><?php endif; ?>
                          <label class="visually-hidden" for="manager-ads-period-<?= $clientId ?>">Período do relatório</label>
                          <select id="manager-ads-period-<?= $clientId ?>" name="period">
                            <option value="last7">Últimos 7 dias</option>
                            <option value="month_to_date">Mês atual</option>
                            <option value="previous_month">Mês anterior</option>
                          </select>
                          <button type="submit">Atualizar e gerar relatório</button>
                        </form>
                      <?php endif; ?>
                    </div>
                    <section class="manager-client-operations" id="manager-campaign-reports" aria-label="Mensagens operacionais de <?= htmlspecialchars((string) $client['name']) ?>">
                      <header class="manager-client-operations-header">
                        <div class="manager-card-label">Mensagens operacionais</div>
                        <span><?= count($clientCampaignAlerts) ?> alerta<?= count($clientCampaignAlerts) === 1 ? '' : 's' ?> · <?= count($campaignReportsByClient[$clientId] ?? []) ?> relatório<?= count($campaignReportsByClient[$clientId] ?? []) === 1 ? '' : 's' ?></span>
                      </header>
                      <?php if ($clientCampaignAlerts !== [] || $clientCampaignReports !== []): ?>
                        <div class="manager-client-operational-list">
                          <?php foreach ($clientCampaignAlerts as $alert): ?>
                            <?php
                              $evidenceText = trim((string) ($alert['evidence'] ?? ''));
                              $severity = (string) ($alert['severity'] ?? 'medium');
                              $actionType = (string) ($alert['action_type'] ?? 'suggestion');
                              $actionLabel = $actionType === 'manager_follow_up' ? 'Ação para o gestor' : ($actionType === 'notify_manager' ? 'Notificar gestor' : 'Sugestão');
                              $whatsAppStatus = (int) ($alert['notify_whatsapp'] ?? 0) !== 1
                                ? 'WhatsApp desativado pelo agente'
                                : (trim((string) ($alert['whatsapp_sent_at'] ?? '')) !== ''
                                  ? 'WhatsApp enviado ' . $formatDate($alert['whatsapp_sent_at'])
                                  : 'WhatsApp pendente: ' . (trim((string) ($alert['whatsapp_error'] ?? '')) ?: 'aguardando envio'));
                            ?>
                            <details class="manager-client-operation is-alert">
                              <summary>
                                <span class="manager-operation-type is-<?= htmlspecialchars($severity) ?>">Alerta · <?= htmlspecialchars(strtoupper($severity)) ?></span>
                                <strong><?= htmlspecialchars((string) ($alert['title'] ?? 'Alerta de campanha')) ?></strong>
                                <time><?= htmlspecialchars($formatDate($alert['created_at'] ?? '')) ?></time>
                              </summary>
                              <div class="manager-client-operation-content">
                                <p><?= nl2br(htmlspecialchars((string) ($alert['description'] ?? ''))) ?></p>
                                <?php if ($evidenceText !== ''): ?><details class="manager-operation-evidence"><summary>Evidências da análise</summary><blockquote><?= nl2br(htmlspecialchars($evidenceText)) ?></blockquote></details><?php endif; ?>
                                <footer>
                                  <span><?= htmlspecialchars($actionLabel) ?> · Gestor: <?= htmlspecialchars(trim((string) ($alert['manager_name'] ?? '')) ?: 'não atribuído') ?> · <?= htmlspecialchars($whatsAppStatus) ?></span>
                                  <button type="button" class="manager-alert-resolve-button" data-manager-resolve-alert data-manager-alert-kind="campaign" data-alert-id="<?= (int) $alert['id'] ?>">Resolver</button>
                                </footer>
                              </div>
                            </details>
                          <?php endforeach; ?>
                          <?php foreach ($clientCampaignReports as $report): ?>
                            <?php
                              $reportHighlights = json_decode((string) ($report['highlights_json'] ?? '[]'), true);
                              $reportCampaigns = json_decode((string) ($report['metrics_json'] ?? '[]'), true);
                              $reportAlerts = json_decode((string) ($report['alerts_json'] ?? '[]'), true);
                              $reportHighlights = is_array($reportHighlights) ? $reportHighlights : [];
                              $reportCampaigns = is_array($reportCampaigns) ? $reportCampaigns : [];
                              $reportAlerts = is_array($reportAlerts) ? $reportAlerts : [];
                            ?>
                            <details class="manager-client-operation is-report">
                              <summary>
                                <span class="manager-operation-type">Desempenho</span>
                                <strong><?= htmlspecialchars($formatPeriod($report['date_from'] ?? '', $report['date_to'] ?? '')) ?></strong>
                                <span class="manager-operation-count"><?= count($reportAlerts) ?> alerta<?= count($reportAlerts) === 1 ? '' : 's' ?> · <?= count($reportCampaigns) ?> campanhas</span>
                              </summary>
                              <div class="manager-client-operation-content">
                                <p><?= nl2br(htmlspecialchars((string) ($report['report_summary'] ?? ''))) ?></p>
                                <?php $comparison = $comparisonsByClient[(int) $report['client_id']] ?? null; ?>
                                <?php if (is_array($comparison) && ($comparison['date_to'] ?? '') === ($report['date_to'] ?? '')): ?>
                                  <details class="manager-operation-evidence"><summary>Comparativo 7 · 14 · 28 dias</summary>
                                    <?php if (!empty($comparison['ai_summary'])): ?><p><?= nl2br(htmlspecialchars((string) $comparison['ai_summary'])) ?></p><?php endif; ?>
                                    <ul><?php foreach (array_slice($comparison['campaigns'] ?? [], 0, 30) as $comp): ?>
                                      <li><strong><?= htmlspecialchars((string) ($comp['campaign_name'] ?? 'Campanha')) ?></strong>
                                      <span><?= htmlspecialchars(strtoupper((string) ($comp['platform'] ?? ''))) ?> · <?= htmlspecialchars((string) ($comp['currency'] ?? '')) ?></span>
                                      <?php foreach ([7, 14, 28] as $days): $period = $comp['periods'][$days] ?? null; ?>
                                        <small><?= $days ?> dias: <?= is_array($period) ? htmlspecialchars($formatMetricNumber($period['spend'] ?? null, 2)) . ' investidos · ' . (int) ($period['clicks'] ?? 0) . ' cliques · ' . htmlspecialchars($formatMetricNumber($period['results'] ?? null, 2)) . ' resultados' : 'sem dados' ?></small>
                                      <?php endforeach; ?>
                                      <?php if (!empty($comp['changes'])): ?><small><?= count($comp['changes']) ?> alteração(ões) no histórico · autor não confirmado</small><?php endif; ?>
                                      </li><?php endforeach; ?></ul>
                                    <?php if (!empty($comparison['history_status'])): ?><p>Histórico parcial: <?= htmlspecialchars(implode(' · ', (array) $comparison['history_status'])) ?></p><?php endif; ?>
                                  </details>
                                <?php endif; ?>
                                <?php if ($reportHighlights !== []): ?><ul class="manager-operation-highlights"><?php foreach (array_slice($reportHighlights, 0, 4) as $highlight): ?><li><?= htmlspecialchars((string) $highlight) ?></li><?php endforeach; ?></ul><?php endif; ?>
                                <?php if ($reportCampaigns !== []): ?>
                                  <details class="manager-operation-evidence">
                                    <summary>Ver métricas das campanhas</summary>
                                    <ul><?php foreach (array_slice($reportCampaigns, 0, 8) as $campaignMetric): ?><?php if (!is_array($campaignMetric)) { continue; } ?><?php $currencyCode = trim((string) ($campaignMetric['currency'] ?? '')); ?><li><strong><?= htmlspecialchars((string) ($campaignMetric['campaign_name'] ?? 'Campanha')) ?></strong><span><?= htmlspecialchars(strtoupper((string) ($campaignMetric['platform'] ?? ''))) ?> · <?= (int) ($campaignMetric['impressions'] ?? 0) ?> impressões · <?= (int) ($campaignMetric['clicks'] ?? 0) ?> cliques · CTR <?= htmlspecialchars($formatMetricNumber($campaignMetric['ctr'] ?? null, 2)) ?>%</span><small>Investimento: <?= htmlspecialchars($formatMetricNumber($campaignMetric['spend'] ?? null, 2)) ?><?= $currencyCode !== '' ? ' ' . htmlspecialchars($currencyCode) : '' ?> · Conversões: <?= htmlspecialchars($formatMetricNumber($campaignMetric['conversions'] ?? null, 2)) ?></small></li><?php endforeach; ?></ul>
                                  </details>
                                <?php endif; ?>
                                <footer><span><?= count($reportCampaigns) ?> campanhas · atualizado <?= htmlspecialchars($formatDate($report['updated_at'] ?? '')) ?></span></footer>
                              </div>
                            </details>
                          <?php endforeach; ?>
                        </div>
                        <?php if (count($campaignReportsByClient[$clientId] ?? []) > count($clientCampaignReports)): ?>
                          <p class="manager-operations-empty">Exibindo os <?= count($clientCampaignReports) ?> relatórios mais recentes.</p>
                        <?php endif; ?>
                      <?php else: ?>
                        <p class="manager-operations-empty">Nenhum alerta ou relatório de campanha para este cliente.</p>
                      <?php endif; ?>
                      <div class="manager-client-groups">
                      <div class="manager-card-label">Grupos monitorados</div>
                      <?php if ($clientGroups === []): ?>
                        <p class="manager-no-groups">Nenhum grupo vinculado.</p>
                      <?php else: ?>
                        <?php foreach ($clientGroups as $group): ?>
                          <?php
                            $groupStatus = $groupMonitorStatus($group);
                            $groupSummary = trim((string) ($group['latest_ai_summary'] ?? ''));
                            $groupSummary = $groupSummary !== ''
                              ? 'IA: ' . $groupSummary
                              : $shortText($group['last_message_preview'] ?? '');
                            $indicatorLabel = $groupStatus === 'critical'
                              ? 'A IA identificou um problema neste grupo'
                              : ($groupStatus === 'attention' ? 'Análise pendente ou indisponível' : 'A IA não identificou problemas');
                          ?>
                          <div class="manager-group-row-wrap">
                            <a class="manager-group-row is-<?= htmlspecialchars($groupStatus) ?>" href="manager-group.php?id=<?= (int) $group['id'] ?>">
                              <span class="manager-group-row-icon" aria-hidden="true">⌁</span>
                              <span class="manager-group-row-content">
                                <strong><span class="manager-group-status-dot" title="<?= htmlspecialchars($indicatorLabel) ?>" aria-label="<?= htmlspecialchars($indicatorLabel) ?>"></span><?= htmlspecialchars((string) $group['name']) ?></strong>
                                <small><?= htmlspecialchars($shortText($groupSummary)) ?></small>
                              </span>
                              <span class="manager-group-row-meta"><b><?= (int) ($group['open_alerts'] ?? 0) ?></b><time><?= htmlspecialchars($formatDate($group['last_message_at'] ?? '')) ?></time></span>
                            </a>
                            <?php if ((int) ($group['latest_open_alert_id'] ?? 0) > 0): ?>
                              <button type="button" class="manager-alert-resolve-button" data-manager-resolve-alert data-alert-id="<?= (int) $group['latest_open_alert_id'] ?>">Resolver</button>
                            <?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                      <?php endif; ?>
                      </div>
                    </section>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>

          <?php endif; ?>
          <?php if (!$isClientPage): ?>
          <section class="manager-unassigned-section">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Configuração</p>
                <h2>Grupos aguardando vínculo</h2>
              </div>
              <span class="manager-section-count"><?= count($unassignedGroups) ?></span>
            </header>
            <?php if ($unassignedGroups === []): ?>
              <article class="manager-inline-empty">Quando o Pilot Status enviar uma mensagem de grupo, ela aparecerá aqui para ser vinculada a um cliente.</article>
            <?php else: ?>
              <div class="manager-unassigned-list">
                <?php foreach ($unassignedGroups as $group): ?>
                  <article class="manager-unassigned-row">
                    <div>
                      <strong><?= htmlspecialchars((string) $group['name']) ?></strong>
                      <span><?= (int) ($group['message_count'] ?? 0) ?> mensagem<?= (int) ($group['message_count'] ?? 0) === 1 ? '' : 'ns' ?> · <?= htmlspecialchars($formatDate($group['last_message_at'] ?? '')) ?></span>
                    </div>
                    <form method="post" action="link-manager-group.php" class="manager-link-form">
                      <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                      <input type="hidden" name="group_id" value="<?= (int) $group['id'] ?>" />
                      <label class="visually-hidden" for="manager-client-<?= (int) $group['id'] ?>">Cliente do grupo</label>
                      <select id="manager-client-<?= (int) $group['id'] ?>" name="client_id" required>
                        <option value="">Vincular a…</option>
                        <?php foreach ($activeClients as $client): ?>
                          <option value="<?= (int) $client['id'] ?>"><?= htmlspecialchars((string) $client['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit">Vincular</button>
                    </form>
                    <button type="button" class="manager-create-link-button" data-open-dialog="manager-client" data-manager-group-id="<?= (int) $group['id'] ?>" data-manager-group-name="<?= htmlspecialchars((string) $group['name'], ENT_QUOTES, 'UTF-8') ?>">Cadastrar cliente e vincular</button>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>

          <div class="utility-dialog" data-dialog="manager-client" hidden>
            <div class="utility-dialog-card">
              <header class="utility-dialog-header">
                <div><p class="eyebrow">Carteira</p><h2>Novo cliente</h2></div>
                <button class="modal-close" type="button" data-close-dialog>×</button>
              </header>
              <form class="utility-form" method="post" action="save-manager-client.php">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                <input type="hidden" name="group_id" value="" data-manager-group-id-field />
                <p class="manager-modal-context" data-manager-client-context hidden>Este cliente será vinculado ao grupo <strong data-manager-group-name-label></strong>.</p>
                <label class="field-wide">Nome do cliente<input type="text" name="name" maxlength="180" required placeholder="Ex: Empresa ABC" /></label>
                <label class="field-wide">Referência interna <span class="manager-field-hint">Opcional</span><input type="text" name="external_ref" maxlength="120" placeholder="Ex: código ou identificador interno" /></label>
                <?php if ($isAdmin): ?>
                  <label class="field-wide">Gestor responsável <span class="manager-field-hint">Opcional</span>
                    <select name="manager_user_id">
                      <option value="">Sem gestor definido</option>
                      <?php foreach ($activeManagers as $manager): ?>
                        <option value="<?= (int) $manager['id'] ?>"><?= htmlspecialchars((string) $manager['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <?php if ($activeManagers === []): ?><small class="manager-form-help">Ainda não há gestores ativos. Use “Cadastrar gestor” para criar o primeiro acesso.</small><?php endif; ?>
                <?php endif; ?>
                <button type="submit" data-manager-client-submit>Salvar cliente</button>
              </form>
            </div>
          </div>
          <?php endif; ?>
        </main>
      </div>
    </div>
    <script src="./assets/crm.js?v=20260911-coach-v5"></script>
    <script src="./assets/manager-dashboard.js?v=20261030-clean-layout-v1"></script>
    <script src="./assets/crm-navigation.js?v=20261122-sidebar-unified-v1"></script>
  </body>
</html>
