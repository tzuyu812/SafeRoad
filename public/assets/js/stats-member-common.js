/** 統計、比較、會員中心共用程式。API 格式見 docs/api/stats.md。 */
window.SR = (() => {
  'use strict';
  const cfg = window.SAFEROAD_CONFIG;
  const $ = (id) => document.getElementById(id);

  function showError(message) {
    $('pageError').textContent = message;
    $('pageError').hidden = false;
  }

  // 回應格式：{ok:true,data} 或 {ok:false,error:{code,message}}
  async function api(path, { method = 'GET', body, headers = {} } = {}) {
    $('pageError').hidden = true;
    try {
      const res = await fetch(cfg.apiBase + path, {
        method,
        headers: {
          Accept: 'application/json',
          ...(body && { 'Content-Type': 'application/json' }),
          ...(method.toUpperCase() !== 'GET' && cfg.csrfToken
            ? { 'X-CSRF-TOKEN': cfg.csrfToken }
            : {}),
          ...headers,
        },
        body: body && JSON.stringify(body),
      });
      if (res.status === 401) {
        window.location.href = `login.php?back=${encodeURIComponent(window.location.pathname.split('/').pop())}`;
      }
      const json = await res.json().catch(() => null);
      if (!json || !json.ok) throw new Error(json?.error?.message || `HTTP ${res.status}`);
      return json.data;
    } catch (err) {
      showError(`請求失敗：${err.message}`);
      throw err;
    }
  }

  let demo;
  const loadDemo = () => {
    demo ||= fetch(cfg.mockData).then((r) => r.json()).catch((err) => {
      showError('無法讀取示範資料');
      throw err;
    });
    return demo;
  };
  const options = async () => (cfg.mock ? (await loadDemo()).options : api('options.php'));

  function addOptions(select, values) {
    values.forEach((v) => select.add(new Option(v, v)));
  }

  const charts = {};
  function draw(id, type, labels, datasets) {
    charts[id]?.destroy();
    charts[id] = new Chart($(id), {
      type,
      data: { labels, datasets },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: datasets.length > 1 || type === 'doughnut' } },
      },
    });
  }

  return { cfg, $, api, loadDemo, options, addOptions, draw, showError };
})();
