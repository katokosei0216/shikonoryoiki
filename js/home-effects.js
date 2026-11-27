/*
 * 嗜好の領域：ホーム限定の隠し演出
 * 嗜好の領域 x3 -> 全ボタン虹色
 * お酒 x3       -> 全ボタン回転（0.85秒/周）
 * タバコ x3     -> 全ボタンDVD反射移動（毎秒620〜836px）
 * どれも同じ場所をもう3回押すと解除。三機能同時発動可能。
 * マイページ下の透明ボタン1回で、3機能をまとめてON/OFF。
 */
(() => {
  'use strict';

  // 旧 index.js の動的読み込みとの互換性を維持する。
  window.__shikoHomeEffectsBootstrap = true;
  window.__shikoHomeEffectsInstalled = true;
  if (!document.body.classList.contains('home-body')) return;
  // 同じスクリプトが二度読み込まれてもクリックイベントを重複登録しない。
  if (window.__shikoFixedEffectsInstalled) return;
  window.__shikoFixedEffectsInstalled = true;

  const body = document.body;
  const header = document.getElementById('siteHeader');
  const alcohol = document.querySelector('.alcohol-section .section-label');
  const tobacco = document.querySelector('.tobacco-section .section-label');
  const masterButton = document.getElementById('shikoAllEffectsToggle');
  if (!alcohol || !tobacco) return;

  // 設定値（従来の発動条件・速度を維持）
  const TRIGGER_CLICK_COUNT = 3;
  const TRIGGER_INTERVAL_MS = 2000;
  const NOTICE_DURATION_MS = 1200;
  const DVD_BASE_SPEED = 620;
  const DVD_SPEED_STEP = 42;
  const DVD_RANDOM_SPEED = 48;
  const MAX_FRAME_DELTA_SECONDS = .045;

  // 演出対象と状態
  const TARGET_SELECTOR = [
    '.alcohol-grid > .preference-card',
    '.tobacco-grid > .preference-card',
    '.bottom-navigation > .bottom-panel',
  ].join(', ');
  const registered = new Set();
  let moving = false;
  let frames = [];
  let animationId = null;
  let prevFrame = 0;

  function addTarget(node) {
    if (registered.has(node)) return;
    registered.add(node);
    node.classList.add('secret-motion-target');
    node.classList.add('secret-rainbow-surface');
    if (moving) fly(node);
  }

  function scanTargets() {
    document.querySelectorAll(TARGET_SELECTOR).forEach(addTarget);
    const userButton = header?.querySelector('.header-user .login-button');
    if (userButton) addTarget(userButton);
  }

  // タイトルは共通JSで後から挿入されるため、イベントを親に委譲する。
  const recent = new Map();
  function triple(key, toggle) {
    const now = performance.now();
    const state = recent.get(key) || {count: 0, last: -9999};
    state.count = now - state.last < TRIGGER_INTERVAL_MS ? state.count + 1 : 1;
    state.last = now;
    if (state.count >= TRIGGER_CLICK_COUNT) {
      state.count = 0;
      state.last = -9999;
      toggle();
    }
    recent.set(key, state);
  }
  function setPressed(el, enabled) { el.setAttribute('aria-pressed', String(enabled)); }
  let toastTimer;
  function notice(message) {
    let toast = document.getElementById('shiko-secret-status');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'shiko-secret-status';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('visible'), NOTICE_DURATION_MS);
  }
  function makeTrigger(node, label) {
    node.classList.add('home-secret-trigger');
    node.setAttribute('role', 'button');
    node.setAttribute('tabindex', '0');
    node.setAttribute('aria-label', label);
    setPressed(node, false);
  }

  // 3機能すべて有効になっている場合だけ、一括ボタンをONとして扱う。
  function allEffectsAreOn() {
    return body.classList.contains('secret-rainbow') &&
           body.classList.contains('secret-spinning') && moving;
  }
  function syncMasterButton() {
    if (masterButton) masterButton.setAttribute('aria-pressed', String(allEffectsAreOn()));
  }
  // 虹色モード：発光用のクラスとタイトルの状態を同期する。
  function toggleRainbow() {
    const on = body.classList.toggle('secret-rainbow');
    notice(`虹色モード ${on ? 'ON' : 'OFF'}`);
    const title = header?.querySelector('.header-title-text');
    if (title) setPressed(title, on);
    syncMasterButton();
  }

  // 回転モード：DVD移動中は回転後の大きさに合わせて座標を補正する。
  function toggleSpin() {
    scanTargets();
    const on = body.classList.toggle('secret-spinning');
    notice(`回転モード ${on ? 'ON' : 'OFF'}`);
    setPressed(alcohol, on);
    if (moving) clampFrames();
    syncMasterButton();
  }

  // 細長い角度のまま真っすぐ移動し、端に当たったら反射する。
  function velocityFor(index) {
    const angle = ((24 + Math.random() * 36) + (index % 4) * 90) * Math.PI / 180;
    const speed = DVD_BASE_SPEED + (index % 5) * DVD_SPEED_STEP + Math.random() * DVD_RANDOM_SPEED;
    return { vx: speed * Math.cos(angle), vy: speed * Math.sin(angle) };
  }

  function boundary(item) {
    const diagonal = Math.hypot(item.w, item.h);
    const rotating = body.classList.contains('secret-spinning');
    const mx = Math.max(5,
      rotating ? (diagonal - item.w) / 2 + 6 : 5);
    const my = Math.max(5, rotating ? (diagonal - item.h) / 2 + 6 : 5);
    const minX = Math.min(mx, Math.max(0, (innerWidth - item.w) / 2));
    const minY = Math.min(my, Math.max(0, (innerHeight - item.h) / 2));
    return {
      minX, minY,
      maxX: Math.max(minX, innerWidth - item.w - mx),
      maxY: Math.max(minY, innerHeight - item.h - my),
    };
  }
  function place(item) {
    item.el.style.translate = `${item.x.toFixed(2)}px ${item.y.toFixed(2)}px`;
  }
  function clampFrames() {
    for (const item of frames) {
      const b = boundary(item);
      item.x = Math.max(b.minX, Math.min(b.maxX, item.x));
      item.y = Math.max(b.minY, Math.min(b.maxY, item.y));
      place(item);
    }
  }
  function fly(el) {
    if (frames.some(item => item.el === el)) return;
    const rect = el.getBoundingClientRect();
    const w = el.offsetWidth;
    const h = el.offsetHeight;
    if (w < 1 || h < 1) return;

    const parent = el.parentNode;
    if (!parent) return;
    const placeholder = document.createElement('span');
    placeholder.className = 'home-secret-placeholder';
    placeholder.style.display = getComputedStyle(el).display === 'inline' ? 'inline-block' : 'block';
    placeholder.style.width = `${w}px`;
    placeholder.style.height = `${h}px`;
    parent.insertBefore(placeholder, el);

    const originalStyle = el.getAttribute('style');
    // アニメーション中の要素を別親へ移動すると、Chromium が以前の描画座標を
    // キャッシュする場合があるため、一度停止して移動後に再起動する。
    el.style.setProperty('animation', 'none', 'important');
    void el.offsetWidth;
    el.style.width = `${w}px`;
    el.style.height = `${h}px`;
    el.classList.add('home-secret-flyer');
    body.appendChild(el);

    const vector = velocityFor(frames.length);
    const item = {
      el, placeholder, originalStyle,
      w, h,
      x: rect.left + (rect.width - w) / 2,
      y: rect.top + (rect.height - h) / 2,
      ...vector,
    };
    frames.push(item);
    clampFrames();
    void el.offsetWidth;
    if (originalStyle && /(?:^|;)\s*animation\s*:/.test(originalStyle)) {
      // 元からインライン指定されていた animation があれば戻す。
      const temp = document.createElement('div');
      temp.setAttribute('style', originalStyle);
      el.style.setProperty('animation', temp.style.getPropertyValue('animation'), temp.style.getPropertyPriority('animation'));
    } else {
      el.style.removeProperty('animation');
    }
  }
  function animate(time) {
    if (!moving) return;
    const delta = prevFrame ? Math.min((time - prevFrame) / 1000, MAX_FRAME_DELTA_SECONDS) : 0;
    prevFrame = time;
    for (const item of frames) {
      const b = boundary(item);
      item.x += item.vx * delta;
      item.y += item.vy * delta;
      if (item.x < b.minX) { item.x = b.minX + (b.minX - item.x); item.vx = Math.abs(item.vx); }
      if (item.x > b.maxX) { item.x = b.maxX - (item.x - b.maxX); item.vx = -Math.abs(item.vx); }
      if (item.y < b.minY) { item.y = b.minY + (b.minY - item.y); item.vy = Math.abs(item.vy); }
      if (item.y > b.maxY) { item.y = b.maxY - (item.y - b.maxY); item.vy = -Math.abs(item.vy); }
      item.x = Math.max(b.minX, Math.min(b.maxX, item.x));
      item.y = Math.max(b.minY, Math.min(b.maxY, item.y));
      place(item);
    }
    animationId = requestAnimationFrame(animate);
  }
  function stopMoving() {
    if (!moving) return;
    moving = false;
    cancelAnimationFrame(animationId);
    animationId = null;
    prevFrame = 0;
    for (const item of frames) {
      if (item.placeholder.parentNode) {
        item.placeholder.parentNode.insertBefore(item.el, item.placeholder);
        item.placeholder.remove();
      }
      item.el.classList.remove('home-secret-flyer');
      if (item.originalStyle === null) item.el.removeAttribute('style');
      else item.el.setAttribute('style', item.originalStyle);
    }
    frames = [];
    body.classList.remove('secret-moving');
    setPressed(tobacco, false);
    syncMasterButton();
  }
  function toggleMove() {
    if (moving) { stopMoving(); notice('DVD移動モード OFF'); return; }
    moving = true;
    body.classList.add('secret-moving');
    notice('DVD移動モード ON');
    setPressed(tobacco, true);
    scanTargets();
    for (const el of [...registered]) if (el.isConnected) fly(el);
    prevFrame = 0;
    animationId = requestAnimationFrame(animate);
    syncMasterButton();
  }

  // マイページ下の透明ボタンはワンクリックで3つの状態を揃える。
  // 一部だけONなら全部ONにし、全部ONなら全部OFFにする。
  function toggleAllEffects() {
    const enable = !allEffectsAreOn();
    if (body.classList.contains('secret-rainbow') !== enable) toggleRainbow();
    if (body.classList.contains('secret-spinning') !== enable) toggleSpin();
    if (moving !== enable) toggleMove();
    syncMasterButton();
    notice(`全演出 ${enable ? 'ON' : 'OFF'}`);
  }

  // イベント登録・初期化
  masterButton?.addEventListener('click', toggleAllEffects);
  syncMasterButton();

  makeTrigger(alcohol, 'お酒：3回クリックで全ボタンの回転を切り替え');
  makeTrigger(tobacco, 'タバコ：3回クリックで全ボタンの高速DVD風移動を切り替え');
  alcohol.addEventListener('click', () => triple('spin', toggleSpin));
  tobacco.addEventListener('click', () => triple('move', toggleMove));
  for (const node of [alcohol, tobacco]) {
    node.addEventListener('keydown', event => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        node.click();
      }
    });
  }
  function prepareTitle() {
    const title = header?.querySelector('.header-title-text');
    if (title && !title.classList.contains('home-secret-trigger')) {
      makeTrigger(title, '嗜好の領域：3回クリックで全ボタンの虹色発光を切り替え');
      setPressed(title, body.classList.contains('secret-rainbow'));
    }
  }
  header?.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest('.header-title-text')) {
      triple('rainbow', toggleRainbow);
    }
  });
  header?.addEventListener('keydown', event => {
    const title = event.target instanceof Element && event.target.closest('.header-title-text');
    if (title && (event.key === 'Enter' || event.key === ' ')) {
      event.preventDefault();
      title.click();
    }
  });
  const observer = header && new MutationObserver(() => {
    scanTargets();
    prepareTitle();
  });
  observer?.observe(header, {childList: true, subtree: true});
  window.addEventListener('resize', clampFrames);
  window.addEventListener('pagehide', stopMoving);
  scanTargets();
  prepareTitle();
  window.shikoEffectsReady = true;
})();
