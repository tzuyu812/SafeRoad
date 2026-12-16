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
    loaded: null,         // 最近一次載入完成的範圍與條件，用來判斷是否需要重新載入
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
  const url = new URLSearchParams(window.location.search);
  const latParam = url.get('loc_lat');
  const lngParam = url.get('loc_lng');
  const lat = Number(latParam);
  const lng = Number(lngParam);
  const hasSavedLocation = [latParam, lngParam].every((value) => value?.trim())
    && Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180;
  if (hasSavedLocation) {
    map.setView([lat, lng], 16);
    L.marker([lat, lng], { title: '關注清單地點', alt: '關注清單地點', interactive: false, keyboard: false })
      .addTo(map);
  } else {
    map.fitBounds(TAIWAN_BOUNDS);
  }

  // 區域統計圓點也做群聚：靠太近的格子合併，數字相加
  const gridLayer = L.markerClusterGroup({
    showCoverageOnHover: false,
    maxClusterRadius: 45,
    zoomToBoundsOnClick: false,
    spiderfyOnMaxZoom: false,
    iconCreateFunction: gridClusterIcon,
  });
  // 逐筆事故的群聚。最大縮放時仍保留群聚：同一個座標可能有好幾件事故，
  // 點群聚會展開成放射狀（spiderfy），每一件都能分別點選。
  const clusterLayer = L.markerClusterGroup({
    showCoverageOnHover: false,
    spiderfyOnMaxZoom: true,
    maxClusterRadius: 50,
    chunkedLoading: true,
    iconCreateFunction: clusterIcon,
  });
  // 熱力圖每次有新資料就重建一層（leaflet.heat 不在地圖上時無法更新，直接重建最穩定）
  function zoomIntoGrid(center) {
    map.setView(center, Math.min(map.getZoom() + 2, 15), { animate: false });
  }
  gridLayer.on('clusterclick', (event) => zoomIntoGrid(event.layer.getLatLng()));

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
    // 錯誤帶上 HTTP 狀態碼與 error.code，畫面可以依情況顯示不同訊息（例如 409 已加入）
    function apiError(message, status, code) {
      const err = new Error(message);
      err.status = status;
      err.code = code;
      return err;
    }

    async function send(path, { params, payload, signal } = {}) {
      const url = new URL(base + path, window.location.href);
      Object.entries(params || {}).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value);
      });
      const headers = { Accept: 'application/json' };
      if (payload !== undefined && path === 'watchlists.php') {
        if (!cfg.watchlistCsrfToken) throw apiError('請重新登入後再試一次', 403, 'forbidden');
        headers['X-CSRF-Token'] = cfg.watchlistCsrfToken;
      }
      const res = await fetch(url, payload === undefined
        ? { signal, headers }
        : {
          method: 'POST',
          signal,
          headers: { ...headers, 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
      let body;
      try {
        body = await res.json();
      } catch (err) {
        if (res.status === 404) throw apiError(`找不到 api/${path}，後端可能還沒完成`, 404, 'missing_api');
        throw apiError(`伺服器回應格式錯誤（HTTP ${res.status}）`, res.status, 'bad_response');
      }
      if (!body || !body.ok) {
        const error = (body && body.error) || {};
        throw apiError(error.message || `請求失敗（HTTP ${res.status}）`, res.status, error.code);
      }
      return body.data;
    }

    return {
      options: () => send('options.php'),
      accidents: (params, signal) => send('accidents.php', { params, signal }),
      detail: (id) => send('accident_detail.php', { params: { id } }),
      // 關注清單：docs/api/watchlists.md
      watchlists: (locationId) => send('watchlists.php', { params: { location_id: locationId } }),
      createWatchlist: (name) => send('watchlists.php', { payload: { action: 'create', name } }),
      addToWatchlist: (watchlistId, locationId) => send('watchlists.php', {
        payload: { action: 'add_item', watchlist_id: watchlistId, location_id: locationId },
      }),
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
    if (hasSavedLocation) {
      params.set('loc_lat', lat);
      params.set('loc_lng', lng);
    }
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

  // ---------- 資料驗證 ----------
  // API 回傳的數字先轉成真正的數值再使用，避免字串相加（"12" + "3" = "123"）
  // 或把不是數字的內容放進地圖的 HTML。不合格的資料直接略過。
  function toNumber(value) {
    if (typeof value === 'number') return value;
    if (typeof value === 'string' && value.trim() !== '') return Number(value);
    return NaN;
  }

  function toCount(value) {
    const n = toNumber(value);
    return Number.isInteger(n) && n >= 0 ? n : null;
  }

  function validLatLng(lat, lng) {
    return Number.isFinite(lat) && Number.isFinite(lng)
      && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
  }

  function cleanCells(cells) {
    if (!Array.isArray(cells)) return [];
    return cells.flatMap((cell) => {
      const lat = toNumber(cell && cell.lat);
      const lng = toNumber(cell && cell.lng);
      const count = toCount(cell && cell.count);
      const a1 = toCount(cell && cell.a1) ?? 0;
      if (!validLatLng(lat, lng) || !count) return [];
      return [{ lat, lng, count, a1: Math.min(a1, count) }];
    });
  }

  function cleanItem(item) {
    const id = toNumber(item && item.id);
    const lat = toNumber(item && item.lat);
    const lng = toNumber(item && item.lng);
    if (!Number.isSafeInteger(id) || id <= 0 || !validLatLng(lat, lng)) return null;
    return { id, lat, lng, severity: item.severity === 'A1' ? 'A1' : 'A2' };
  }

  // ---------- 載入資料 ----------
  // 一次載入用同一組範圍與篩選條件；分頁時只改 page，不會混到別的範圍
  function snapshotQuery(b, extra) {
    return Object.freeze({
      ...state.filters,
      south: b.getSouth().toFixed(5),
      west: b.getWest().toFixed(5),
      north: b.getNorth().toFixed(5),
      east: b.getEast().toFixed(5),
      ...extra,
    });
  }

  // force = false 時（地圖移動），若畫面仍在上次載入的範圍內、顯示方式與條件都沒變，
  // 就沿用現有資料。例如點事故開彈窗時地圖會小幅平移，不必重新載入，展開的群聚也不會收合。
  async function refresh(force = true) {
    if (!state.options) return;

    const zoom = map.getZoom();
    const { mode, precision } = requestModeFor(zoom);
    const key = `${mode}|${precision || ''}|${JSON.stringify(state.filters)}`;
    if (!force && state.loaded && state.loaded.key === key && state.loaded.bounds.contains(map.getBounds())) {
      return;
    }

    if (state.request) state.request.abort();
    const request = new AbortController();
    state.request = request;
    state.loaded = null;
    const bounds = map.getBounds().pad(0.1);
    setLoading(true);

    try {
      if (mode === 'grid') {
        const data = await api.accidents(snapshotQuery(bounds, { mode, precision }), request.signal);
        if (request.signal.aborted) return;
        const cells = cleanCells(data.cells);
        const sum = cells.reduce((s, c) => s + c.count, 0);
        renderGrid(cells, zoom);
        updateStatus(toCount(data.total) ?? sum, sum, 'grid');
      } else {
        const query = snapshotQuery(bounds, { mode, per_page: PER_PAGE });
        const byId = new Map();  // 依 id 去重，避免分頁重複
        let page = 1;
        let total = 0;
        let hasMore = true;
        while (hasMore && byId.size < MAX_POINTS) {
          const data = await api.accidents({ ...query, page }, request.signal);
          if (request.signal.aborted) return;
          const items = Array.isArray(data.items) ? data.items : [];
          items.forEach((raw) => {
            const item = cleanItem(raw);
            if (item) byId.set(item.id, item);
          });
          total = toCount(data.total) ?? byId.size;
          // 後端說還有下一頁但這頁是空的，就停下來，避免無限迴圈
          hasMore = data.has_more === true && items.length > 0;
          page += 1;
        }
        const items = [...byId.values()].slice(0, MAX_POINTS);
        renderPoints(items);
        updateStatus(Math.max(total, items.length), items.length, 'points');
      }
      state.loaded = { key, bounds };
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
      marker.on('click', () => zoomIntoGrid([cell.lat, cell.lng]));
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
      marker.on('click', (event) => {
        // 不讓點擊再傳到地圖本身，否則展開的群聚會被收合，同座標的其他事故就點不到
        L.DomEvent.stopPropagation(event);
        openDetail(marker, item.id);
      });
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
    } else if (mode === 'grid' && shown < total) {
      // 區域格數超過上限被截斷時，圓點加總會小於總數
      hint = `地圖上的圓點只涵蓋其中 ${formatNumber(shown)} 件，請放大地圖查看完整分布`;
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
  let openWatchlist = null;

  function openDetail(marker, id) {
    const popup = L.popup({ maxWidth: 300 })
      .setLatLng(marker.getLatLng())
      .setContent('<div class="accident-popup">載入中…</div>')
      .openOn(map);

    api.detail(id)
      .then((d) => {
        if (!popup.isOpen()) return;
        popup.setContent(detailHtml(d));
        // 按鈕只使用這個彈窗的明細，其他查詢回來也不會蓋掉。
        popup.getElement()?.querySelector('[data-add-watchlist]')?.addEventListener('click', () => {
          if (popup.isOpen()) openWatchlist?.(d);
        });
      })
      .catch((err) => {
        if (popup.isOpen()) popup.setContent(
          `<div class="accident-popup"><span class="popup-error">無法載入事故資料：${escapeHtml(err.message)}</span></div>`,
        );
      });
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
        ${watchlistButtonHtml(d)}
      </div>`;
  }

  // 關注清單存的是「地點」（location_id），同一地點的不同事故會加到同一個項目
  function watchlistButtonHtml(d) {
    if (watchlistLocation(d) === null) return '';
    if (!cfg.loggedIn) {
      return '<a class="popup-action-link" href="login.php">登入後可將此地點加入關注清單</a>';
    }
    return '<button type="button" class="btn btn-outline-primary btn-sm w-100 popup-action" data-add-watchlist>＋ 加入關注清單</button>';
  }

  function watchlistLocation(d) {
    if (cfg.mock) {
      const id = d.mock_location_id;
      return typeof id === 'string' && id.startsWith('demo:') ? id : null;
    }
    const id = toNumber(d.location_id);
    return isPositiveId(id) ? id : null;
  }

  function isPositiveId(n) {
    return Number.isSafeInteger(n) && n > 0;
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
      if (!cfg.savedFilterCsrfToken) {
        showToast('無法驗證收藏請求，請重新整理或登入後再試。');
        return;
      }
      try {
        const res = await fetch(`${cfg.apiBase}filters.php`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-Token': cfg.savedFilterCsrfToken,
          },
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

  // ---------- 加入關注清單（登入會員） ----------
  // API：docs/api/watchlists.md。清單名稱來自使用者輸入，一律用 textContent 放進畫面，不組 HTML。
  if (cfg.loggedIn && $('watchlistModal')) {
    const modal = new bootstrap.Modal($('watchlistModal'));
    const wlForm = $('watchlistForm');
    const submitBtn = $('watchlistSubmit');
    const newChoice = $('watchlistNewChoice');
    const newName = $('watchlistNewName');
    let target = null;
    $('watchlistModal').addEventListener('hide.bs.modal', () => { target = null; });

    const showError = (message) => {
      $('watchlistError').textContent = message;
      $('watchlistError').hidden = !message;
    };

    const selectedChoice = () => {
      const checked = wlForm.querySelector('input[name="watchlistChoice"]:checked');
      return checked ? checked.value : null;
    };

    const updateSubmit = () => {
      const choice = selectedChoice();
      submitBtn.disabled = !target?.ready || target.busy || !choice || (choice === 'new' && !newName.value.trim());
    };

    function renderLists(lists) {
      const box = $('watchlistOptions');
      box.replaceChildren();
      lists.forEach((list) => {
        const label = document.createElement('label');
        label.className = `list-group-item d-flex align-items-center${list.contains ? ' text-secondary' : ''}`;

        const radio = document.createElement('input');
        radio.className = 'form-check-input me-2 flex-shrink-0';
        radio.type = 'radio';
        radio.name = 'watchlistChoice';
        radio.value = String(list.id);
        radio.disabled = list.contains;

        const name = document.createElement('span');
        name.className = 'flex-grow-1 text-truncate';
        name.textContent = list.name;

        const note = document.createElement('small');
        note.className = 'ms-2 text-secondary flex-shrink-0';
        note.textContent = list.contains ? '已在清單中' : `${formatNumber(list.itemCount)} 個地點`;

        label.append(radio, name, note);
        box.append(label);
      });
      $('watchlistStatus').textContent = lists.length ? '選擇要加入的清單：' : '你還沒有關注清單，先建立一個吧。';
      $('watchlistChoices').hidden = false;

      // 沒有可選的清單時，直接選「建立新清單」
      const firstOpen = box.querySelector('input:not(:disabled)');
      if (firstOpen) firstOpen.checked = true;
      else newChoice.checked = true;
      updateSubmit();
    }

    async function loadLists(current) {
      current.ready = false;
      updateSubmit();
      $('watchlistChoices').hidden = true;
      $('watchlistStatus').textContent = '載入清單中…';
      try {
        const data = await api.watchlists(current.locationId);
        if (target !== current) return;
        const raw = Array.isArray(data && data.watchlists) ? data.watchlists : [];
        const lists = raw.flatMap((w) => {
          const id = toNumber(w && w.id);
          if (!isPositiveId(id)) return [];
          return [{
            id,
            name: String((w && w.name) ?? ''),
            itemCount: toCount(w && w.item_count) ?? 0,
            contains: w.contains === true || w.contains === 1 || w.contains === '1',
          }];
        });
        current.ready = true;
        renderLists(lists);
      } catch (err) {
        if (target !== current) return;
        $('watchlistStatus').textContent = '';
        showError(err.status === 401 ? '登入已過期，請重新登入。' : `無法載入關注清單：${err.message}`);
      }
    }

    openWatchlist = (d) => {
      const locationId = watchlistLocation(d);
      if (locationId === null) return;
      target = { locationId, ready: false, busy: false };
      const label = `${d.city || ''}${d.district || ''} ${d.address || ''}`.trim();
      $('watchlistTarget').textContent = '地點：' + label;
      showError('');
      newName.value = '';
      newChoice.checked = false;
      updateSubmit();
      modal.show();
      loadLists(target);
    };

    wlForm.addEventListener('change', updateSubmit);
    // 點名稱欄或開始打字，就自動選「建立新清單」
    const chooseNew = () => {
      newChoice.checked = true;
      updateSubmit();
    };
    newName.addEventListener('focus', chooseNew);
    newName.addEventListener('input', chooseNew);

    wlForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const choice = selectedChoice();
      const current = target;
      if (!current?.ready || !choice || current.busy) return;
      current.busy = true;
      updateSubmit();
      showError('');

      let listId = toNumber(choice);
      let listName = '';
      try {
        if (choice === 'new') {
          const name = newName.value.trim();
          if (!name || name.length > 50) throw Object.assign(new Error('清單名稱需為 1–50 字'), { status: 400 });
          const created = await api.createWatchlist(name);
          // 已關閉的視窗不繼續加入地點。
          if (target !== current) return;
          listId = toNumber(created && created.id);
          if (!isPositiveId(listId)) throw new Error('建立清單後沒有取得清單編號');
          listName = name;
        } else {
          const label = wlForm.querySelector(`input[value="${listId}"]`)?.closest('label');
          listName = label ? label.querySelector('.text-truncate').textContent : '';
        }
        await api.addToWatchlist(listId, current.locationId);
        if (target !== current) return;
        modal.hide();
        showToast(`已將此地點加入「${listName}」${cfg.mock ? '（示範模式，重新整理後會消失）' : ''}`);
      } catch (err) {
        if (target !== current) return;
        if (err.status === 409 || err.code === 'already_exists') {
          showError('這個地點已經在該清單裡了。');
          loadLists(current);
        } else if (err.status === 401) {
          showError('登入已過期，請重新登入後再試一次。');
        } else {
          showError(`加入失敗：${err.message}`);
          if (choice === 'new') loadLists(current);  // 清單可能已建立，重新整理選項
        }
      } finally {
        current.busy = false;
        if (target === current) updateSubmit();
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
  map.on('moveend', debounce(() => refresh(false), 300));

  (async function init() {
    renderLegend();
    try {
      setLoading(true);
      state.options = await api.options();
      setLoading(false);
    } catch (err) {
      setLoading(false);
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

    if (hasSavedLocation || !(state.filters.city && fitCity(state.filters.city))) refresh();
  }());
})();
