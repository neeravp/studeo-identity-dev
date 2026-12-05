(() => {
  const TAG = 'identity-dev-toolbar';
  if (customElements.get(TAG)) return;

  const KEY = 'identity-dev:toolbar:open';
  const COOKIE = 'XSRF-TOKEN';
  const STYLES = `
    :host { all: initial; display: block; position: fixed; right: 12px; bottom: 12px; z-index: 2147483000; font: 13px/1.4 system-ui, sans-serif; color-scheme: dark; }
    .pill, .user, .signout { font: inherit; color: inherit; cursor: pointer; border: 1px solid #556; background: #1b1d24; border-radius: 999px; padding: 5px 12px; }
    .pill { box-shadow: 0 2px 10px #0006; }
    .pill:focus-visible, .user:focus-visible, .signout:focus-visible, .search:focus-visible { outline: 2px solid #8ab4ff; outline-offset: 2px; }
    .panel { margin-bottom: 8px; width: min(360px, calc(100vw - 24px)); max-height: min(70vh, 520px); overflow: auto; padding: 10px; border: 1px solid #556; border-radius: 10px; background: #14161c; color: #eee; box-shadow: 0 6px 24px #0008; }
    .panel[hidden] { display: none; }
    .head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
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
      this.build(this.attachShadow({ mode: 'open' }));
      this.show(readOpen());
    }

    build(root) {
      root.adoptedStyleSheets = [sheet];
      this.panel = node('div', 'panel');
      this.panel.id = 'panel';
      this.who = node('span', 'who');
      this.signout = node('button', 'signout', 'Sign out');
      this.signout.type = 'button';
      this.signout.addEventListener('click', () => this.post(this.dataset.logout));
      const head = node('div', 'head');
      head.append(this.who, this.signout);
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
      this.pill.addEventListener('click', () => this.show(this.panel.hidden, true));
      this.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !this.panel.hidden) this.show(false, true); });
      root.append(this.panel, this.pill);
    }

    show(open, remember) {
      this.panel.hidden = !open;
      this.pill.setAttribute('aria-expanded', String(open));
      this.label();
      if (remember) writeOpen(open);
      if (open) this.load();
    }

    label() {
      this.pill.textContent = 'Dev: ' + (this.current || 'guest');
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
      const known = { 403: 'The toolbar answers requests from this machine only.', 404: 'That user does not exist any more.', 419: 'The page is out of date. Reload it and try again.', 422: 'That is not a user of the toolbar.' };
      return known[code] || 'The toolbar was refused (status ' + code + ').';
    }
  }

  customElements.define(TAG, Toolbar);
})();
