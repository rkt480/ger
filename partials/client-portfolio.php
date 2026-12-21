<?php
$attentionCount = 0;
foreach ($clients as $portfolioClient) {
    if ($clientMonitorStatus($portfolioClient) !== 'normal') $attentionCount++;
}
?>
<section class="portfolio" aria-label="Carteira de clientes" data-portfolio>
  <div class="portfolio-stats">
    <div><span class="portfolio-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.9M16 3.2a4 4 0 0 1 0 7.6"/></svg></span><section><strong><?= (int) $stats['clients'] ?></strong><span>Clientes monitorados</span></section></div>
    <div><span class="portfolio-stat-icon is-warning" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 4.3 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.3a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4m0 4h.01"/></svg></span><section><strong><?= $attentionCount ?></strong><span>Precisam de atenção nesta lista</span></section></div>
    <div><span class="portfolio-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/></svg></span><section><strong><?= (int) $stats['groups'] ?></strong><span>Grupos monitorados</span></section></div>
  </div>
  <div class="portfolio-layout">
    <div class="portfolio-table-panel">
      <form class="portfolio-filters" method="get" action="manager-dashboard.php" role="search">
        <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Buscar cliente ou grupo" aria-label="Buscar cliente ou grupo" />
        <button type="submit">Buscar</button>
        <select data-portfolio-filter aria-label="Filtrar status"><option value="all">Todos os status</option><option value="normal">Normal</option><option value="attention">Atenção</option><option value="critical">Crítico</option></select>
      </form>
      <div class="portfolio-bulk-bar">
        <details class="portfolio-bulk-picker">
          <summary>Selecionar clientes</summary>
          <div class="portfolio-bulk-popover">
            <label><input type="checkbox" data-select-all /> Selecionar todos da lista</label>
            <div class="portfolio-bulk-options">
              <?php foreach ($clients as $pc): ?><label><input type="checkbox" data-bulk-client="<?= (int) $pc['id'] ?>" /> <?= htmlspecialchars((string) $pc['name']) ?></label><?php endforeach; ?>
            </div>
          </div>
        </details>
        <span data-bulk-count>Nenhum selecionado</span>
        <button type="button" data-bulk-resolve disabled>Resolver alertas</button>
        <span data-bulk-feedback role="status"></span>
      </div>
      <div class="portfolio-scroll"><table class="portfolio-table"><thead><tr><th>Cliente</th><th>Gestor</th><th>Status</th><th>Grupos</th><th>Alertas</th><th>Última atividade</th></tr></thead><tbody>
      <?php foreach ($clients as $pc): $pid = (int) $pc['id']; $ps = $clientMonitorStatus($pc); $pl = $ps === 'critical' ? 'Crítico' : ($ps === 'attention' ? 'Atenção' : 'Normal'); ?>
        <tr data-portfolio-row="<?= $pid ?>" data-status="<?= htmlspecialchars($ps) ?>">
          <td><button type="button" class="portfolio-select" data-select-client="<?= $pid ?>"><span class="portfolio-avatar"><?= htmlspecialchars($initials((string) $pc['name'])) ?></span><?= htmlspecialchars((string) $pc['name']) ?></button></td>
          <td><?= htmlspecialchars(trim((string) ($pc['manager_name'] ?? '')) ?: 'Não definido') ?></td>
          <td><span class="portfolio-status is-<?= htmlspecialchars($ps) ?>"><?= htmlspecialchars($pl) ?></span></td>
          <td><?= (int) ($pc['group_count'] ?? 0) ?></td><td><?= (int) ($pc['open_alerts'] ?? 0) ?></td><td><?= htmlspecialchars($formatDate($pc['last_message_at'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <p data-portfolio-empty <?= $clients !== [] ? 'hidden' : '' ?>>Nenhum cliente encontrado. Ajuste a busca ou cadastre um cliente.</p>
    </div>
    <aside class="portfolio-preview" aria-label="Resumo do cliente selecionado" aria-live="polite">
      <?php foreach ($clients as $pc): $pid = (int) $pc['id']; $ps = $clientMonitorStatus($pc); ?>
        <div data-client-preview="<?= $pid ?>" hidden>
          <div class="portfolio-preview-head"><span class="portfolio-avatar"><?= htmlspecialchars($initials((string) $pc['name'])) ?></span><div><h3><?= htmlspecialchars((string) $pc['name']) ?></h3><span class="portfolio-status is-<?= htmlspecialchars($ps) ?>"><?= $ps === 'critical' ? 'Crítico' : ($ps === 'attention' ? 'Atenção' : 'Normal') ?></span></div></div>
          <div class="portfolio-preview-metrics"><div><small>Gestor</small><strong><?= htmlspecialchars(trim((string) ($pc['manager_name'] ?? '')) ?: 'Não definido') ?></strong></div><div><small>Alertas</small><strong><?= (int) ($pc['open_alerts'] ?? 0) ?></strong></div></div>
          <?php $previewAlerts = $campaignAlertsByClient[$pid] ?? []; ?>
          <?php if ($previewAlerts !== []): ?>
            <h4>Alertas de campanha</h4>
            <ul class="portfolio-alert-list">
              <?php foreach ($previewAlerts as $pa): ?><li><?= htmlspecialchars((string) ($pa['title'] ?? 'Alerta de campanha')) ?></li><?php endforeach; ?>
            </ul>
          <?php else: ?>
            <h4>Alertas de campanha</h4>
            <p>Nenhum alerta ativo de campanha disponível.</p>
          <?php endif; ?>
          <h4>Atividade recente</h4><p><?= htmlspecialchars($formatDate($pc['last_message_at'] ?? '')) ?></p>
          <h4>Grupos monitorados</h4>
          <?php $previewGroups = $groupsByClient[$pid] ?? []; ?>
          <?php if ($previewGroups === []): ?>
            <p>Nenhum grupo vinculado.</p>
          <?php else: ?>
            <div class="portfolio-group-list">
              <?php foreach ($previewGroups as $pg): ?>
                <?php $groupSummary = trim((string) ($pg['latest_ai_summary'] ?? '')); ?>
                <article class="portfolio-group-summary">
                  <a href="manager-group.php?id=<?= (int) $pg['id'] ?>"><?= htmlspecialchars((string) $pg['name']) ?></a>
                  <small><?= (int) ($pg['open_alerts'] ?? 0) ?> alertas · <?= htmlspecialchars($formatDate($pg['last_message_at'] ?? '')) ?></small>
                  <?php if ($groupSummary !== ''): ?>
                    <p><?= htmlspecialchars($shortText($groupSummary)) ?></p>
                  <?php else: ?>
                    <p>Sem resumo de IA disponível.</p>
                    <?php if (trim((string) ($pg['last_message_preview'] ?? '')) !== ''): ?>
                      <p>Última mensagem: <?= htmlspecialchars($shortText($pg['last_message_preview'])) ?></p>
                    <?php endif; ?>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <a class="portfolio-open" href="manager-client.php?id=<?= $pid ?>">Abrir cliente</a>
        </div>
      <?php endforeach; ?>
      <p data-preview-empty>Selecione um cliente para ver o resumo.</p>
    </aside>
  </div>
</section>
