const SEARCH_API = '../php/search.php';

document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const rawCategory = params.get('category') || 'whisky';
  const category = (rawCategory === 'paper') ? 'cigarette' : rawCategory;

  const categoryNames = {
    whisky: 'ウイスキー',
    cocktail: 'カクテル',
    sake: '日本酒',
    wine: 'ワイン',
    cigarette: '紙タバコ',
    vape: '電子タバコ'
  };

  const catBadge = document.getElementById('selectedCategoryBadge');
  if (catBadge) {
    catBadge.textContent = '◆ ' + (categoryNames[category] || 'お酒');
  }

  const countryLabel = document.getElementById('countryLabel');
  const countryInput = document.getElementById('countryInput');
  const countryList = document.getElementById('countryDatalist');
  const makerList = document.getElementById('makerDatalist');
  const brandList = document.getElementById('brandDatalist');

  if (category === 'sake') {
    if (countryLabel) countryLabel.textContent = '製造都道府県';
    if (countryInput) countryInput.placeholder = '例: 新潟県, 京都府...';
  } else if (category !== 'cocktail') {
    if (countryLabel) countryLabel.textContent = '製造国';
    if (countryInput) countryInput.placeholder = '例: スコットランド, 日本...';
  }

  function fillDatalist(listEl, values) {
    if (!listEl) return;
    listEl.replaceChildren();
    for (const v of values || []) {
      const opt = document.createElement('option');
      opt.value = v;
      listEl.appendChild(opt);
    }
  }

  async function loadOptions() {
    try {
      const res = await fetch(SEARCH_API + '?mode=options&category=' + encodeURIComponent(category));
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'error');
      fillDatalist(countryList, data.countries);
      fillDatalist(makerList, data.makers);
      fillDatalist(brandList, data.brands);

      if (category === 'vape') {
        const updateCheckboxes = (id, name, values) => {
          const box = document.getElementById(id);
          if (!box) return;
          box.replaceChildren();
          for (const value of values) {
            const label = document.createElement('label');
            label.className = 'checkbox-item';
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.name = name + '[]';
            input.value = value;
            label.append(input, document.createTextNode(' ' + value));
            box.append(label);
          }
          if (!values.length) box.textContent = '登録データがありません';
        };
        updateCheckboxes('vapeLineOptions', 'vape_line', data.vape_lines || []);
        updateCheckboxes('vapeTypeOptions', 'vape_type', data.vape_types || []);
      }
    } catch (e) {
      console.error('候補の取得に失敗しました', e);
    }
  }

  const basicInfoSection = document.getElementById('basicInfoSection');
  if (basicInfoSection) {
    basicInfoSection.style.display = (category === 'cocktail') ? 'none' : 'block';
  }

  const whiskyOpts = document.getElementById('whiskySpecific');
  const sakeOpts = document.getElementById('sakeSpecific');
  const wineOpts = document.getElementById('wineSpecific');
  const cocktailOpts = document.getElementById('cocktailSpecific');
  const paperOpts = document.getElementById('paperSpecific');

  if (whiskyOpts) whiskyOpts.style.display = (category === 'whisky') ? 'block' : 'none';
  if (sakeOpts) sakeOpts.style.display = (category === 'sake') ? 'block' : 'none';
  if (wineOpts) wineOpts.style.display = (category === 'wine') ? 'block' : 'none';
  if (cocktailOpts) cocktailOpts.style.display = (category === 'cocktail') ? 'block' : 'none';
  if (paperOpts) paperOpts.style.display = (category === 'cigarette') ? 'block' : 'none';

  const normalGrid = document.querySelector('#searchForm > .filter-grid');
  const vapeGrid = document.getElementById('vapeFilterGrid');
  if (category === 'vape') {
    if (normalGrid) {
      normalGrid.hidden = true;
      normalGrid.style.display = 'none';
    }
    if (vapeGrid) vapeGrid.hidden = false;
  }

  if (category === 'cigarette') {
    ['scoreSection', 'countryFilterGroup', 'ageFilterGroup', 'abvFilterGroup'].forEach(id => {
      const el = document.getElementById(id);
      if (el) el.style.display = 'none';
    });
    const yen = [300, 400, 450, 500, 550, 600];
    document.querySelectorAll('select[name="price_min"], select[name="price_max"]').forEach(sel => {
      const firstOption = sel.options[0] ? sel.options[0].cloneNode(true) : null;
      sel.replaceChildren();
      if (firstOption) sel.appendChild(firstOption);
      yen.forEach(v => {
        const opt = document.createElement('option');
        opt.value = String(v);
        opt.textContent = `${v}円`;
        sel.appendChild(opt);
      });
    });
  }

  const ratingInputs = document.querySelectorAll('.rating-options input[type="radio"]');
  ratingInputs.forEach(radio => {
    radio.addEventListener('mousedown', function() {
      this.dataset.wasChecked = this.checked ? "true" : "false";
    });

    radio.addEventListener('click', function() {
      if (this.dataset.wasChecked === "true") {
        this.checked = false;
        this.dataset.wasChecked = "false";
        this.dispatchEvent(new Event('change', { bubbles: true }));
      } else {
        this.dataset.wasChecked = "true";
        document.querySelectorAll(`input[type="radio"][name="${this.name}"]`).forEach(other => {
          if (other !== this) other.dataset.wasChecked = "false";
        });
      }
    });
  });

  const form = document.getElementById('searchForm');
  const grid = document.getElementById('resultGrid');
  const countEl = document.getElementById('resultCount');
  const pagerEl = document.getElementById('pager');

  const STATE_STORAGE_KEY = `shikonoryoiki_search_state_${category}`;

  function saveSearchState(page) {
    if (!form) return;
    const fields = [];
    const elements = Array.from(form.elements);

    for (const el of elements) {
      if (!el.name) continue;
      if (el.type === 'checkbox' || el.type === 'radio') {
        if (el.checked) {
          fields.push({ name: el.name, type: el.type, value: el.value });
        }
      } else {
        fields.push({ name: el.name, type: el.type, value: el.value });
      }
    }

    try {
      sessionStorage.setItem(STATE_STORAGE_KEY, JSON.stringify({
        category,
        page: Number(page) || 1,
        fields
      }));
    } catch (e) {
      console.warn('検索状態の保存に失敗しました', e);
    }
  }

  function restoreSearchState() {
    let raw = null;
    try {
      raw = sessionStorage.getItem(STATE_STORAGE_KEY);
    } catch (e) {
      return 1;
    }
    if (!raw || !form) return 1;

    try {
      const saved = JSON.parse(raw);
      if (!saved || saved.category !== category || !Array.isArray(saved.fields)) {
        return 1;
      }

      form.querySelectorAll('input[type="checkbox"], input[type="radio"]').forEach(el => {
        el.checked = false;
        el.dataset.wasChecked = 'false';
      });

      for (const item of saved.fields) {
        if (item.type === 'checkbox') {
          const cb = Array.from(form.querySelectorAll(`input[type="checkbox"][name="${CSS.escape(item.name)}"]`))
            .find(el => el.value === item.value);
          if (cb) cb.checked = true;
        } else if (item.type === 'radio') {
          const rb = Array.from(form.querySelectorAll(`input[type="radio"][name="${CSS.escape(item.name)}"]`))
            .find(el => el.value === item.value);
          if (rb) {
            rb.checked = true;
            rb.dataset.wasChecked = 'true';
          }
        } else {
          const el = form.elements.namedItem(item.name);
          if (el && 'value' in el) {
            el.value = item.value;
          }
        }
      }

      return Number(saved.page) > 0 ? Number(saved.page) : 1;
    } catch (e) {
      console.warn('検索状態の復元に失敗しました', e);
      return 1;
    }
  }

  function renderPager(current, total) {
    pagerEl.replaceChildren();
    if (total <= 1) return;
    const add = (label, page, disabled = false, active = false) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'clear-btn';
      b.textContent = label;
      b.disabled = disabled;
      if (active) { b.style.borderColor = 'var(--gold)'; b.style.color = 'var(--gold)'; }
      if (disabled) b.style.opacity = '0.4';
      if (!disabled && !active) b.addEventListener('click', () => {
        runSearch(page);
        window.scrollTo({ top: grid.offsetTop - 200, behavior: 'smooth' });
      });
      pagerEl.appendChild(b);
    };
    add('← 前へ', current - 1, current === 1);
    let last = 0;
    for (let i = 1; i <= total; i++) {
      if (i === 1 || i === total || Math.abs(i - current) <= 2) {
        if (last && i - last > 1) {
          const dots = document.createElement('span');
          dots.textContent = '…';
          dots.style.color = 'var(--muted)';
          pagerEl.appendChild(dots);
        }
        add(String(i), i, false, i === current);
        last = i;
      }
    }
    add('次へ →', current + 1, current === total);
  }

  function buildResultCard(p) {
    const a = document.createElement('a');
    a.className = 'answer-card';
    a.href = `detail.html?id=${encodeURIComponent(p.product_id)}&from=search&category=${encodeURIComponent(category)}`;

    const badge = document.createElement('span');
    badge.style.cssText = 'font-size:11px;color:var(--gold);';
    badge.textContent = category.toUpperCase();

    const title = document.createElement('strong');
    title.style.cssText = 'font-size:16px;color:var(--cream);';
    title.textContent = p.product_name;

    const subText = (category === 'cigarette')
      ? [
          p.brand,
          p.tar_mg != null ? `タール ${Number(p.tar_mg)}mg` : null,
          p.nicotine_mg != null ? `ニコチン ${Number(p.nicotine_mg)}mg` : null,
          p.price != null ? Number(p.price).toLocaleString() + '円' : null
        ].filter(Boolean).join(' / ')
      : (category === 'vape')
        ? [
            p.product_line, p.type_label,
            p.strength_score != null ? `吸いごたえ ${Number(p.strength_score)}/5` : '吸いごたえ 未評価',
            p.aroma_score != null ? `香り ${Number(p.aroma_score)}/5` : null,
            p.richness_score != null ? `コク ${Number(p.richness_score)}/5` : null
          ].filter(Boolean).join(' / ')
        : [
            p.prefecture || p.country_name || p.base_liquor_name,
            p.abv ? p.abv + '%' : null
          ].filter(Boolean).join(' / ');

    const sub = document.createElement('span');
    sub.style.cssText = 'font-size:12px;color:#aaa;';
    sub.textContent = subText;

    const more = document.createElement('small');
    more.style.color = 'var(--muted)';
    more.textContent = '詳細を見る →';

    a.append(badge, title, sub, more);
    return a;
  }

  async function runSearch(page = 1) {
    saveSearchState(page);
    const q = new URLSearchParams(new FormData(form));
    if (category === 'vape') {
      for (const key of [...q.keys()]) {
        if (key !== 'keyword' && !key.startsWith('vape_')) q.delete(key);
      }
    }
    q.set('category', category);
    q.set('page', page);
    try {
      const res = await fetch(SEARCH_API + '?' + q.toString());
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'error');

      const totalPages = Math.max(1, Math.ceil(data.total / data.per_page));
      const from = data.total ? (data.page - 1) * data.per_page + 1 : 0;
      const to = Math.min(data.page * data.per_page, data.total);
      countEl.textContent = `${data.total} 件見つかりました（${from}〜${to} 件を表示）`;
      renderPager(data.page, totalPages);

      grid.replaceChildren();
      const items = Array.isArray(data.items) ? data.items : [];
      if (items.length) {
        items.forEach(p => grid.appendChild(buildResultCard(p)));
      } else {
        const empty = document.createElement('p');
        empty.style.color = 'var(--muted)';
        empty.textContent = '該当する商品がありません。';
        grid.appendChild(empty);
      }
    } catch (e) {
      console.error(e);
      countEl.textContent = '検索に失敗しました。';
      grid.replaceChildren();
      pagerEl.replaceChildren();
    }
  }

  window.runSearch = runSearch;
  form.addEventListener('submit', e => { e.preventDefault(); runSearch(1); });
  loadOptions().then(() => {
    const restoredPage = restoreSearchState();
    runSearch(restoredPage);
  });
});

function resetFilters() {
  const form = document.getElementById('searchForm');
  if (form) {
    form.reset();
    document.querySelectorAll('.rating-options input[type="radio"]').forEach(radio => {
      radio.dataset.wasChecked = "false";
    });
    const params = new URLSearchParams(window.location.search);
    const rawCategory = params.get('category') || 'whisky';
    const category = (rawCategory === 'paper') ? 'cigarette' : rawCategory;
    try {
      sessionStorage.removeItem(`shikonoryoiki_search_state_${category}`);
    } catch (e) {}
    if (window.runSearch) window.runSearch(1);
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const scrollTopBtn = document.getElementById('scrollTopBtn');
  if (!scrollTopBtn) return;

  window.addEventListener('scroll', () => {
    if (window.scrollY > 250) {
      scrollTopBtn.classList.add('is-visible');
    } else {
      scrollTopBtn.classList.remove('is-visible');
    }
  }, { passive: true });

  scrollTopBtn.addEventListener('click', () => {
    window.scrollTo({
      top: 0,
      behavior: 'smooth'
    });
  });
});