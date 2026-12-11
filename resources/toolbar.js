(() => {
  const TAG = 'identity-dev-toolbar';
  if (customElements.get(TAG)) return;

  const KEY = 'identity-dev:toolbar:open';
  const CORNER_KEY = 'identity-dev:toolbar:corner';
  const CORNERS = ['bl', 'br', 'tl', 'tr'];
  const DRAG_THRESHOLD = 6;
  const COOKIE = 'XSRF-TOKEN';
  const STYLES = `
    :host { all: initial; display: flex; flex-direction: column; align-items: flex-start; position: fixed; left: 12px; bottom: 12px; z-index: 2147483000; font: 13px/1.4 system-ui, sans-serif; color-scheme: dark; }
    :host([data-corner="br"]:not([data-dragging])) { left: auto; right: 12px; align-items: flex-end; }
    :host([data-corner="tl"]:not([data-dragging])) { top: 12px; bottom: auto; flex-direction: column-reverse; }
    :host([data-corner="tr"]:not([data-dragging])) { left: auto; right: 12px; top: 12px; bottom: auto; flex-direction: column-reverse; align-items: flex-end; }
    .pill, .user, .signout, .lock { font: inherit; color: inherit; cursor: pointer; border: 1px solid #556; background: #1b1d24; border-radius: 999px; padding: 5px 12px; }
    .pill { box-shadow: 0 2px 10px #0006; touch-action: none; user-select: none; cursor: grab; }
    :host([data-dragging]) .pill { cursor: grabbing; }
    .pill:focus-visible, .user:focus-visible, .signout:focus-visible, .lock:focus-visible, .search:focus-visible { outline: 2px solid #8ab4ff; outline-offset: 2px; }
    .panel { margin-bottom: 8px; width: min(360px, calc(100vw - 24px)); max-height: min(70vh, 520px); overflow: auto; padding: 10px; border: 1px solid #556; border-radius: 10px; background: #14161c; color: #eee; box-shadow: 0 6px 24px #0008; }
    :host([data-corner^="t"]) .panel { margin-bottom: 0; margin-top: 8px; }
    .panel[hidden] { display: none; }
    .head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
    .actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
    .who { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .search { box-sizing: border-box; width: 100%; padding: 6px 8px; margin-bottom: 8px; font: inherit; color: inherit; background: #0c0d11; border: 1px solid #556; border-radius: 6px; }
    .status { margin: 0 0 8px; color: #ffb4a8; }
    .status:empty { display: none; }
    h2 { margin: 8px 0 4px; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #9aa; }
    ul { list-style: none; margin: 0; padding: 0; }
    li { margin: 0 0 4px; }
    .user { display: block; width: 100%; text-align: left; border-radius: 8px; }
    .user[aria-current="true"] { border-color: #8ab4ff; background: #202a40; }
    .name { display: block; }
    .email, .roles { display: block; color: #9aa; font-size: 12px; overflow: hidden; text-overflow: ellipsis; }
    .label { float: right; font-size: 11px; color: #cdd; }
    .empty { color: #9aa; margin: 4px 0; }
  `;

  const sheet = new CSSStyleSheet();
  sheet.replaceSync(STYLES);

  const readOpen = () => {
    try { return localStorage.getItem(KEY) === '1'; } catch (error) { return false; }
  };
  const writeOpen = (open) => {
    try { localStorage.setItem(KEY, open ? '1' : '0'); } catch (error) { return; }
  };
  const readCorner = () => {
    try { return localStorage.getItem(CORNER_KEY) || 'bl'; } catch (error) { return 'bl'; }
  };
  const writeCorner = (corner) => {
    try { localStorage.setItem(CORNER_KEY, corner); } catch (error) { return; }
  };

  const token = () => {
    const pair = document.cookie.split('; ').find((cookie) => cookie.startsWith(COOKIE + '='));
    return pair ? decodeURIComponent(pair.slice(COOKIE.length + 1)) : '';
  };

  const node = (name, className, text) => {
    const element = document.createElement(name);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  };

  class Toolbar extends HTMLElement {
    connectedCallback() {
      if (this.shadowRoot) return;
      this.current = this.dataset.user || '';
      this.timer = 0;
      this.drag = null;
      this.suppressClick = false;
      this.build(this.attachShadow({ mode: 'open' }));
      this.dock(readCorner(), false);
      this.show(readOpen());
    }

    build(root) {
      this.dragSheet = new CSSStyleSheet();
      root.adoptedStyleSheets = [sheet, this.dragSheet];
      this.panel = node('div', 'panel');
      this.panel.id = 'panel';
      this.who = node('span', 'who');
      this.signout = node('button', 'signout', 'Sign out');
      this.signout.type = 'button';
      this.signout.addEventListener('click', () => this.post(this.dataset.logout));
      const actions = node('div', 'actions');
      actions.append(this.signout);
      if (this.dataset.lock) {
        this.lock = node('button', 'lock', 'Lock');
        this.lock.type = 'button';
        this.lock.addEventListener('click', () => this.post(this.dataset.lock));
        actions.append(this.lock);
      }
      const head = node('div', 'head');
      head.append(this.who, actions);
      this.search = node('input', 'search');
      this.search.type = 'search';
      this.search.id = 'search';
      this.search.placeholder = 'Search by name, address or role';
      this.search.setAttribute('aria-label', 'Search users');
      this.search.addEventListener('input', () => this.later());
      this.status = node('p', 'status');
      this.status.setAttribute('role', 'status');
      this.lists = node('div', 'lists');
      this.panel.append(head, this.search, this.status, this.lists);
      this.pill = node('button', 'pill');
      this.pill.type = 'button';
      this.pill.id = 'pill';
      this.pill.setAttribute('aria-controls', 'panel');
      this.pill.addEventListener('pointerdown', (event) => this.startDrag(event));
      this.pill.addEventListener('pointermove', (event) => this.moveDrag(event));
      this.pill.addEventListener('pointerup', (event) => this.finishDrag(event));
      this.pill.addEventListener('pointercancel', (event) => this.finishDrag(event));
      this.pill.addEventListener('click', () => {
        if (this.suppressClick) {
          this.suppressClick = false;
          return;
        }
        this.show(this.panel.hidden, true);
      });
      this.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !this.panel.hidden) this.show(false, true); });
      root.append(this.panel, this.pill);
    }

    dock(corner, remember) {
      const next = CORNERS.includes(corner) ? corner : 'bl';
      this.dataset.corner = next;
      if (remember) writeCorner(next);
    }

    startDrag(event) {
      if (event.button !== 0) return;
      const rect = this.getBoundingClientRect();
      this.drag = { id: event.pointerId, startX: event.clientX, startY: event.clientY, left: rect.left, top: rect.top, width: rect.width, height: rect.height, moved: false };
      try { this.pill.setPointerCapture(event.pointerId); } catch (error) {}
    }

    moveDrag(event) {
      if (!this.drag || event.pointerId !== this.drag.id) return;
      const dx = event.clientX - this.drag.startX;
      const dy = event.clientY - this.drag.startY;
      if (!this.drag.moved && Math.hypot(dx, dy) < DRAG_THRESHOLD) return;
      this.drag.moved = true;
      this.setAttribute('data-dragging', '');
      const x = Math.min(Math.max(12, this.drag.left + dx), Math.max(12, window.innerWidth - this.drag.width - 12));
      const y = Math.min(Math.max(12, this.drag.top + dy), Math.max(12, window.innerHeight - this.drag.height - 12));
      this.dragSheet.replaceSync(':host([data-dragging]) { left: ' + Math.round(x) + 'px; top: ' + Math.round(y) + 'px; right: auto; bottom: auto; }');
    }

    finishDrag(event) {
      if (!this.drag || event.pointerId !== this.drag.id) return;
      const wasMoved = this.drag.moved;
      const pillRect = this.pill.getBoundingClientRect();
      this.drag = null;
      this.removeAttribute('data-dragging');
      this.dragSheet.replaceSync('');
      try { this.pill.releasePointerCapture(event.pointerId); } catch (error) {}
      if (!wasMoved) return;
      const vertical = (pillRect.top + pillRect.height / 2) < window.innerHeight / 2 ? 't' : 'b';
      const horizontal = (pillRect.left + pillRect.width / 2) < window.innerWidth / 2 ? 'l' : 'r';
      this.dock(vertical + horizontal, true);
      if (event.type === 'pointerup') {
        this.suppressClick = true;
        setTimeout(() => { this.suppressClick = false; }, 0);
      }
    }

    show(open, remember) {
      this.panel.hidden = !open;
      this.pill.setAttribute('aria-expanded', String(open));
      this.label();
      if (remember) writeOpen(open);
      if (open) this.load();
    }

    label() {
      const prefix = this.dataset.label || 'Dev';
      this.pill.textContent = prefix + ': ' + (this.current || 'guest');
      this.who.textContent = this.current || 'Not signed in';
      this.signout.hidden = !this.current;
    }

    later() {
      clearTimeout(this.timer);
      this.timer = setTimeout(() => this.load(), 250);
    }

    async load() {
      const response = await this.ask(this.dataset.users + '?q=' + encodeURIComponent(this.search.value));
      if (!response) return;
      const body = await response.json();
      this.current = body.current || '';
      this.label();
      this.status.textContent = '';
      this.lists.replaceChildren(...this.group('Seeded', body.seeded), ...this.group('Other users', body.found));
    }

    group(title, users) {
      const list = node('ul');
      users.forEach((user) => list.append(this.row(user)));
      const empty = users.length === 0 ? [node('p', 'empty', 'None')] : [];
      return [node('h2', '', title), ...empty, list];
    }

    row(user) {
      const button = node('button', 'user');
      button.type = 'button';
      button.dataset.who = user.who;
      button.setAttribute('aria-current', String(user.email === this.current));
      button.append(node('span', 'label', user.label || ''), node('span', 'name', user.name), node('span', 'email', user.email));
      if (user.roles.length > 0) button.append(node('span', 'roles', user.roles.join(', ')));
      button.addEventListener('click', () => this.post(this.dataset.login, new URLSearchParams({ who: user.who })));
      const item = node('li');
      item.append(button);
      return item;
    }

    async ask(path, options) {
      try {
        const response = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token() }, ...options });
        if (response.ok) return response;
        this.status.textContent = this.explain(response.status);
      } catch (error) {
        this.status.textContent = 'The toolbar could not reach the site.';
      }
      return null;
    }

    async post(path, body) {
      const response = await this.ask(path, { method: 'POST', body });
      if (response) location.reload();
    }

    explain(code) {
      if (this.dataset.lock) {
        const preview = {
          403: 'Preview toolbar access was refused.',
          404: 'Preview access has expired or is not active, or that user no longer exists. Open a fresh preview link.',
          419: 'The page is out of date. Reload it and try again.',
          422: 'That is not a user of the toolbar.',
        };
        return preview[code] || 'The toolbar was refused (status ' + code + ').';
      }
      const known = { 403: 'The toolbar answers requests from this machine only.', 404: 'That user does not exist any more.', 419: 'The page is out of date. Reload it and try again.', 422: 'That is not a user of the toolbar.' };
      return known[code] || 'The toolbar was refused (status ' + code + ').';
    }
  }

  customElements.define(TAG, Toolbar);
})();
