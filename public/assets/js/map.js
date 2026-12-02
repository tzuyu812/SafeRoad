/**
 * 首頁事故地圖（負責：鄭羽珊）
 *
 * 主要流程：
 *   1. 載入篩選選項（api/options.php）並填入左側篩選面板。
 *   2. 地圖每次移動或縮放後，依目前範圍與篩選條件向 api/accidents.php 要資料：
 *      - 縮小時（zoom ≤ 14）：mode=grid，顯示區域統計圓點；
 *      - 放大時（zoom ≥ 15）：mode=points，顯示個別事故並群聚。
 *   3. 點選事故標記時，向 api/accident_detail.php 取得詳細資訊。
 *   4. 「標記／熱力圖」切換顯示方式。
 *
 * API 格式見 docs/api/accidents.md。
 */
(() => {
  'use strict';

  const cfg = window.SAFEROAD_CONFIG;
  const api = cfg.mock ? window.createMockApi(cfg.mockData) : createHttpApi(cfg.apiBase);

  const TAIWAN_BOUNDS = [[21.85, 119.95], [25.35, 122.05]];
  const MAX_POINTS = 5000;  // 放大模式最多載入幾筆
  const PER_PAGE = 1000;
  const FILTER_KEYS = ['year', 'city', 'district', 'severity', 'hour_from', 'hour_to', 'weather', 'party_type'];

  // ---------- 狀態 ----------
  const state = {
    options: null,
    filters: {},          // 目前套用中的篩選條件（與網址同步）
    viewMode: 'markers',  // markers | heat
    dataMode: null,       // grid | points（最近一次載入的資料）
    request: null,        // 進行中的請求，用來取消舊請求
    gridMax: 1,           // 區域統計圓點大小的基準
  };

  // ---------- 畫面元素 ----------
  const $ = (id) => document.getElementById(id);
  const form = $('filterForm');
  const fields = {
    year: $('f-year'), city: $('f-city'), district: $('f-district'), party: $('f-party'),
    a1: $('f-a1'), a2: $('f-a2'), time: $('f-time'), weather: $('f-weather'),
  };

  // ---------- 地圖 ----------
  const map = L.map('map', { preferCanvas: true, minZoom: 6, maxZoom: 18 });
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
  }).addTo(map);
  map.fitBounds(TAIWAN_BOUNDS);

  // 區域統計圓點也做群聚：靠太近的格子合併，數字相加
  const gridLayer = L.markerClusterGroup({
    showCoverageOnHover: false,
    maxClusterRadius: 45,
    iconCreateFunction: gridClusterIcon,
  });
  const clusterLayer = L.markerClusterGroup({
    showCoverageOnHover: false,
    spiderfyOnMaxZoom: true,
    disableClusteringAtZoom: 18,
    maxClusterRadius: 50,
    chunkedLoading: true,
    iconCreateFunction: clusterIcon,
  });
  // 熱力圖每次有新資料就重建一層（leaflet.heat 不在地圖上時無法更新，直接重建最穩定）
  const HEAT_OPTIONS = {
    radius: 22,
    blur: 18,
    maxZoom: 16,
    minOpacity: 0.35,
    gradient: { 0.2: '#3b6fd1', 0.4: '#43b2a6', 0.6: '#e9d43a', 0.8: '#f08a24', 1: '#c62828' },
  };
  let heatLayer = L.heatLayer([], HEAT_OPTIONS);

  function setHeat(points, max) {
    if (map.hasLayer(heatLayer)) map.removeLayer(heatLayer);
    heatLayer = L.heatLayer(points, { ...HEAT_OPTIONS, max });
  }

  const legend = L.control({ position: 'bottomleft' });
  legend.onAdd = () => L.DomUtil.create('div', 'map-legend');
  legend.addTo(map);

  // ---------- API ----------
  function createHttpApi(base) {
    async function get(path, params, signal) {
      const url = new URL(base + path, window.location.href);
      Object.entries(params || {}).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value);
      });
      const res = await fetch(url, { signal, headers: { Accept: 'application/json' } });
      let body;
      try {
        body = await res.json();
      } catch (err) {
        throw new Error(`伺服器回應格式錯誤（HTTP ${res.status}）`);
      }
      if (!body.ok) throw new Error((body.error && body.error.message) || `請求失敗（HTTP ${res.status}）`);
      return body.data;
    }
    return {
      options: () => get('options.php'),
      accidents: (params, signal) => get('accidents.php', params, signal),
      detail: (id) => get('accident_detail.php', { id }),
    };
  }

  // ---------- 小工具 ----------
  function escapeHtml(text) {
    return String(text ?? '').replace(/[&<>"']/g, (ch) => (
      { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]
    ));
  }

  const formatNumber = (n) => Number(n).toLocaleString('zh-TW');

  function shortCount(n) {
    if (n >= 10000) return `${Math.round(n / 1000)}k`;
    if (n >= 1000) return `${(n / 1000).toFixed(1)}k`;
    return String(n);
  }

  function debounce(fn, ms) {
    let timer;
    return (...args) => {
      clearTimeout(timer);
      timer = setTimeout(() => fn(...args), ms);
    };
  }

  function showToast(message) {
    $('toastBody').textContent = message;
    bootstrap.Toast.getOrCreateInstance($('toast'), { delay: 4000 }).show();
  }

  function setLoading(isLoading) {
    $('mapLoading').hidden = !isLoading;
  }

  // 依縮放等級決定要逐筆或區域統計（與 docs/api/accidents.md 的對照表一致）
  function requestModeFor(zoom) {
    if (zoom <= 8) return { mode: 'grid', precision: 1 };
    if (zoom <= 12) return { mode: 'grid', precision: 2 };
    if (zoom <= 14) return { mode: 'grid', precision: 3 };
    return { mode: 'points' };
  }

  // ---------- 篩選面板 ----------
  function fillSelect(select, items, toOption) {
    items.forEach((item) => {
      const [value, label] = toOption(item);
      select.add(new Option(label, value));
    });
  }

  function fillOptions(options) {
    fillSelect(fields.year, options.years, (y) => [y, `${y} 年`]);
    fillSelect(fields.city, options.cities, (c) => [c.name, c.name]);
    fillSelect(fields.weather, options.weather, (w) => [w.id, w.name]);

    // 車種依大類別分組
    const groups = new Map();
    options.party_types.forEach((type) => {
      if (!groups.has(type.major)) {
        const group = document.createElement('optgroup');
        group.label = type.major;
        groups.set(type.major, group);
        fields.party.append(group);
      }
      groups.get(type.major).append(new Option(type.name, type.id));
    });
  }

  function fillDistricts(cityName, selected = '') {
    const select = fields.district;
    select.length = 1;  // 只留「全部鄉鎮市區」
    const city = (state.options?.cities || []).find((c) => c.name === cityName);
    if (city) fillSelect(select, city.districts, (d) => [d, d]);
    select.disabled = !city;
    select.value = city && city.districts.includes(selected) ? selected : '';
  }

  // 把篩選條件填回表單
  function writeForm(filters) {
    fields.year.value = filters.year || '';
    fields.city.value = filters.city || '';
    fillDistricts(fields.city.value, filters.district);
    fields.party.value = filters.party_type || '';
    fields.weather.value = filters.weather || '';

    const severity = (filters.severity || 'A1,A2').split(',');
    fields.a1.checked = severity.includes('A1');
    fields.a2.checked = severity.includes('A2');

    const time = filters.hour_from !== undefined && filters.hour_from !== ''
      ? `${filters.hour_from}-${filters.hour_to}` : '';
    if (time && ![...fields.time.options].some((o) => o.value === time)) {
      fields.time.add(new Option(`${filters.hour_from}:00–${filters.hour_to}:00`, time));
    }
    fields.time.value = time;
  }

  // 從表單讀出篩選條件；未選的項目不放進去
  function readForm() {
    const filters = {};
    if (fields.year.value) filters.year = fields.year.value;
    if (fields.city.value) filters.city = fields.city.value;
    if (fields.city.value && fields.district.value) filters.district = fields.district.value;
    if (fields.party.value) filters.party_type = fields.party.value;
    if (fields.weather.value) filters.weather = fields.weather.value;
    filters.severity = [fields.a1.checked && 'A1', fields.a2.checked && 'A2'].filter(Boolean).join(',');
    if (fields.time.value) {
      const [from, to] = fields.time.value.split('-');
      filters.hour_from = from;
      filters.hour_to = to;
    }
    return filters;
  }

  function readUrl() {
    const params = new URLSearchParams(window.location.search);
    const filters = {};
    FILTER_KEYS.forEach((key) => {
      if (params.has(key)) filters[key] = params.get(key);
    });
    return filters;
  }

  function writeUrl(filters) {
    const params = new URLSearchParams();
    if (cfg.mock && new URLSearchParams(window.location.search).has('mock')) params.set('mock', '1');
    FILTER_KEYS.forEach((key) => {
      if (filters[key] !== undefined && filters[key] !== '') params.set(key, filters[key]);
    });
    history.replaceState(null, '', `${window.location.pathname}?${params}`);
  }

  function defaultFilters() {
    const latest = state.options?.years?.[0];
    return latest ? { year: String(latest), severity: 'A1,A2' } : { severity: 'A1,A2' };
  }

  function fitCity(cityName) {
    const city = (state.options?.cities || []).find((c) => c.name === cityName);
    if (city && Array.isArray(city.bounds)) {
      const [south, west, north, east] = city.bounds;
      map.fitBounds([[south, west], [north, east]], { padding: [20, 20] });
      return true;
    }
    return false;
  }

  function applyFilters(filters, { moveToCity }) {
    const cityChanged = filters.city !== state.filters.city;
    state.filters = filters;
    writeUrl(filters);
    // 換縣市時把地圖移過去（移動後會自動觸發重新載入）；否則直接重新載入
    if (!(moveToCity && cityChanged && filters.city && fitCity(filters.city))) {
      refresh();
    }
  }

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const severityOk = fields.a1.checked || fields.a2.checked;
    $('severityError').style.display = severityOk ? 'none' : 'block';
    if (!severityOk) return;

    applyFilters(readForm(), { moveToCity: true });
    bootstrap.Offcanvas.getInstance($('filterPanel'))?.hide();  // 手機版：套用後收起面板
  });

  $('resetBtn').addEventListener('click', () => {
    $('severityError').style.display = 'none';
    const filters = defaultFilters();
    writeForm(filters);
    state.filters = filters;
    writeUrl(filters);
    map.fitBounds(TAIWAN_BOUNDS);
    refresh();
  });

  fields.city.addEventListener('change', () => fillDistricts(fields.city.value));

  // ---------- 載入資料 ----------
  function apiParams(extra) {
    const b = map.getBounds().pad(0.1);
    return {
      ...state.filters,
      south: b.getSouth().toFixed(5),
      west: b.getWest().toFixed(5),
      north: b.getNorth().toFixed(5),
      east: b.getEast().toFixed(5),
      ...extra,
    };
  }

  async function refresh() {
    if (!state.options) return;
    if (state.request) state.request.abort();
    const request = new AbortController();
    state.request = request;

    const zoom = map.getZoom();
    const { mode, precision } = requestModeFor(zoom);
    setLoading(true);

    try {
      if (mode === 'grid') {
        const data = await api.accidents(apiParams({ mode, precision }), request.signal);
        if (request.signal.aborted) return;
        renderGrid(data.cells, zoom);
        updateStatus(data.total, data.total, 'grid');
      } else {
        const items = [];
        let page = 1;
        let total = 0;
        let hasMore = true;
        while (hasMore && items.length < MAX_POINTS) {
          const data = await api.accidents(apiParams({ mode, page, per_page: PER_PAGE }), request.signal);
          if (request.signal.aborted) return;
          items.push(...data.items);
          total = data.total;
          hasMore = data.has_more;
          page += 1;
        }
        renderPoints(items.slice(0, MAX_POINTS));
        updateStatus(total, Math.min(items.length, MAX_POINTS), 'points');
      }
    } catch (err) {
      if (err.name === 'AbortError') return;
      console.error(err);
      showToast(`載入事故資料失敗：${err.message}`);
      $('resultCount').textContent = '無法載入資料';
      $('resultHint').textContent = '';
    } finally {
      if (state.request === request) setLoading(false);
    }
  }

  // ---------- 繪製 ----------
  // 區域統計圓點：大小依件數（相對於畫面上最多的那一區）
  function bubbleIcon(count, a1, max) {
    const size = Math.round(26 + 24 * Math.sqrt(Math.min(count / max, 1)));
    return L.divIcon({
      className: '',
      html: `<div class="grid-bubble${a1 > 0 ? ' has-a1' : ''}" style="width:${size}px;height:${size}px">${shortCount(count)}</div>`,
      iconSize: [size, size],
    });
  }

  function gridClusterIcon(cluster) {
    let count = 0;
    let a1 = 0;
    cluster.getAllChildMarkers().forEach((m) => {
      count += m.options.count;
      a1 += m.options.a1;
    });
    return bubbleIcon(count, a1, state.gridMax);
  }

  function renderGrid(cells, zoom) {
    clusterLayer.clearLayers();
    gridLayer.clearLayers();
    state.dataMode = 'grid';

    // 以總件數的一部分當作「大」的基準，讓合併後的大圓點與單格圓點比例一致
    const total = cells.reduce((sum, c) => sum + c.count, 0);
    const max = Math.max(1, total / 8);
    state.gridMax = max;

    const markers = cells.map((cell) => {
      const marker = L.marker([cell.lat, cell.lng], {
        icon: bubbleIcon(cell.count, cell.a1, max),
        keyboard: false,
        count: cell.count,
        a1: cell.a1,
      });
      const a1Text = cell.a1 > 0 ? `，其中 A1 ${formatNumber(cell.a1)} 件` : '';
      marker.bindTooltip(`${formatNumber(cell.count)} 件事故${a1Text}<br><small>點一下放大</small>`, { direction: 'top' });
      marker.on('click', () => map.setView([cell.lat, cell.lng], Math.min(zoom + 2, 15)));
      return marker;
    });
    gridLayer.addLayers(markers);
    const cellMax = cells.reduce((m, c) => Math.max(m, c.count), 1);

    // 熱力圖：用開根號壓低差距，避免一個熱點蓋過全部
    setHeat(cells.map((c) => [c.lat, c.lng, Math.sqrt(c.count)]), Math.sqrt(cellMax) * 0.7);
    showLayers();
  }

  function renderPoints(items) {
    gridLayer.clearLayers();
    clusterLayer.clearLayers();
    state.dataMode = 'points';

    const markers = items.map((item) => {
      const marker = L.circleMarker([item.lat, item.lng], {
        radius: 7,
        color: '#fff',
        weight: 1.5,
        fillColor: item.severity === 'A1' ? '#c62828' : '#ef8a17',
        fillOpacity: 0.95,
        severity: item.severity,
      });
      marker.on('click', () => openDetail(marker, item.id));
      return marker;
    });
    clusterLayer.addLayers(markers);

    setHeat(items.map((i) => [i.lat, i.lng, i.severity === 'A1' ? 2 : 1]), 4);
    showLayers();
  }

  function clusterIcon(cluster) {
    const children = cluster.getAllChildMarkers();
    const count = children.length;
    const hasA1 = children.some((m) => m.options.severity === 'A1');
    const size = count < 10 ? 30 : count < 100 ? 36 : 44;
    return L.divIcon({
      className: '',
      html: `<div class="cluster-icon${hasA1 ? ' has-a1' : ''}" style="width:${size}px;height:${size}px">${shortCount(count)}</div>`,
      iconSize: [size, size],
    });
  }

  // 依「標記／熱力圖」與資料類型決定顯示哪一層
  function showLayers() {
    const wanted = state.viewMode === 'heat'
      ? heatLayer
      : (state.dataMode === 'points' ? clusterLayer : gridLayer);
    [gridLayer, clusterLayer, heatLayer].forEach((layer) => {
      if (layer === wanted && !map.hasLayer(layer)) map.addLayer(layer);
      if (layer !== wanted && map.hasLayer(layer)) map.removeLayer(layer);
    });
    renderLegend();
  }

  function renderLegend() {
    const box = legend.getContainer();
    if (state.viewMode === 'heat') {
      box.innerHTML = '<div>事故密度</div><div class="heat-bar"></div><div class="heat-scale"><span>低</span><span>高</span></div>';
    } else if (state.dataMode === 'points') {
      box.innerHTML = '<div><span class="dot dot-a1"></span>A1 死亡事故</div><div><span class="dot dot-a2"></span>A2 受傷事故</div>';
    } else {
      box.innerHTML = '<div>圓點數字：該區事故件數</div><div>紅框：含 A1 死亡事故</div>';
    }
  }

  function updateStatus(total, shown, mode) {
    $('resultCount').textContent = `目前地圖範圍共 ${formatNumber(total)} 件事故`;
    let hint;
    if (total === 0) {
      hint = '沒有符合條件的事故，可以移動地圖或放寬篩選條件';
    } else if (mode === 'grid') {
      hint = '以區域統計顯示，放大地圖可查看個別事故';
    } else if (shown < total) {
      hint = `已顯示前 ${formatNumber(shown)} 件，請放大地圖或增加篩選條件`;
    } else {
      hint = '點選標記可查看事故詳細資訊';
    }
    $('resultHint').textContent = hint;
  }

  // ---------- 事故詳細資訊 ----------
  function openDetail(marker, id) {
    const popup = L.popup({ maxWidth: 300 })
      .setLatLng(marker.getLatLng())
      .setContent('<div class="accident-popup">載入中…</div>')
      .openOn(map);

    api.detail(id)
      .then((d) => popup.setContent(detailHtml(d)))
      .catch((err) => popup.setContent(
        `<div class="accident-popup"><span class="popup-error">無法載入事故資料：${escapeHtml(err.message)}</span></div>`,
      ));
  }

  function detailHtml(d) {
    const sevLabel = d.severity === 'A1' ? 'A1 死亡事故' : 'A2 受傷事故';
    const parties = (d.parties || [])
      .map((p) => `<li>${escapeHtml(p.name)}${p.major && p.major !== p.name ? `（${escapeHtml(p.major)}）` : ''}</li>`)
      .join('');
    return `
      <div class="accident-popup">
        <div class="popup-head">
          <span class="sev sev-${escapeHtml(d.severity)}">${escapeHtml(sevLabel)}</span>
          <strong>${escapeHtml(String(d.occurred_at).slice(0, 16).replace(/-/g, '/'))}</strong>
        </div>
        <dl>
          <dt>地點</dt><dd>${escapeHtml(d.city)}${escapeHtml(d.district)}<br>${escapeHtml(d.address)}</dd>
          <dt>死傷</dt><dd>死亡 ${escapeHtml(d.deaths)} 人、受傷 ${escapeHtml(d.injuries)} 人</dd>
          <dt>天氣</dt><dd>${escapeHtml(d.weather) || '—'}</dd>
          <dt>光線</dt><dd>${escapeHtml(d.light) || '—'}</dd>
          <dt>道路</dt><dd>${escapeHtml(d.road_type) || '—'}</dd>
          <dt>當事者</dt><dd>${parties ? `<ol>${parties}</ol>` : '—'}</dd>
        </dl>
      </div>`;
  }

  // ---------- 標記／熱力圖切換 ----------
  document.querySelectorAll('input[name="viewMode"]').forEach((radio) => {
    radio.addEventListener('change', () => {
      state.viewMode = radio.value;
      showLayers();
    });
  });

  // ---------- 收藏目前條件（登入會員） ----------
  if (cfg.loggedIn && $('saveFilterBtn')) {
    const modal = new bootstrap.Modal($('saveFilterModal'));

    $('saveFilterBtn').addEventListener('click', () => {
      $('filterName').value = '';
      $('filterSummary').textContent = describeFilters(state.filters);
      modal.show();
    });
    $('saveFilterModal').addEventListener('shown.bs.modal', () => $('filterName').focus());

    $('saveFilterForm').addEventListener('submit', async (event) => {
      event.preventDefault();
      const name = $('filterName').value.trim();
      if (!name) return;
      if (cfg.mock) {
        modal.hide();
        showToast('示範模式不會儲存；收藏功能需等 api/filters.php 完成後才能使用。');
        return;
      }
      try {
        const res = await fetch(`${cfg.apiBase}filters.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ name, filter: state.filters }),
        });
        const body = await res.json().catch(() => ({}));
        if (!res.ok || !body.ok) throw new Error((body.error && body.error.message) || `HTTP ${res.status}`);
        modal.hide();
        showToast(`已收藏「${name}」，可到會員中心查看。`);
      } catch (err) {
        showToast(`收藏失敗：${err.message}`);
      }
    });
  }

  function describeFilters(filters) {
    const parts = [];
    parts.push(filters.year ? `${filters.year} 年` : '全部年度');
    parts.push(filters.city ? `${filters.city}${filters.district || ''}` : '全部縣市');
    if (filters.party_type) {
      const type = state.options.party_types.find((t) => String(t.id) === String(filters.party_type));
      if (type) parts.push(type.name);
    }
    parts.push(filters.severity === 'A1,A2' ? 'A1、A2' : filters.severity);
    if (filters.hour_from !== undefined) parts.push(`${filters.hour_from}–${filters.hour_to} 時`);
    if (filters.weather) {
      const w = state.options.weather.find((x) => String(x.id) === String(filters.weather));
      if (w) parts.push(w.name);
    }
    return parts.join('・');
  }

  // ---------- 啟動 ----------
  map.on('moveend', debounce(refresh, 300));

  (async function init() {
    renderLegend();
    try {
      state.options = await api.options();
    } catch (err) {
      console.error(err);
      showToast(`無法載入篩選選項：${err.message}`);
      $('resultCount').textContent = '無法載入資料';
      return;
    }
    fillOptions(state.options);

    // 網址有條件就用網址的（例如從「我的篩選條件」套用過來），否則用預設值
    const fromUrl = readUrl();
    const filters = Object.keys(fromUrl).length ? { severity: 'A1,A2', ...fromUrl } : defaultFilters();
    writeForm(filters);
    state.filters = readForm();  // 經過表單整理，去掉不存在的選項
    writeUrl(state.filters);

    if (!(state.filters.city && fitCity(state.filters.city))) refresh();
  }());
})();
