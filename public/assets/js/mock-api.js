/**
 * 示範模式（後端 API 還沒完成時使用）。
 *
 * 讀取 assets/mock/demo-data.json 的假資料，在瀏覽器裡模擬
 * api/options.php、api/accidents.php、api/accident_detail.php 的回應，
 * 回傳格式與 docs/api/accidents.md 相同（只回傳 data 的部分）。
 * 也模擬 api/watchlists.php（docs/api/watchlists.md），清單只存在記憶體裡。
 * 後端完成後就不會載入這個檔案。
 */
window.createMockApi = function createMockApi(dataUrl) {
  let loading = null;

  // 示範用的關注清單（假設登入的使用者已有兩個清單）
  const watchlists = [
    { id: 2, name: '學校周邊', locations: new Set() },
    { id: 1, name: '通勤路線', locations: new Set() },
  ];
  let nextWatchlistId = 3;
  let nextItemId = 1;

  // 同一個座標視為同一個地點（真實資料裡 location_id 由 Locations 表決定）
  function locationIdOf(data, item) {
    if (!data.locationIds) {
      data.locationIds = new Map();
      data.accidents.forEach((a) => {
        const key = `${a.lat},${a.lng}`;
        if (!data.locationIds.has(key)) data.locationIds.set(key, a.id);
      });
    }
    return data.locationIds.get(`${item.lat},${item.lng}`);
  }

  function mockError(status, code, message) {
    const err = new Error(message);
    err.status = status;
    err.code = code;
    return err;
  }

  function load() {
    if (!loading) {
      loading = fetch(dataUrl).then((res) => {
        if (!res.ok) throw new Error('無法讀取示範資料');
        return res.json();
      });
    }
    return loading;
  }

  // 模擬網路延遲，讓「載入中」的畫面也測得到
  const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

  function matches(item, p) {
    if (item.lat < p.south || item.lat > p.north || item.lng < p.west || item.lng > p.east) return false;
    if (p.year && item.year !== Number(p.year)) return false;
    if (p.city && item.city !== p.city) return false;
    if (p.district && item.district !== p.district) return false;
    if (p.severity && !p.severity.split(',').includes(item.severity)) return false;
    if (p.hour_from !== undefined && p.hour_from !== '' && item.hour < Number(p.hour_from)) return false;
    if (p.hour_to !== undefined && p.hour_to !== '' && item.hour >= Number(p.hour_to)) return false;
    if (p.weather && item.weather !== Number(p.weather)) return false;
    if (p.party_type && !item.parties.includes(Number(p.party_type))) return false;
    return true;
  }

  return {
    async options() {
      const data = await load();
      await delay(150);
      return data.options;
    },

    async accidents(params, signal) {
      const data = await load();
      await delay(250);
      if (signal && signal.aborted) throw new DOMException('aborted', 'AbortError');

      const rows = data.accidents.filter((item) => matches(item, params));

      if (params.mode === 'grid') {
        const factor = 10 ** Number(params.precision || 2);
        const cells = new Map();
        rows.forEach((item) => {
          const key = `${Math.round(item.lat * factor)},${Math.round(item.lng * factor)}`;
          const cell = cells.get(key) || { latSum: 0, lngSum: 0, count: 0, a1: 0 };
          cell.latSum += item.lat;
          cell.lngSum += item.lng;
          cell.count += 1;
          if (item.severity === 'A1') cell.a1 += 1;
          cells.set(key, cell);
        });
        const list = [...cells.values()].map((c) => ({
          lat: c.latSum / c.count, lng: c.lngSum / c.count, count: c.count, a1: c.a1,
        }));
        return {
          mode: 'grid',
          precision: Number(params.precision || 2),
          total: rows.length,
          cells: list.sort((a, b) => b.count - a.count).slice(0, 5000),
        };
      }

      const page = Number(params.page || 1);
      const perPage = Math.min(Number(params.per_page || 1000), 1000);
      const start = (page - 1) * perPage;
      return {
        mode: 'points',
        page,
        per_page: perPage,
        total: rows.length,
        has_more: start + perPage < rows.length,
        items: rows.slice(start, start + perPage).map(({ id, lat, lng, severity }) => ({ id, lat, lng, severity })),
      };
    },

    async detail(id) {
      const data = await load();
      await delay(200);
      const item = data.accidents.find((a) => a.id === Number(id));
      if (!item) throw new Error('查無此事故');
      const weather = data.options.weather.find((w) => w.id === item.weather);
      return {
        id: item.id,
        occurred_at: item.occurred_at,
        severity: item.severity,
        deaths: item.deaths,
        injuries: item.injuries,
        city: item.city,
        district: item.district,
        address: `示範路段（假資料 #${item.id}）`,
        location_id: locationIdOf(data, item),
        weather: weather ? weather.name : '',
        light: item.light,
        road_type: item.road_type,
        parties: item.parties.map((typeId, i) => {
          const type = data.options.party_types.find((t) => t.id === typeId);
          return { party_no: i + 1, major: type.major, name: type.name };
        }),
      };
    },

    // ---------- 關注清單（docs/api/watchlists.md） ----------
    // 只存在瀏覽器記憶體裡，重新整理頁面就會還原成預設的兩個清單。

    async watchlists(locationId) {
      await delay(150);
      return {
        watchlists: watchlists.map((w) => ({
          id: w.id,
          name: w.name,
          item_count: w.locations.size,
          contains: locationId ? w.locations.has(Number(locationId)) : false,
        })),
      };
    },

    async createWatchlist(name) {
      await delay(150);
      const trimmed = String(name || '').trim();
      if (!trimmed || trimmed.length > 50) throw mockError(400, 'bad_request', '清單名稱需為 1–50 字');
      const list = { id: nextWatchlistId++, name: trimmed, locations: new Set() };
      watchlists.unshift(list);
      return { id: list.id, name: list.name };
    },

    async addToWatchlist(watchlistId, locationId) {
      await delay(150);
      const list = watchlists.find((w) => w.id === Number(watchlistId));
      if (!list) throw mockError(404, 'not_found', '找不到這個關注清單');
      if (list.locations.has(Number(locationId))) throw mockError(409, 'already_exists', '這個地點已經在清單裡');
      list.locations.add(Number(locationId));
      return { item_id: nextItemId++, watchlist_id: list.id, location_id: Number(locationId) };
    },
  };
};
