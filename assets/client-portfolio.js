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
