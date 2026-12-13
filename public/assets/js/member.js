(() => {
  'use strict';
  const { cfg, $, api } = window.SR;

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
    const filterPane = $('tab-filters');
    if (path.split('?')[0] === 'filters.php' && filterPane.dataset.account === '1') {
      // 會員收藏走帳號的 API，事故地圖和其他示範功能仍沿用原設定。
      const headers = method === 'GET' ? {} : { 'X-CSRF-Token': filterPane.dataset.csrfToken };
      return api(path, { method, body, headers });
    }
    if (!cfg.mock) return api(path, { method, body });
    const result = mockCall(path, method, body);
    try { localStorage.setItem(KEY, JSON.stringify(db)); } catch { /* 無法儲存時略過 */ }
    return result;
  }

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
    await onSave(value);
    modal.hide();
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

  async function loadFilters() {
    const filters = await call('filters.php');
    $('filterList').replaceChildren(...(filters.length ? filters.map((f) => {
      const apply = el('a', 'btn btn-sm btn-primary', '套用');
      apply.href = mapUrl(f.filter);
      return el('div', 'box row-item mb-2', el('strong', '', f.name), el('span', '',
        apply,
        button('改名', 'secondary', () => edit('修改名稱', f.name, async (name) => {
          await call(`filters.php?id=${f.id}`, 'PUT', { name });
          await loadFilters();
        }, 50)),
        button('刪除', 'danger', () => remove(`刪除「${f.name}」？`, `filters.php?id=${f.id}`, loadFilters))));
    }) : [el('p', 'text-muted', '還沒有收藏條件')]));
  }

  async function loadLists() {
    const lists = await call('watchlists.php');
    $('watchLists').replaceChildren(...(lists.length ? lists.map((list) => el('div', 'box mb-2',
      el('div', 'row-item', el('strong', '', list.name), el('span', '',
        button('改名', 'secondary', () => edit('修改清單名稱', list.name, async (name) => {
          await call(`watchlists.php?id=${list.id}`, 'PUT', { name });
          await loadLists();
        })),
        button('刪除清單', 'danger', () => remove(`刪除「${list.name}」？`, `watchlists.php?id=${list.id}`, loadLists)))),
      ...(list.items.length ? list.items.map((item) => el('div', 'row-item border-top mt-2 pt-2',
        el('span', '', item.address, el('div', 'small text-muted', item.note || '（無備註）')),
        el('span', '',
          button(item.note ? '修改備註' : '新增備註', 'secondary', () => edit('地點備註', item.note, async (note) => {
            await call(`notes.php?item_id=${item.id}`, 'PUT', { note });
            await loadLists();
          })),
          ...(item.note ? [button('刪除備註', 'danger', () => remove('刪除這則備註？', `notes.php?item_id=${item.id}`, loadLists))] : []),
          button('移除地點', 'danger', () => remove('從清單移除此地點？', `watchlists.php?item_id=${item.id}`, loadLists)))))
        : [el('p', 'text-muted small mb-0', '清單內還沒有地點')]))) : [el('p', 'text-muted', '還沒有關注清單')]));
  }

  $('listForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const name = $('listName').value.trim();
    if (!name) return;
    await call('watchlists.php', 'POST', { name });
    $('listName').value = '';
    await loadLists();
  });

  $('profileForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    await call('me.php', 'PUT', { username: $('p-name').value.trim(), email: $('p-email').value.trim() });
    $('profileMsg').textContent = '已儲存';
  });

  call('me.php').then((me) => { $('p-name').value = me.username; $('p-email').value = me.email; });
  loadFilters();
  loadLists();
})();
