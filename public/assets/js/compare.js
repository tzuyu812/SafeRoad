(async () => {
  'use strict';
  const { cfg, $, api, loadDemo, options, draw } = window.SR;
  const opt = await options();
  const lists = { year: opt.years, city: opt.cities.map((c) => c.name) };
  const mode = () => document.querySelector('input[name="mode"]:checked').value;

  function renderItems() {
    $('items').replaceChildren(...lists[mode()].map((value, i) => {
      const label = document.createElement('label');
      label.className = 'me-3';
      const box = Object.assign(document.createElement('input'), { type: 'checkbox', value, checked: i < 3 });
      label.append(box, ` ${value}`);
      return label;
    }));
  }

  async function mockCompare(items) {
    const { accidents } = await loadDemo();
    const groups = items.map((v) => accidents.filter((a) => String(a[mode()]) === v));
    const total = (key) => groups.map((g) => g.reduce((s, a) => s + a[key], 0));
    return { labels: items, series: { accidents: groups.map((g) => g.length), deaths: total('deaths'), injuries: total('injuries') } };
  }

  async function run() {
    const items = [...document.querySelectorAll('#items input:checked')].map((b) => b.value);
    $('compareHint').textContent = items.length < 2 ? '請至少選兩項' : '';
    if (items.length < 2) return;
    if (mode() === 'year') items.sort();
    const data = cfg.mock ? await mockCompare(items)
      : await api(`compare.php?${new URLSearchParams({ mode: mode(), items: items.join(',') })}`);
    draw('c-count', 'bar', data.labels, [{ label: '事故件數', data: data.series.accidents }]);
    draw('c-casualty', 'bar', data.labels, [
      { label: '死亡', data: data.series.deaths }, { label: '受傷', data: data.series.injuries },
    ]);
  }

  document.querySelectorAll('input[name="mode"]').forEach((r) => r.addEventListener('change', () => { renderItems(); run(); }));
  $('compareForm').addEventListener('submit', (ev) => { ev.preventDefault(); run(); });
  renderItems();
  run();
})();
