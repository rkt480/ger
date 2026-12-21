(() => {
  const root = document.querySelector('[data-portfolio]');
  if (!root) return;
  const rows = [...root.querySelectorAll('[data-portfolio-row]')];
  const previews = [...root.querySelectorAll('[data-client-preview]')];
  const filter = root.querySelector('[data-portfolio-filter]');
  function select(id) {
    rows.forEach(row => {
      const active = row.dataset.portfolioRow === id;
      row.classList.toggle('selected', active);
      row.querySelector('button').setAttribute('aria-pressed', String(active));
    });
    previews.forEach(p => { p.hidden = p.dataset.clientPreview !== id; });
    root.querySelector('[data-preview-empty]').hidden = Boolean(id);
  }
  rows.forEach(row => row.querySelector('button').addEventListener('click', () => select(row.dataset.portfolioRow)));
  function applyFilter() {
    rows.forEach(row => { row.hidden = filter.value !== 'all' && row.dataset.status !== filter.value; });
    const visible = rows.filter(row => !row.hidden);
    root.querySelector('[data-portfolio-empty]').hidden = visible.length > 0;
    const selected = visible.find(row => row.classList.contains('selected')) || visible[0];
    select(selected ? selected.dataset.portfolioRow : '');
  }
  filter.addEventListener('change', applyFilter);
  applyFilter();
})();

(() => {
  const root = document.querySelector('[data-portfolio]');
  if (!root) return;
  const picker = root.querySelector('.portfolio-bulk-picker');
  const boxes = [...root.querySelectorAll('[data-bulk-client]')];
  const all = root.querySelector('[data-select-all]');
  const action = root.querySelector('[data-bulk-resolve]');
  const count = root.querySelector('[data-bulk-count]');
  const feedback = root.querySelector('[data-bulk-feedback]');
  const update = () => {
    const n = boxes.filter(b => b.checked).length;
    all.checked = boxes.length > 0 && n === boxes.length;
    all.indeterminate = n > 0 && n < boxes.length;
    count.textContent = n ? `${n} selecionado${n === 1 ? '' : 's'}` : 'Nenhum selecionado';
    action.disabled = n === 0;
  };
  all.addEventListener('change', () => { boxes.forEach(b => { b.checked = all.checked; }); update(); });
  boxes.forEach(b => b.addEventListener('change', update));
  document.addEventListener('click', e => { if (!picker.contains(e.target)) picker.open = false; });
  picker.addEventListener('keydown', e => { if (e.key === 'Escape') { picker.open = false; picker.querySelector('summary').focus(); } });
  action.addEventListener('click', async () => {
    const ids = boxes.filter(b => b.checked).map(b => Number(b.dataset.bulkClient));
    if (!ids.length || !window.confirm(`Resolver todos os alertas ativos de grupos e campanhas dos ${ids.length} cliente(s) selecionado(s)?`)) return;
    action.disabled = true;
    picker.querySelector('summary').setAttribute('aria-disabled', 'true');
    boxes.forEach(b => { b.disabled = true; });
    all.disabled = true;
    feedback.textContent = 'Resolvendo alertas…';
    try {
      const body = new FormData();
      body.set('client_ids', JSON.stringify(ids));
      const response = await fetch('./api/manager-resolve-clients.php', { method: 'POST', body, headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content } });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(`${data.error || 'Falha ao resolver.'} ${data.resolved || 0} resolvidos.`);
      sessionStorage.setItem('portfolio-bulk-result', `${data.resolved} alertas resolvidos.`);
      location.reload();
    } catch (error) {
      feedback.textContent = error.message;
      boxes.forEach(b => { b.disabled = false; });
      all.disabled = false;
      picker.querySelector('summary').removeAttribute('aria-disabled');
      update();
    }
  });
  const result = sessionStorage.getItem('portfolio-bulk-result');
  if (result) { feedback.textContent = result; sessionStorage.removeItem('portfolio-bulk-result'); }
  update();
})();
