(() => {
  'use strict';
  const { cfg, $, api } = window.SR;
  const account = $('tab-filters').dataset;
  const loggedIn = account.account === '1';

  // ---------- 示範模式：存在瀏覽器 localStorage ----------
  const KEY = 'saferoad-member-demo';
  const seed = {
    me: { username: '測試會員', email: 'test@example.com' },
    filters: [{ id: 1, name: '晚間雨天', filter: { year: 2024, city: '臺北市', severity: 'A1,A2', hour_from: 18, hour_to: 24, weather: 3 } }],
    lists: [{ id: 1, name: '通勤路線', items: [{ id: 1, location_id: 100001, address: '示範路段 A', note: '下班車多' }] }],
  };
  let db = seed;
  try { db = JSON.parse(localStorage.getItem(KEY)) || seed; } catch { /* 沿用預設 */ }

  function mockCall(path, method, body) {
    const [file, query] = path.split('?');
    const q = new URLSearchParams(query);
    const id = Number(q.get('id'));
    const itemId = Number(q.get('item_id'));
    const items = () => db.lists.flatMap((l) => l.items);
    if (file === 'me.php') {
      if (method === 'PUT') db.me = body;
      return db.me;
    }
    if (file === 'filters.php') {
      if (method === 'PUT') db.filters.find((f) => f.id === id).name = body.name;
      if (method === 'DELETE') db.filters = db.filters.filter((f) => f.id !== id);
      return db.filters;
    }
    if (file === 'notes.php') {
      items().find((i) => i.id === itemId).note = method === 'DELETE' ? '' : body.note;
      return null;
    }
    if (method === 'POST') db.lists.push({ id: Date.now(), name: body.name, items: [] });
    if (method === 'PUT') db.lists.find((l) => l.id === id).name = body.name;
    if (method === 'DELETE' && itemId) db.lists.forEach((l) => { l.items = l.items.filter((i) => i.id !== itemId); });
    if (method === 'DELETE' && id) db.lists = db.lists.filter((l) => l.id !== id);
    return db.lists;
  }

  async function call(path, method = 'GET', body) {
    if (loggedIn) {
      // 登入會員一律走正式 API（含 ?mock=1），寫入請求要帶 CSRF token。
      const headers = method === 'GET' ? {} : { 'X-CSRF-Token': account.csrfToken };
      return api(path, { method, body, headers });
    }
    if (!cfg.mock) return api(path, { method, body });
    const result = mockCall(path, method, body);
    try { localStorage.setItem(KEY, JSON.stringify(db)); } catch { /* 無法儲存時略過 */ }
    return result;
  }

  // 後端檔案還沒併入時會回 404；併入後不用改前端就會啟用。
  // 2xx 代表可用；405 代表檔案存在但此方法不接受（notes.php 只收 PUT、DELETE）。
  // 401、403、404、500 與逾時（3 秒）都視為不可用。
  async function hasApi(file) {
    try {
      const res = await fetch(cfg.apiBase + file, {
        headers: { Accept: 'application/json' },
        signal: AbortSignal.timeout(3000),
      });
      return res.ok || res.status === 405;
    } catch {
      return false;
    }
  }
  let notesReady = !loggedIn;

  // ---------- 畫面 ----------
  function el(tag, className, ...children) {
    const node = document.createElement(tag);
    node.className = className;
    node.append(...children);
    return node;
  }
  function button(label, style, onClick) {
    const b = el('button', `btn btn-sm btn-outline-${style} ms-1`, label);
    b.type = 'button';
    b.addEventListener('click', onClick);
    return b;
  }

  const modal = new bootstrap.Modal($('editModal'));
  let onSave;
  function edit(title, value, save, maxLength = 200) {
    $('watchListEditError').hidden = true;
    $('editTitle').textContent = title;
    $('editValue').maxLength = maxLength;
    $('editValue').value = value || '';
    onSave = save;
    modal.show();
  }
  $('editForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const value = $('editValue').value.trim();
    if (!value) return;
    if (await onSave(value) !== false) modal.hide();
  });

  async function remove(message, path, reload) {
    if (!window.confirm(message)) return;
    await call(path, 'DELETE');
    await reload();
  }

  // filter_json 轉成首頁網址參數（見 docs/api/accidents.md）
  function mapUrl(filter) {
    const obj = typeof filter === 'string' ? JSON.parse(filter) : filter;
    const params = new URLSearchParams(obj);
    if (new URLSearchParams(window.location.search).get('mock') === '1') params.set('mock', '1');
    return `index.php?${params}`;
  }

  let filterOptionsRequest;
  function filterSummary(filter, opt) {
    const parts = [filter.year && filter.year + ' 年', filter.city, filter.district];
    if (['A1', 'A2'].includes(filter.severity)) parts.push(filter.severity);
    if (filter.hour_from != null || filter.hour_to != null) {
      const hour = (value) => String(value).padStart(2, '0') + ':00';
      parts.push(hour(filter.hour_from ?? 0) + '–' + hour(filter.hour_to ?? 24));
    }
    for (const [key, list, label] of [
      ['party_type', 'party_types', '車種'], ['weather', 'weather', '天候'],
    ]) {
      if (filter[key] == null || filter[key] === '') continue;
      const item = opt?.[list]?.find((option) => String(option.id) === String(filter[key]));
      parts.push(item ? [item.major, item.name].filter(Boolean).join('／') : label + ' #' + filter[key]);
    }
    return parts.filter(Boolean).join('・') || '未限制篩選條件';
  }

  function locationLink(item) {
    const address = item.address || '（無地址）';
    if (!Number.isFinite(item.lat) || !Number.isFinite(item.lng)
        || Math.abs(item.lat) > 90 || Math.abs(item.lng) > 180) return address;
    const query = new URLSearchParams({ loc_lat: item.lat, loc_lng: item.lng });
    const link = el('a', '', address);
    link.href = 'index.php?' + query;
    return link;
  }

  async function loadFilters() {
    const filters = await call('filters.php');
    $('filterList').replaceChildren(...(filters.length ? filters.map((f) => {
      const apply = el('a', 'btn btn-sm btn-primary', '套用');
      apply.href = mapUrl(f.filter);
      const filter = typeof f.filter === 'string' ? JSON.parse(f.filter) : f.filter;
      const summary = el('div', 'small text-muted', filterSummary(filter));
      if (filter.weather || filter.party_type) {
        const path = loggedIn ? cfg.apiBase + 'options.php' : cfg.mockData;
        filterOptionsRequest ??= fetch(path)
          .then((res) => res.ok ? res.json() : null)
          .then((json) => json?.data ?? json?.options ?? null)
          .catch(() => null);
        filterOptionsRequest.then((opt) => { summary.textContent = filterSummary(filter, opt); });
      }
      return el('div', 'box row-item mb-2', el('div', '', el('strong', '', f.name), summary), el('span', '',
        apply,
        button('改名', 'secondary', () => edit('修改名稱', f.name, async (name) => {
          await call(`filters.php?id=${f.id}`, 'PUT', { name });
          await loadFilters();
        }, 50)),
        button('刪除', 'danger', () => remove(`刪除「${f.name}」？`, `filters.php?id=${f.id}`, loadFilters))));
    }) : [el('p', 'text-muted', '還沒有收藏條件')]));
  }

  let changingLists = false;

  function listStatus(message, style = 'muted') {
    const status = $('watchListStatus');
    status.textContent = message;
    status.className = `small text-${style}`;
    status.hidden = !message;
  }

  async function changeLists(path, method, body, success) {
    if (changingLists) return false;
    changingLists = true;
    listStatus('正在處理關注清單…');
    try {
      await call(path, method, body);
      await loadLists(success);
      return true;
    } catch (err) {
      const message = `操作失敗：${err.message}`;
      listStatus(message, 'danger');
      if (method === 'PUT') {
        $('watchListEditError').textContent = message;
        $('watchListEditError').hidden = false;
      }
      return false;
    } finally {
      changingLists = false;
    }
  }

  async function loadLists(success = '') {
    listStatus('正在載入關注清單…');
    try {
      renderLists(await call('watchlists.php'));
      listStatus(success, 'success');
    } catch (err) {
      const prefix = success ? `${success} ` : '';
      listStatus(`${prefix}無法載入關注清單：${err.message}`, 'danger');
    }
  }

  function renderLists(lists) {
    $('watchLists').replaceChildren(...(lists.length ? lists.map((list) => el('div', 'box mb-2',
      el('div', 'row-item', el('strong', '', list.name), el('span', '',
        button('改名', 'secondary', () => edit('修改清單名稱', list.name, (name) =>
          changeLists(`watchlists.php?id=${list.id}`, 'PUT', { name }, '已修改清單名稱。'), 50)),
        button('刪除清單', 'danger', () => {
          if (window.confirm(`刪除「${list.name}」？`)) {
            changeLists(`watchlists.php?id=${list.id}`, 'DELETE', undefined, '已刪除清單。');
          }
        }))),
      ...(list.items.length ? list.items.map((item) => el('div', 'row-item border-top mt-2 pt-2',
        el('span', '', locationLink(item),
          el('div', 'small text-muted', notesReady ? item.note || '（無備註）' : '備註尚未開放')),
        el('span', '',
          ...(notesReady ? [
            button(item.note ? '修改備註' : '新增備註', 'secondary', () => edit('地點備註', item.note, (note) =>
              changeLists(`notes.php?item_id=${item.id}`, 'PUT', { note }, '已儲存備註。'))),
            ...(item.note ? [button('刪除備註', 'danger', () => {
              if (window.confirm('刪除這則備註？')) {
                changeLists(`notes.php?item_id=${item.id}`, 'DELETE', undefined, '已刪除備註。');
              }
            })] : []),
          ] : []),
          button('移除地點', 'danger', () => {
            if (window.confirm('從清單移除此地點？')) {
              changeLists(`watchlists.php?item_id=${item.id}`, 'DELETE', undefined, '已移除地點。');
            }
          }))))
        : [el('p', 'text-muted small mb-0', '清單內還沒有地點')]))) : [el('p', 'text-muted', '還沒有關注清單')]));
  }

  $('listForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const name = $('listName').value.trim();
    if (!name) return;
    if (await changeLists('watchlists.php', 'POST', { name }, '已建立關注清單。')) {
      $('listName').value = '';
    }
  });

  function profileStatus(message, style = 'success') {
    $('profileMsg').textContent = message;
    $('profileMsg').className = `small text-${style}`;
  }

  $('profileForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    profileStatus('');
    try {
      await call('me.php', 'PUT', { username: $('p-name').value.trim(), email: $('p-email').value.trim() });
      profileStatus('已儲存');
    } catch (err) {
      profileStatus(`儲存失敗：${err.message}`, 'danger');
    }
  });

  async function loadProfile() {
    const fields = [$('p-name'), $('p-email'), $('profileForm').querySelector('button')];
    if (loggedIn && !(await hasApi('me.php'))) {
      fields.forEach((f) => { f.disabled = true; });
      profileStatus('個人資料功能尚未開放', 'muted');
      return;
    }
    try {
      const me = await call('me.php');
      $('p-name').value = me.username;
      $('p-email').value = me.email;
    } catch (err) {
      profileStatus(`無法載入個人資料：${err.message}`, 'danger');
    }
  }

  loadProfile();
  loadFilters();
  loadLists(); // 清單獨立載入，不等 notes.php 探測
  if (loggedIn) {
    // 背景探測 notes.php，可用時再重畫清單以顯示備註按鈕
    hasApi('notes.php').then((ok) => {
      if (ok) {
        notesReady = true;
        loadLists();
      }
    });
  }
})();