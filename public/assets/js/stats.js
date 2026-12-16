(async () => {
  'use strict';
  const { cfg, $, api, loadDemo, options, addOptions, draw } = window.SR;
  const sum = (rows, key) => rows.reduce((s, r) => s + r[key], 0);

  // 示範模式：用 demo-data.json 在瀏覽器計算，與地圖的數字一致
  async function mockStats(year, city) {
    const { accidents, options: opt } = await loadDemo();
    const rows = accidents.filter((a) => (!year || a.year === Number(year)) && (!city || a.city === city));
    const group = (labels, test) => ({ labels, values: labels.map((l, i) => rows.filter((r) => test(r, l, i)).length) });
    const majors = [...new Set(opt.party_types.map((t) => t.major))];
    const cities = opt.cities.map((c) => c.name)
      .map((name) => [name, rows.filter((r) => r.city === name).length])
      .sort((a, b) => b[1] - a[1]);
    const a1 = rows.filter((r) => r.severity === 'A1').length;
    return {
      summary: { total: rows.length, a1, a2: rows.length - a1, deaths: sum(rows, 'deaths'), injuries: sum(rows, 'injuries') },
      monthly: group(Array.from({ length: 12 }, (_, i) => `${i + 1}月`), (r, _, i) => Number(r.occurred_at.slice(5, 7)) === i + 1),
      hour: group(['00–06', '06–12', '12–18', '18–24'], (r, _, i) => Math.floor(r.hour / 6) === i),
      party: group(majors, (r, major) => r.parties.some((id) => opt.party_types.find((t) => t.id === id)?.major === major)),
      weather: group(opt.weather.map((w) => w.name), (r, _, i) => r.weather === opt.weather[i].id),
      city: { labels: cities.map((c) => c[0]), values: cities.map((c) => c[1]) },
    };
  }

  async function refresh() {
    const year = $('s-year').value;
    const city = $('s-city').value;
    const data = cfg.mock ? await mockStats(year, city) : await api(`stats.php?${new URLSearchParams({ year, city })}`);
    $('statsResults').hidden = false;
    ['total', 'a1', 'a2'].forEach((k) => { $(`k-${k}`).textContent = Number(data.summary[k]).toLocaleString('zh-TW'); });
    const types = { monthly: 'line', hour: 'bar', party: 'bar', weather: 'doughnut', city: 'bar' };
    Object.entries(types).forEach(([key, type]) => {
      draw(`c-${key}`, type, data[key].labels, [{ label: '件數', data: data[key].values }]);
    });
  }


  async function loadStats(initialize = false) {
    const controls = [$('s-year'), $('s-city')];
    controls.forEach((control) => { control.disabled = true; });
    $('statsLoading').hidden = false;
    $('statsResults').hidden = true;
    $('pageError').hidden = true;
    try {
      if (initialize) {
        const opt = await options();
        addOptions($('s-year'), opt.years);
        addOptions($('s-city'), opt.cities.map((c) => c.name));
      }
      await refresh();
    } catch (err) {
      $('statsResults').hidden = true;
      window.SR.showError('無法載入統計資料：' + err.message);
    } finally {
      $('statsLoading').hidden = true;
      controls.forEach((control) => { control.disabled = false; });
    }
  }

  $('statsForm').addEventListener('change', () => loadStats());
  await loadStats(true);
})();
