(function(){
  'use strict';

  const BASE = (window.APP_BASE || '');
  const url = (p) => (BASE + (p.startsWith('/') ? p : '/' + p));
  const I18N = window.APP_I18N || {};
  const tr = (key) => I18N[key] || key;

  const $  = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const el = (tag, cls, html) => { const e = document.createElement(tag); if(cls) e.className = cls; if(html!==undefined) e.innerHTML = html; return e; };
  const esc = s => (s===undefined||s===null) ? '' : String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const csrf = () => document.getElementById('csrf')?.dataset.token || '';

  /* ----- Tabs (product edit, export page) ----- */
  document.querySelectorAll('.tabs').forEach(container => {
    container.addEventListener('click', e => {
      const btn = e.target.closest('.tab-btn');
      if (!btn) return;
      const key = btn.dataset.tab;
      container.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('active', b === btn));
      container.querySelectorAll('.tab-panel').forEach(p => p.classList.toggle('active', p.dataset.tab === key));
    });
  });

  /* ----- Copy-to-clipboard (feed links) ----- */
  document.addEventListener('click', e => {
    const b = e.target.closest('.btn-copy');
    if (!b) return;
    const text = b.dataset.copy || '';
    if (!text) return;
    const done = () => {
      const old = b.textContent;
      b.textContent = tr('Copied');
      b.classList.add('btn-primary');
      setTimeout(() => { b.textContent = old; b.classList.remove('btn-primary'); }, 1400);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done).catch(() => fallback());
    } else fallback();
    function fallback(){
      const ta = document.createElement('textarea');
      ta.value = text; ta.style.position='fixed'; ta.style.left='-9999px';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch(e){}
      document.body.removeChild(ta);
    }
  });

  /* ----- confirm dialogs for forms marked data-confirm (all pages) ----- */
  document.addEventListener('submit', e => {
    const f = e.target;
    if (f && f.dataset && f.dataset.confirm && !confirm(f.dataset.confirm)) e.preventDefault();
  });

  /* ----- API export page ----- */
  const aeRoot = document.querySelector('.ae');
  if (aeRoot) initApiExport(aeRoot);

  function initApiExport(root){
    const i18n = document.getElementById('ae-i18n').dataset;
    const esc2 = s => String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');

    /* JSON syntax colouring */
    function highlightJson(text){
      return esc2(text).replace(/("(?:\\u[a-fA-F0-9]{4}|\\[^u]|[^\\"])*")(\s*:)?|\b(true|false)\b|\bnull\b|-?\d+(?:\.\d+)?(?:[eE][+\-]?\d+)?/g, (m, str, colon, bool) => {
        if (str) return colon ? '<span class="j-k">' + str + '</span>' + colon : '<span class="j-s">' + str + '</span>';
        if (bool) return '<span class="j-b">' + m + '</span>';
        if (m === 'null') return '<span class="j-z">null</span>';
        return '<span class="j-n">' + m + '</span>';
      });
    }
    const paint = pre => { if (!pre.dataset.painted) { pre.innerHTML = highlightJson(pre.textContent); pre.dataset.painted = '1'; } };

    /* tabs (remembered in the URL hash) */
    const tabs = $$('.ae-tab'), panes = $$('.ae-pane');
    function openTab(name){
      if (!panes.some(p => p.dataset.aePane === name)) name = 'destinations';
      tabs.forEach(t => t.classList.toggle('on', t.dataset.aeTab === name));
      panes.forEach(p => { p.hidden = p.dataset.aePane !== name; });
      $$('.ae-pane[data-ae-pane="' + name + '"] pre.json').forEach(paint);
      if (location.hash !== '#' + name) history.replaceState(null, '', location.pathname + location.search + '#' + name);
    }
    document.addEventListener('click', e => {
      const t = e.target.closest('[data-ae-tab]');
      if (t) { e.preventDefault(); openTab(t.dataset.aeTab); }
    });
    openTab((location.hash || '').slice(1) || root.dataset.tab || 'destinations');
    window.addEventListener('hashchange', () => openTab((location.hash || '').slice(1)));

    /* example tabs (docs) */
    document.addEventListener('click', e => {
      const b = e.target.closest('[data-ae-sub]');
      if (!b) return;
      const group = b.closest('.card');
      $$('.ae-subtab', group).forEach(x => x.classList.toggle('on', x === b));
      $$('.ae-sub-pane', group).forEach(p => { p.hidden = p.dataset.aeSubpane !== b.dataset.aeSub; });
      $$('.ae-sub-pane:not([hidden]) pre.json', group).forEach(paint);
    });

    /* copy */
    async function copyText(btn, text){
      try { await navigator.clipboard.writeText(text); } catch (e) {
        const ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
      }
      const old = btn.textContent; btn.textContent = i18n.copied; setTimeout(() => { btn.textContent = old; }, 1200);
    }
    document.addEventListener('click', e => {
      const a = e.target.closest('[data-ae-copy]');
      if (a) { copyText(a, a.dataset.aeCopy); return; }
      const b = e.target.closest('[data-ae-copy-pre]');
      if (b) { const pre = b.closest('.ae-code, .ae-detail-grid > div').querySelector('pre'); copyText(b, pre.textContent); }
    });

    /* history rows */
    document.addEventListener('click', e => {
      const row = e.target.closest('[data-ae-toggle]');
      if (!row || e.target.closest('a')) return;
      const d = document.getElementById(row.dataset.aeToggle);
      const open = d.hidden;
      d.hidden = !open; row.classList.toggle('open', open);
      if (open) $$('pre.json', d).forEach(paint);
    });
    $$('#ae-filters select').forEach(s => s.addEventListener('change', () => s.form.submit()));

    /* add / edit form */
    const card = $('#ae-form-card'), form = $('#ae-form');
    $('#ae-secret').dataset.defaultPlaceholder = form.querySelector('[name=secret]').getAttribute('placeholder');
    const setMode = (edit) => {
      $$('.ae-edit-only', form).forEach(x => { x.hidden = !edit; });
      $$('.ae-create-only', form).forEach(x => { x.style.display = edit ? 'none' : ''; });
      $('#ae-form-title').textContent = edit ? i18n.edit : i18n.new;
      $('#ae-submit').textContent = edit ? i18n.save : i18n.saveNew;
    };
    function syncConnectorFields(){
      const type = form.elements.connector_type.value;
      const mapping = form.elements.marketplace;
      if (type !== 'generic' && (!mapping.value || mapping.value === 'generic')) mapping.value = type;
      const mode = form.elements.payload_mode;
      if (mode) { mode.disabled = type !== 'generic'; if (type !== 'generic') mode.value = 'full'; }
      const token = $('#ae-token'), secret = $('#ae-secret');
      token.placeholder = type === 'horoshop' ? 'API login' : (type === 'woocommerce' ? 'Consumer Key' : (type === 'prom' ? 'Prom company API token' : 'Bearer xxxxx'));
      secret.placeholder = type === 'horoshop' ? 'API password' : (type === 'woocommerce' ? 'Consumer Secret' : secret.dataset.defaultPlaceholder);
      secret.closest('label').hidden = type === 'prom';
      const clearSecret = form.querySelector('[name=clear_secret]');
      if (clearSecret) clearSecret.closest('label').hidden = type === 'prom';
      const url = form.elements.url;
      if (type === 'prom') { url.value = 'https://my.prom.ua/api/v1'; url.readOnly = true; secret.value = ''; }
      else { if (url.value === 'https://my.prom.ua/api/v1') url.value = ''; url.readOnly = false; }
    }
    function openForm(dest){
      form.reset();
      form.action = dest ? dest.action : form.dataset.createAction;
      setMode(!!dest);
      const tokenInput = $('#ae-token'), secretInput = $('#ae-secret');
      tokenInput.placeholder = 'Bearer xxxxx'; secretInput.placeholder = form.querySelector('[name=secret]').getAttribute('placeholder');
      if (dest) {
        ['name','url','auth_header','supplier_id','marketplace','connector_type','payload_mode','timeout_sec','delay_ms','max_per_run'].forEach(k => { const el = form.elements[k]; if (el) el.value = dest[k] ?? ''; });
        ['available_only','include_wholesale','send_removed'].forEach(k => { form.elements[k].checked = !!dest[k]; });
        if (dest.has_token) tokenInput.placeholder = i18n.tokenKept;
        if (dest.has_secret) secretInput.placeholder = i18n.tokenKept;
      }
      syncConnectorFields();
      card.hidden = false;
      card.scrollIntoView({ behavior:'smooth', block:'start' });
      setTimeout(() => form.elements.name.focus(), 250);
    }
    const closeForm = () => { card.hidden = true; };
    $('#ae-add').addEventListener('click', () => { openTab('destinations'); openForm(null); });
    document.addEventListener('click', e => {
      if (e.target.closest('[data-ae-open-form]')) openForm(null);
      const ed = e.target.closest('[data-ae-edit]');
      if (ed) {
        const dest = JSON.parse(document.getElementById('dest-' + ed.dataset.aeEdit).dataset.dest);
        ed.closest('details').open = false;
        openForm(dest);
      }
    });
    $('#ae-cancel').addEventListener('click', closeForm);
    $('#ae-form-close').addEventListener('click', closeForm);
    form.elements.connector_type.addEventListener('change', syncConnectorFields);
    $('#ae-gen-secret').addEventListener('click', () => {
      const a = new Uint8Array(24); crypto.getRandomValues(a);
      $('#ae-secret').value = Array.from(a, b => b.toString(16).padStart(2, '0')).join('');
    });
    document.addEventListener('click', e => { if (!e.target.closest('.ae-menu')) $$('.ae-menu[open]').forEach(m => { m.open = false; }); });

    /* request preview window */
    const modal = $('#ae-modal'), pre = $('#ae-modal-pre');
    let current = null, currentKey = 'created';
    function showKey(k){
      currentKey = k;
      $$('#ae-modal-tabs .ae-subtab').forEach(b => b.classList.toggle('on', b.dataset.k === k));
      pre.className = (k === 'curl' ? '' : 'json ') + 'ae-pre ae-modal-pre';
      pre.dataset.painted = '';
      pre.textContent = current ? current[k] : '';
      if (k !== 'curl') paint(pre);
    }
    document.addEventListener('click', async e => {
      const b = e.target.closest('[data-ae-preview]');
      if (!b) return;
      modal.hidden = false; current = null; pre.textContent = ''; $('#ae-modal-loading').hidden = false; $('#ae-modal-sub').textContent = '';
      try {
        current = await fetch(root.dataset.previewBase + '/' + b.dataset.aePreview + '/preview').then(r => r.json());
        $('#ae-modal-sub').textContent = current.sample ? i18n.sample : (i18n.real + ' ' + current.product_name);
      } catch (err) { current = { created:'', updated:'', removed:'', curl:String(err) }; }
      $('#ae-modal-loading').hidden = true; showKey('created');
    });
    $$('#ae-modal-tabs .ae-subtab').forEach(b => b.addEventListener('click', () => showKey(b.dataset.k)));
    $('#ae-modal-close').addEventListener('click', () => { modal.hidden = true; });
    modal.addEventListener('click', e => { if (e.target === modal) modal.hidden = true; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') modal.hidden = true; });
    $('#ae-modal-copy').addEventListener('click', e => copyText(e.currentTarget, current ? current[currentKey] : ''));

    /* while a run is in progress keep the page fresh */
    if (root.dataset.running === '1') setTimeout(() => location.reload(), 4000);
  }

  /* ----- "Remember where I was in the catalog" (all pages) -----
     The catalog keeps its whole state in the URL (category, page, search, sort, filters, view).
     The last catalog URL is stored here so that "Catalog" in the menu and the
     "Back to catalog" links on a product page bring you back to exactly the same place. */
  (function(){
    let last = null;
    try { last = localStorage.getItem('skay_catalog_last'); } catch(e){}
    if (!last) return;
    const supplierOf = (href) => { try { return new URL(href, location.origin).searchParams.get('supplier') || ''; } catch(e){ return ''; } };
    const lastSupplier = supplierOf(last);
    const catalogPath = (BASE + '/catalog').replace(/\/+$/, '');
    document.querySelectorAll('.side-nav-link').forEach(a => {
      try {
        const u = new URL(a.href, location.origin);
        if (u.pathname.replace(/\/+$/, '') === catalogPath && !u.search) a.setAttribute('href', last);
      } catch(e){}
    });
    document.querySelectorAll('.js-back-catalog').forEach(a => {
      const sup = supplierOf(a.getAttribute('href') || '');
      if (!sup || sup === lastSupplier) a.setAttribute('href', last);
    });
  })();

  const app = $('.catalog-app');
  if (app) initCatalog();

  function initCatalog(){
    const FILTER_KEYS = ['only_in_stock','only_no_image','only_no_descr','only_edited','only_exported','only_not_exported'];
    const FILTER_LABELS = {
      only_in_stock:'Only in stock', only_no_image:'Only without image', only_no_descr:'Only without description',
      only_edited:'Only edited', only_exported:'Only exported', only_not_exported:'Not exported'
    };
    const PER_OPTIONS = [30, 60, 120, 240];
    const LS_LAST = 'skay_catalog_last', LS_VIEW = 'skay_catalog_view', LS_PER = 'skay_catalog_per';
    const store = {
      get(k){ try { return localStorage.getItem(k); } catch(e){ return null; } },
      set(k,v){ try { localStorage.setItem(k, v); } catch(e){} },
      sget(k){ try { return sessionStorage.getItem(k); } catch(e){ return null; } },
      sset(k,v){ try { sessionStorage.setItem(k, v); } catch(e){} },
      sdel(k){ try { sessionStorage.removeItem(k); } catch(e){} }
    };

    const state = {
      supplier: parseInt(app.dataset.activeSupplier||'0'),
      tree: null, byId: {}, total: 0,
      activeCat: '', q: '', brand: '', sort: 'name', page: 1, per: 60, view: 'grid', filters: {},
      selection: new Set(), lastList: [], anchor: -1,
      open: new Set(), reqId: 0, itemsTotal: 0
    };

    const scroller = $('#product-scroll');
    const searchInput = $('#prod-search');

    /* ===================== URL <-> state ===================== */
    function readUrl(){
      const sp = new URLSearchParams(location.search);
      state.activeCat = sp.get('cat') || '';
      state.q = sp.get('q') || '';
      state.brand = sp.get('brand') || '';
      state.sort = sp.get('sort') || 'name';
      state.page = Math.max(1, parseInt(sp.get('page') || '1', 10) || 1);
      const per = parseInt(sp.get('per') || store.get(LS_PER) || '60', 10);
      state.per = PER_OPTIONS.includes(per) ? per : 60;
      const view = sp.get('view') || store.get(LS_VIEW) || 'grid';
      state.view = view === 'list' ? 'list' : 'grid';
      state.filters = {};
      (sp.get('f') || '').split(',').forEach(k => { if (FILTER_KEYS.includes(k)) state.filters[k] = 1; });
    }
    function buildQuery(){
      const sp = new URLSearchParams();
      sp.set('supplier', state.supplier);
      if (state.activeCat) sp.set('cat', state.activeCat);
      if (state.q) sp.set('q', state.q);
      if (state.brand) sp.set('brand', state.brand);
      if (state.sort !== 'name') sp.set('sort', state.sort);
      if (state.page > 1) sp.set('page', String(state.page));
      if (state.per !== 60) sp.set('per', String(state.per));
      if (state.view !== 'grid') sp.set('view', state.view);
      const f = FILTER_KEYS.filter(k => state.filters[k]);
      if (f.length) sp.set('f', f.join(','));
      return sp.toString();
    }
    function remember(){ store.set(LS_LAST, location.pathname + location.search); }
    /* push = new history entry (category / page change, so Back steps through them);
       replace = same entry (typing in search, sort, filters) */
    function syncUrl(push){
      const target = location.pathname + '?' + buildQuery();
      if (target !== location.pathname + location.search) {
        history[push ? 'pushState' : 'replaceState'](null, '', target);
      }
      remember();
    }
    const scrollKey = () => 'skay_scroll:' + location.pathname + location.search;

    /* ===================== controls <-> state ===================== */
    function applyStateToControls(){
      searchInput.value = state.q;
      $('#sort-select').value = state.sort === 'price_asc' || state.sort === 'price_desc' || ['name','vendor','avail'].includes(state.sort) ? state.sort : 'name';
      $('#per-select').value = String(state.per);
      $$('.seg-btn').forEach(b => b.classList.toggle('on', b.dataset.view === state.view));
      $$('.filter-toggle').forEach(cb => { cb.checked = !!state.filters[cb.dataset.key]; });
      updateFiltersBadge();
      updateSearchUi();
      renderChips();
      updateSortHeaders();
      $('#product-grid').style.display = state.view === 'grid' ? '' : 'none';
      $('#product-list').style.display = state.view === 'list' ? '' : 'none';
    }
    function updateFiltersBadge(){
      const n = FILTER_KEYS.filter(k => state.filters[k]).length;
      const badge = $('#filters-badge');
      badge.textContent = String(n);
      badge.style.display = n ? '' : 'none';
      $('#filters-trigger').classList.toggle('active', n > 0);
    }
    function updateSearchUi(){
      const has = searchInput.value.length > 0;
      $('#prod-search-clear').style.display = has ? '' : 'none';
      $('#prod-search-kbd').style.display = has ? 'none' : '';
    }
    function updateSortHeaders(){
      $$('.plist-table th.sortable').forEach(th => {
        const k = th.dataset.sort;
        const active = (k === 'price') ? (state.sort === 'price_asc' || state.sort === 'price_desc') : state.sort === k;
        th.classList.toggle('active', active);
        th.dataset.dir = (k === 'price' && active) ? (state.sort === 'price_desc' ? 'desc' : 'asc') : (active ? 'asc' : '');
      });
    }
    const anyRefinement = () => !!(state.q || state.brand || FILTER_KEYS.some(k => state.filters[k]));

    function renderChips(){
      const box = $('#active-chips');
      const chips = [];
      if (state.q) chips.push({ label: tr('Search label') + ': ' + state.q, clear(){ state.q = ''; searchInput.value = ''; updateSearchUi(); } });
      if (state.brand) chips.push({ label: tr('Brand label') + ': ' + state.brand, clear(){ state.brand = ''; } });
      FILTER_KEYS.filter(k => state.filters[k]).forEach(k => chips.push({ label: tr(FILTER_LABELS[k]), clear(){ delete state.filters[k]; $$('.filter-toggle').forEach(cb => { if (cb.dataset.key === k) cb.checked = false; }); updateFiltersBadge(); } }));
      box.innerHTML = '';
      if (!chips.length) { box.style.display = 'none'; return; }
      chips.forEach(c => {
        const chip = el('span', 'chip', '<span>' + esc(c.label) + '</span>');
        const x = el('button', 'chip-x', '×'); x.type = 'button'; x.setAttribute('aria-label', 'remove');
        x.addEventListener('click', () => { c.clear(); state.page = 1; renderChips(); syncUrl(false); loadProducts({ top:true }); });
        chip.appendChild(x); box.appendChild(chip);
      });
      const reset = el('button', 'chip-reset', esc(tr('Reset all'))); reset.type = 'button';
      reset.addEventListener('click', resetRefinements);
      box.appendChild(reset);
      box.style.display = 'flex';
    }
    function resetRefinements(){
      state.q = ''; state.brand = ''; state.filters = {}; state.page = 1;
      searchInput.value = ''; $$('.filter-toggle').forEach(cb => cb.checked = false);
      updateFiltersBadge(); updateSearchUi(); renderChips(); syncUrl(false); loadProducts({ top:true });
    }

    /* ===================== wiring ===================== */
    const supSel = $('#supplier-select');
    supSel && supSel.addEventListener('change', () => {
      // switching supplier = a clean start for that supplier
      window.location = url('/catalog?supplier=' + encodeURIComponent(supSel.value));
    });

    $('#cat-search').addEventListener('input', e => renderTree(e.target.value));
    searchInput.addEventListener('input', debounce(() => {
      state.q = searchInput.value.trim(); state.page = 1;
      updateSearchUi(); renderChips(); syncUrl(false); loadProducts({ top:true });
    }, 250));
    searchInput.addEventListener('input', updateSearchUi);
    searchInput.addEventListener('keydown', e => { if (e.key === 'Escape' && searchInput.value) { searchInput.value = ''; searchInput.dispatchEvent(new Event('input')); } });
    $('#prod-search-clear').addEventListener('click', () => { searchInput.value = ''; searchInput.dispatchEvent(new Event('input')); searchInput.focus(); });
    document.addEventListener('keydown', e => {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
      const t = e.target; if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
      e.preventDefault(); searchInput.focus(); searchInput.select();
    });

    $('#sort-select').addEventListener('change', e => { state.sort = e.target.value; state.page = 1; updateSortHeaders(); syncUrl(false); loadProducts({ top:true }); });
    $('#per-select').addEventListener('change', e => { state.per = parseInt(e.target.value, 10) || 60; store.set(LS_PER, String(state.per)); state.page = 1; syncUrl(false); loadProducts({ top:true }); });
    $$('.seg-btn').forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));
    $$('.plist-table th.sortable').forEach(th => th.addEventListener('click', () => {
      const k = th.dataset.sort;
      if (k === 'price') state.sort = state.sort === 'price_asc' ? 'price_desc' : 'price_asc';
      else state.sort = k;
      $('#sort-select').value = state.sort; state.page = 1; updateSortHeaders(); syncUrl(false); loadProducts({ top:true });
    }));
    function setView(v){
      if (state.view === v) return;
      state.view = v; store.set(LS_VIEW, v);
      $$('.seg-btn').forEach(b => b.classList.toggle('on', b.dataset.view === v));
      $('#product-grid').style.display = v === 'grid' ? '' : 'none';
      $('#product-list').style.display = v === 'list' ? '' : 'none';
      syncUrl(false); renderItems(state.lastList);
    }

    $('#select-all').addEventListener('change', e => {
      state.lastList.forEach(p => { if (e.target.checked) state.selection.add(p.id); else state.selection.delete(p.id); });
      refreshSelectionDom(); syncSelection();
    });
    $('#btn-clear-selection').addEventListener('click', () => { state.selection.clear(); refreshSelectionDom(); syncSelection(); });

    // Quick filters popover
    $$('.filter-toggle').forEach(cb => cb.addEventListener('change', () => {
      if (cb.checked) state.filters[cb.dataset.key] = 1; else delete state.filters[cb.dataset.key];
      state.page = 1; updateFiltersBadge(); renderChips(); syncUrl(false); loadProducts({ top:true });
    }));
    $('#btn-reset-filters').addEventListener('click', () => {
      state.filters = {}; $$('.filter-toggle').forEach(cb => cb.checked = false);
      state.page = 1; updateFiltersBadge(); renderChips(); syncUrl(false); loadProducts({ top:true });
    });
    $('#filters-trigger').addEventListener('click', e => { e.stopPropagation(); $('#filters-popover').classList.toggle('open'); });
    document.addEventListener('click', e => { if (!e.target.closest('#filters-popover')) $('#filters-popover').classList.remove('open'); });

    // Bulk panel
    $('#btn-bulk').addEventListener('click', () => {
      const bar = $('#bulk-bar'); bar.style.display = bar.style.display === 'none' ? 'flex' : 'none';
    });
    $('#bulk-bar').addEventListener('click', async e => {
      const btn = e.target.closest('[data-bulk]');
      if (!btn) return;
      const action = btn.dataset.bulk;
      if (!state.selection.size) { alert('Selection is empty'); return; }
      const fd = new FormData();
      fd.append('_csrf', csrf());
      fd.append('action', action);
      state.selection.forEach(id => fd.append('ids[]', id));
      if (action === 'markup') fd.append('value', $('#bulk-markup').value.trim());
      if (action === 'available') fd.append('value', btn.dataset.value);
      if (action === 'delete' && !confirm('Delete ' + state.selection.size + ' products?')) return;
      btn.disabled = true;
      const res = await fetch(url('/api/bulk'), { method:'POST', body:fd }).then(r=>r.json()).catch(()=>({ok:false}));
      btn.disabled = false;
      if (!res.ok) { alert(res.error || 'bulk error'); return; }
      loadProducts({ keepScroll:true });
    });

    // Tree toolbar
    $('#tree-expand').addEventListener('click', () => {
      Object.values(state.byId).forEach(c => { if (c.children.length) state.open.add(c.id); });
      saveOpen(); renderTree($('#cat-search').value);
    });
    $('#tree-collapse').addEventListener('click', () => {
      state.open.clear(); openAncestors(state.activeCat); saveOpen(); renderTree($('#cat-search').value);
    });

    // Back / forward inside the catalog
    window.addEventListener('popstate', () => {
      readUrl(); applyStateToControls(); openAncestors(state.activeCat);
      renderTree($('#cat-search').value); updateHeader(); scrollTreeToActive();
      loadProducts({ restoreScroll:true });
    });

    // remember scroll position per URL (for "Back" from a product page)
    let scrollTimer = null;
    scroller.addEventListener('scroll', () => {
      clearTimeout(scrollTimer);
      scrollTimer = setTimeout(() => store.sset(scrollKey(), String(scroller.scrollTop)), 120);
    }, { passive:true });
    window.addEventListener('pagehide', () => store.sset(scrollKey(), String(scroller.scrollTop)));

    /* ===================== init ===================== */
    readUrl();
    try { (JSON.parse(store.sget('skay_open_' + state.supplier) || '[]')).forEach(id => state.open.add(id)); } catch(e){}
    applyStateToControls();
    syncUrl(false);            // normalise URL (adds supplier, defaults) without a new history entry
    if (state.supplier) { loadStats(); loadTree(); loadProducts({ restoreScroll:true }); }
    fetchSelection();

    /* ===================== data ===================== */
    function fetchSelection(){
      const fd = new FormData();
      fd.append('_csrf', csrf());
      fd.append('mode', 'add');
      fetch(url('/api/selection'), { method:'POST', body:fd })
        .then(r => r.json())
        .then(r => { (r.ids||[]).forEach(id => state.selection.add(id)); renderSelCount(); refreshSelectionDom(); })
        .catch(()=>{});
    }

    function loadStats(){
      fetch(url('/api/stats?supplier=' + state.supplier))
        .then(r => r.json())
        .then(s => {
          $('#header-stats').innerHTML = `
            <div class="stat"><small>${tr('categories stat')}</small><b>${s.categories}</b></div>
            <div class="stat"><small>${tr('products stat')}</small><b>${s.products}</b></div>
            <div class="stat"><small>${tr('in stock stat')}</small><b>${s.inStock}</b></div>
            <div class="stat"><small>${tr('brands stat')}</small><b>${s.vendors}</b></div>`;
        }).catch(()=>{});
    }

    function loadTree(){
      fetch(url('/api/tree?supplier=' + state.supplier))
        .then(r => r.json())
        .then(d => {
          state.tree = d.roots; indexTree(d.roots);
          if (state.activeCat && !state.byId[state.activeCat]) state.activeCat = '';   // category no longer exists
          openAncestors(state.activeCat);
          renderTree($('#cat-search').value);
          updateHeader(); scrollTreeToActive(true);
        }).catch(()=>{});
    }

    function indexTree(list){
      state.byId = {}; state.total = 0;
      const walk = (arr) => arr.forEach(c => { state.byId[c.id] = c; walk(c.children); });
      walk(list);
      state.total = list.reduce((n, c) => n + (c.totalCount || 0), 0);
    }
    function catPath(id){
      const chain = []; let cur = state.byId[id];
      while (cur){ chain.unshift(cur); cur = (cur.parentID && cur.parentID !== '0') ? state.byId[cur.parentID] : null; }
      return chain;
    }
    function openAncestors(id){
      catPath(id).slice(0, -1).forEach(c => state.open.add(c.id));
      saveOpen();
    }
    function saveOpen(){ store.sset('skay_open_' + state.supplier, JSON.stringify(Array.from(state.open))); }

    function renderTree(filter){
      const wrap = $('#tree-wrap'); wrap.innerHTML = '';
      const f = (filter||'').trim().toLowerCase();
      const matches = c => !f || c.name.toLowerCase().includes(f) || c.children.some(matches);

      // "All products" root
      const all = el('div', 'cat-node');
      const allRow = el('div', 'cat-row all' + (state.activeCat ? '' : ' active'));
      allRow.dataset.id = '';
      allRow.append(el('span', 'chev leaf', '▸'), el('span', 'name', esc(tr('All products'))), el('span', 'cnt', String(state.total || '')));
      allRow.addEventListener('click', () => setCategory(''));
      all.appendChild(allRow); wrap.appendChild(all);

      function build(c){
        if (!matches(c)) return null;
        const wr = el('div','cat-node');
        const row = el('div','cat-row' + (state.activeCat === c.id ? ' active' : ''));
        row.dataset.id = c.id;
        const has = c.children.length > 0;
        const isOpen = has && (f ? true : state.open.has(c.id));
        if (isOpen) row.classList.add('open');
        const chev = el('span','chev'+(has?'':' leaf'),'▸');
        const name = el('span','name', esc(c.name));
        name.title = c.name;
        const cnt = el('span','cnt', String(c.totalCount));
        row.append(chev, name, cnt); wr.appendChild(row);
        let box = null;
        if (has) {
          box = el('div','children' + (isOpen ? ' open' : ''));
          c.children.forEach(ch => { const n = build(ch); if(n) box.appendChild(n); });
          wr.appendChild(box);
        }
        row.addEventListener('click', e => {
          if (has && e.target === chev) {
            const open = row.classList.toggle('open'); box.classList.toggle('open', open);
            if (open) state.open.add(c.id); else state.open.delete(c.id);
            saveOpen(); return;
          }
          if (has) { state.open.add(c.id); row.classList.add('open'); box.classList.add('open'); saveOpen(); }
          setCategory(c.id);
        });
        return wr;
      }
      (state.tree||[]).forEach(c => { const n = build(c); if(n) wrap.appendChild(n); });
      if (!state.tree || !state.tree.length) wrap.appendChild(el('div','no-results',tr('No categories')));
    }
    function markActive(){
      $$('.cat-row').forEach(r => r.classList.toggle('active', r.dataset.id === (state.activeCat || '')));
    }
    function scrollTreeToActive(instant){
      const row = document.querySelector('.cat-row.active');
      if (row && state.activeCat) row.scrollIntoView({ block:'nearest', behavior: instant ? 'auto' : 'smooth' });
    }

    function setCategory(id){
      if (id === state.activeCat && state.page === 1) return;
      state.activeCat = id; state.page = 1;
      markActive(); updateHeader();
      syncUrl(true); store.sdel(scrollKey());
      loadProducts({ top:true });
    }

    function updateHeader(){
      const title = $('#cat-title'), crumbs = $('#cat-crumbs');
      const cat = state.activeCat ? state.byId[state.activeCat] : null;
      if (!cat) { title.textContent = tr('All products'); crumbs.innerHTML = ''; return; }
      const chain = catPath(state.activeCat);
      title.textContent = cat.name;
      crumbs.innerHTML = '';
      const addCrumb = (label, id) => {
        const a = el('a', 'crumb', esc(label)); a.href = url('/catalog?' + (function(){ const sp = new URLSearchParams({ supplier: state.supplier }); if (id) sp.set('cat', id); return sp.toString(); })());
        a.addEventListener('click', ev => { if (ev.metaKey || ev.ctrlKey || ev.shiftKey) return; ev.preventDefault(); setCategory(id); });
        crumbs.appendChild(a); crumbs.appendChild(el('span', 'crumb-sep', '/'));
      };
      addCrumb(tr('All products'), '');
      chain.slice(0, -1).forEach(c => addCrumb(c.name, c.id));
      if (crumbs.lastElementChild && crumbs.lastElementChild.classList.contains('crumb-sep')) crumbs.lastElementChild.remove();
    }

    function setBrand(b){
      state.brand = state.brand === b ? '' : b; state.page = 1;
      renderChips(); syncUrl(true); loadProducts({ top:true });
    }

    function loadProducts(opts){
      opts = opts || {};
      const my = ++state.reqId;
      const params = new URLSearchParams({ supplier: state.supplier, q: state.q, sort: state.sort, page: state.page, per_page: state.per });
      if (state.activeCat) params.append('category', state.activeCat);
      if (state.brand) params.append('brand', state.brand);
      FILTER_KEYS.forEach(k => { if (state.filters[k]) params.append(k, '1'); });

      scroller.classList.add('is-loading');
      if (!state.lastList.length && !$('#product-grid').children.length && !$('#product-rows').children.length) renderSkeleton();

      fetch(url('/api/products?' + params.toString()))
        .then(r => { if (!r.ok) throw new Error('http ' + r.status); return r.json(); })
        .then(d => {
          if (my !== state.reqId) return;                 // a newer request is already in flight
          const pages = Math.max(1, Math.ceil(d.total / state.per));
          if (state.page > pages && d.total > 0) { state.page = pages; syncUrl(false); return loadProducts(opts); }
          scroller.classList.remove('is-loading');
          state.lastList = d.items; state.itemsTotal = d.total; state.anchor = -1;
          $('#cat-count').textContent = d.total + ' ' + tr('products count');
          const from = d.total ? (state.page - 1) * state.per + 1 : 0, to = (state.page - 1) * state.per + d.items.length;
          $('#toolbar-count').textContent = d.items.length + ' / ' + d.total;
          $('#pager-info').textContent = d.total ? (from + '–' + to + ' ' + tr('Of') + ' ' + d.total) : '';
          renderItems(d.items);
          renderPager(d.total);
          if (opts.restoreScroll) {
            const saved = parseInt(store.sget(scrollKey()) || '0', 10) || 0;
            scroller.scrollTop = saved;
          } else if (opts.top) {
            scroller.scrollTop = 0;
          }
        })
        .catch(() => {
          if (my !== state.reqId) return;
          scroller.classList.remove('is-loading');
          showMessage(tr('Load error'), true);
        });
    }

    /* ===================== rendering ===================== */
    function renderSkeleton(){
      if (state.view !== 'grid') return;
      const g = $('#product-grid'); g.innerHTML = '';
      for (let i = 0; i < 12; i++) g.appendChild(el('div', 'pcard skeleton', '<div class="thumb"></div><div class="info"><i></i><i></i><i class="s"></i></div>'));
    }
    function showMessage(text, withRetry){
      const box = $('#no-results');
      box.style.display = 'block';
      box.innerHTML = '<div class="nr-title">' + esc(text) + '</div>';
      if (withRetry) {
        const b = el('button', 'btn btn-sm', esc(tr('Retry'))); b.type = 'button'; b.addEventListener('click', () => loadProducts({ keepScroll:true }));
        box.appendChild(b);
      } else if (anyRefinement()) {
        const b = el('button', 'btn btn-sm', esc(tr('Reset all'))); b.type = 'button'; b.addEventListener('click', resetRefinements);
        box.appendChild(b);
      }
      if (withRetry) { $('#product-grid').innerHTML = ''; $('#product-rows').innerHTML = ''; }
    }

    function renderItems(list){
      const box = $('#no-results');
      if (!list.length) {
        $('#product-grid').innerHTML = ''; $('#product-rows').innerHTML = '';
        showMessage(anyRefinement() ? tr('Filtered empty') : (box.dataset.default || tr('Nothing found')), false);
        refreshSelectAllState(); return;
      }
      box.style.display = 'none';
      if (state.view === 'list') { $('#product-grid').innerHTML = ''; renderList(list); }
      else { $('#product-rows').innerHTML = ''; renderGrid(list); }
      refreshSelectAllState();
    }

    function priceBlock(p){
      const priceStack = el('div', 'price-stack');
      const priceInput = document.createElement('input');
      priceInput.className = 'inline-price';
      priceInput.type = 'text';
      priceInput.value = p.price ?? '';
      priceInput.placeholder = '—';
      priceInput.title = 'Inline edit';
      priceInput.addEventListener('click', e => e.stopPropagation());
      priceInput.addEventListener('keydown', e => { if (e.key === 'Enter') priceInput.blur(); });
      priceInput.addEventListener('change', () => inlineSave(p.id, 'price', priceInput.value));
      priceStack.appendChild(priceInput);
      if (p.currency) { const cur = document.createElement('span'); cur.className = 'cur'; cur.textContent = ' ' + p.currency; priceStack.appendChild(cur); }
      if (p.old_price) priceStack.appendChild(el('span', 'old-price', esc(p.old_price) + ' ' + esc(p.currency || '')));
      if (p.discount_percent) priceStack.appendChild(el('span', 'discount-badge', '-' + esc(p.discount_percent) + '%'));
      return priceStack;
    }
    function selectBox(p, idx){
      const wrap = el('label', 'pcard-select');
      const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = state.selection.has(p.id);
      cb.addEventListener('click', e => { e.stopPropagation(); onSelect(p, idx, cb.checked, e.shiftKey); });
      wrap.addEventListener('click', e => e.stopPropagation());
      wrap.appendChild(cb);
      return wrap;
    }
    function vendorEl(p){
      const v = el('button', 'vendor vendor-link', esc(p.vendor || '—')); v.type = 'button';
      if (p.vendor) { v.title = tr('Filter by brand'); v.addEventListener('click', e => { e.stopPropagation(); setBrand(p.vendor); }); }
      else v.disabled = true;
      return v;
    }
    const productUrl = (p) => url('/product/' + p.id);

    function workflowMeta(p){
      const status = ['draft','ready','published'].includes(p.workflow_status) ? p.workflow_status : 'draft';
      const row = el('div','workflow-meta');
      row.appendChild(el('span','workflow-state workflow-' + status, tr('Workflow ' + status)));
      if (p.last_editor) row.appendChild(el('span','workflow-editor', esc(tr('Edited by')) + ' ' + esc(p.last_editor)));
      return row;
    }

    function renderGrid(list){
      const grid = $('#product-grid'); grid.innerHTML = '';
      const frag = document.createDocumentFragment();
      list.forEach((p, idx) => {
        const card = el('div','pcard' + (state.selection.has(p.id) ? ' selected' : ''));
        card.dataset.pid = p.id;

        const thumb = el('a','thumb'); thumb.href = productUrl(p);
        if (p.image) {
          const img = document.createElement('img'); img.loading='lazy'; img.src = p.image; img.alt = p.name || '';
          img.onerror = function(){ this.remove(); thumb.appendChild(el('div','noimg-label',tr('No image'))); };
          thumb.appendChild(img);
        } else thumb.appendChild(el('div','noimg-label',tr('No image')));
        thumb.appendChild(selectBox(p, idx));
        const badges = el('div','badge-stack');
        badges.appendChild(el('span','avail ' + (p.available ? 'yes' : 'no'), p.available ? tr('In stock') : tr('Out of stock')));
        if (p.is_edited == 1 || p.is_edited === true) badges.appendChild(el('span','edit-badge',tr('Edited short')));
        thumb.appendChild(badges);
        card.appendChild(thumb);

        const info = el('div','info');
        const vendorRow = el('div','vendor-row');
        vendorRow.appendChild(vendorEl(p));
        if (p.has_descr == 0 || p.has_descr === false) vendorRow.appendChild(el('span','descr-flag', tr('No description short')));
        info.appendChild(vendorRow);
        const nameEl = el('a','pname', esc(p.name)); nameEl.href = productUrl(p); nameEl.title = p.name || '';
        info.appendChild(nameEl);
        info.appendChild(workflowMeta(p));
        const meta = el('div','meta');
        meta.innerHTML = `<span class="mono muted">${esc(p.article||'—')}</span>`;
        meta.appendChild(priceBlock(p));
        info.appendChild(meta);
        card.appendChild(info);

        const actions = el('a','edit-btn', tr('Edit arrow')); actions.href = productUrl(p);
        card.appendChild(actions);
        frag.appendChild(card);
      });
      grid.appendChild(frag);
    }

    function renderList(list){
      const body = $('#product-rows'); body.innerHTML = '';
      const frag = document.createDocumentFragment();
      list.forEach((p, idx) => {
        const tr_ = document.createElement('tr');
        tr_.className = 'prow' + (state.selection.has(p.id) ? ' selected' : '');
        tr_.dataset.pid = p.id;

        const tdSel = el('td', 'c-sel'); tdSel.appendChild(selectBox(p, idx));
        const tdThumb = el('td', 'c-thumb');
        const th = el('a', 'mini-thumb'); th.href = productUrl(p); th.tabIndex = -1;
        if (p.image) {
          const img = document.createElement('img'); img.loading = 'lazy'; img.src = p.image; img.alt = '';
          img.onerror = function(){ this.remove(); };
          th.appendChild(img);
        }
        tdThumb.appendChild(th);

        const tdName = el('td', 'c-name');
        const a = el('a', 'pl-name', esc(p.name)); a.href = productUrl(p); a.title = p.name || '';
        tdName.appendChild(a);
        tdName.appendChild(el('div', 'pl-sub mono', esc(p.article || '—')));
        tdName.appendChild(workflowMeta(p));

        const tdBrand = el('td', 'c-brand'); tdBrand.appendChild(vendorEl(p));

        const tdStatus = el('td', 'c-status');
        tdStatus.appendChild(el('span', 'avail ' + (p.available ? 'yes' : 'no'), p.available ? tr('In stock') : tr('Out of stock')));
        if (p.is_edited == 1 || p.is_edited === true) tdStatus.appendChild(el('span', 'edit-badge', tr('Edited short')));
        if (p.has_descr == 0 || p.has_descr === false) tdStatus.appendChild(el('span', 'descr-flag', tr('No description short')));

        const tdPrice = el('td', 'c-price'); tdPrice.appendChild(priceBlock(p));

        const tdAct = el('td', 'c-act');
        const edit = el('a', 'btn btn-sm', esc(tr('Edit short'))); edit.href = productUrl(p);
        tdAct.appendChild(edit);

        tr_.append(tdSel, tdThumb, tdName, tdBrand, tdStatus, tdPrice, tdAct);
        frag.appendChild(tr_);
      });
      body.appendChild(frag);
    }

    /* ----- selection ----- */
    function onSelect(p, idx, checked, shift){
      if (shift && state.anchor >= 0 && state.anchor < state.lastList.length) {
        const [a, b] = [Math.min(state.anchor, idx), Math.max(state.anchor, idx)];
        for (let i = a; i <= b; i++) { const id = state.lastList[i].id; if (checked) state.selection.add(id); else state.selection.delete(id); }
      } else {
        if (checked) state.selection.add(p.id); else state.selection.delete(p.id);
      }
      state.anchor = idx;
      refreshSelectionDom(); syncSelection();
    }
    function refreshSelectionDom(){
      $$('#product-grid .pcard, #product-rows .prow').forEach(node => {
        const id = node.dataset.pid; if (id === undefined) return;
        const item = state.lastList.find(p => String(p.id) === id); if (!item) return;
        const on = state.selection.has(item.id);
        node.classList.toggle('selected', on);
        const cb = node.querySelector('.pcard-select input'); if (cb) cb.checked = on;
      });
      refreshSelectAllState(); renderSelCount();
    }
    function refreshSelectAllState(){
      const cb = $('#select-all');
      const n = state.lastList.filter(p => state.selection.has(p.id)).length;
      cb.checked = state.lastList.length > 0 && n === state.lastList.length;
      cb.indeterminate = n > 0 && n < state.lastList.length;
    }
    function renderSelCount(){
      const n = state.selection.size;
      const pill = $('#selection-count');
      pill.textContent = tr('Selected') + ': ' + n;
      pill.classList.toggle('on', n > 0);
    }
    function syncSelection(){
      renderSelCount();
      const fd = new FormData();
      fd.append('_csrf', csrf());
      fd.append('mode', 'set');
      state.selection.forEach(id => fd.append('ids[]', id));
      fetch(url('/api/selection'), { method:'POST', body:fd }).catch(()=>{});
    }

    async function inlineSave(id, field, value) {
      const fd = new FormData();
      fd.append('_csrf', csrf());
      fd.append('id', id);
      fd.append('field', field);
      fd.append('value', value);
      const res = await fetch(url('/api/inline'), { method:'POST', body:fd }).then(r=>r.json()).catch(()=>({ok:false}));
      const node = document.querySelector('[data-pid="'+id+'"]');
      if (node) {
        node.classList.remove('flash-ok','flash-err');
        void node.offsetWidth;
        node.classList.add(res.ok ? 'flash-ok' : 'flash-err');
        setTimeout(() => node.classList.remove('flash-ok','flash-err'), 900);
      }
    }

    function renderPager(total){
      const pages = Math.max(1, Math.ceil(total / state.per));
      const p = $('#pager'); p.innerHTML = '';
      if (pages < 2) return;
      const go = n => { if (n === state.page || n < 1 || n > pages) return; state.page = n; syncUrl(true); store.sdel(scrollKey()); loadProducts({ top:true }); };
      const btn = (n, txt, dis, cls) => {
        const b = document.createElement('button'); b.type = 'button'; b.textContent = txt || n;
        if (n === state.page && !txt) b.classList.add('on');
        if (cls) b.classList.add(cls);
        if (dis) b.disabled = true;
        b.addEventListener('click', () => go(n)); p.appendChild(b);
      };
      btn(state.page - 1, '‹', state.page === 1);
      const set = [];
      const add = n => { if (n >= 1 && n <= pages && !set.includes(n)) set.push(n); };
      [1, 2].forEach(add); for (let i = state.page - 2; i <= state.page + 2; i++) add(i); [pages - 1, pages].forEach(add);
      set.sort((a, b) => a - b);
      let prev = 0;
      set.forEach(n => { if (n - prev > 1) p.appendChild(el('span', 'pager-gap', '…')); btn(n); prev = n; });
      btn(state.page + 1, '›', state.page === pages);
    }
  }

  /* ----- product form: unsaved-changes indicator + Ctrl/Cmd+S ----- */
  const prodForm = document.getElementById('prod-form');
  if (prodForm) {
    let dirty = false;
    const bar = document.querySelector('.form-actions');
    const mark = () => { if (!dirty) { dirty = true; bar && bar.classList.add('is-dirty'); } };
    prodForm.addEventListener('input', mark);
    prodForm.addEventListener('change', mark);
    prodForm.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    document.addEventListener('keydown', e => {
      if ((e.metaKey || e.ctrlKey) && !e.altKey && e.key.toLowerCase() === 's') {
        e.preventDefault();
        if (prodForm.reportValidity()) prodForm.requestSubmit();
      }
    });
  }

  const paramsForm = document.getElementById('params-form');
  if (paramsForm) {
    document.getElementById('add-param').addEventListener('click', () => {
      const box = document.getElementById('params-list');
      const row = document.createElement('div'); row.className = 'param-row';
      row.innerHTML = `<input type="text" name="pname[]" placeholder="${esc(tr('Parameter name'))}"><input type="text" name="pvalue[]" placeholder="${esc(tr('Value'))}"><button type="button" class="btn btn-sm btn-danger btn-remove-param">×</button>`;
      box.appendChild(row);
    });
    paramsForm.addEventListener('click', e => {
      if (e.target.classList.contains('btn-remove-param')) e.target.closest('.param-row').remove();
    });
  }
  const imagesForm = document.getElementById('images-form');
  if (imagesForm) {
    const GRIP = '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="8" cy="5" r="1.6"/><circle cx="8" cy="12" r="1.6"/><circle cx="8" cy="19" r="1.6"/><circle cx="15" cy="5" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="15" cy="19" r="1.6"/></svg>';
    const box = document.getElementById('images-list');

    function refreshCoverBadge(){
      box.querySelectorAll('.img-cover-badge').forEach(b => b.remove());
      const first = box.querySelector('.img-row');
      if (!first) return;
      const wrap = first.querySelector('.img-thumb-wrap');
      if (wrap) wrap.appendChild(el('span', 'img-cover-badge', esc(tr('Cover photo'))));
    }

    document.getElementById('add-image').addEventListener('click', () => {
      const row = document.createElement('div'); row.className = 'img-row';
      row.innerHTML = `<span class="img-drag" draggable="true" title="${esc(tr('Drag to reorder'))}">${GRIP}</span>` +
        `<div class="img-thumb-wrap"><img src="" style="display:none"></div>` +
        `<input type="url" name="image_url[]" placeholder="https://..."><button type="button" class="btn btn-sm btn-danger btn-remove-img">×</button>`;
      box.appendChild(row);
      refreshCoverBadge();
      const input = row.querySelector('input');
      input.focus();
      input.addEventListener('change', () => {
        const img = row.querySelector('img');
        if (input.value) { img.src = input.value; img.style.display = ''; img.onerror = () => { img.style.display = 'none'; }; }
      });
    });
    imagesForm.addEventListener('click', e => {
      if (e.target.closest('.btn-remove-img')) { e.target.closest('.img-row').remove(); refreshCoverBadge(); }
    });

    // Drag & drop reordering (grabbed by the handle, whole row follows)
    let dragRow = null;
    box.addEventListener('dragstart', e => {
      const handle = e.target.closest('.img-drag');
      if (!handle) { e.preventDefault(); return; }
      dragRow = handle.closest('.img-row');
      dragRow.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setDragImage(dragRow, 20, 20); } catch(err){}
    });
    box.addEventListener('dragend', () => {
      if (dragRow) dragRow.classList.remove('dragging');
      box.querySelectorAll('.img-row.drag-over').forEach(r => r.classList.remove('drag-over'));
      dragRow = null;
      refreshCoverBadge();
    });
    box.addEventListener('dragover', e => {
      if (!dragRow) return;
      e.preventDefault();
      e.dataTransfer.dropEffect = 'move';
      const row = e.target.closest('.img-row');
      box.querySelectorAll('.img-row.drag-over').forEach(r => r.classList.remove('drag-over'));
      if (!row || row === dragRow) return;
      row.classList.add('drag-over');
      const rect = row.getBoundingClientRect();
      const after = (e.clientY - rect.top) / rect.height > 0.5;
      box.insertBefore(dragRow, after ? row.nextSibling : row);
    });
    box.addEventListener('drop', e => { e.preventDefault(); });

    refreshCoverBadge();
  }

  /* ----- Product translations: auto-detect language + machine-translate draft ----- */
  const trBtn = document.getElementById('btn-auto-translate');
  if (trBtn) {
    trBtn.addEventListener('click', async () => {
      const status = document.getElementById('tr-status');
      const overwrite = document.getElementById('tr-overwrite').checked;
      const name = (document.querySelector('#prod-form [name="name"]')  || {}).value || '';
      const short = (document.querySelector('#prod-form [name="short_description"]') || {}).value || '';
      const desc = (document.querySelector('#prod-form [name="description"]') || {}).value || '';

      if (!name.trim() && !short.trim() && !desc.trim()) { status.textContent = tr('Nothing to translate'); return; }

      trBtn.disabled = true;
      status.textContent = tr('Translating');
      const fd = new FormData();
      fd.append('_csrf', csrf() || document.querySelector('#translations-form [name="_csrf"]').value);
      fd.append('name', name);
      fd.append('short_description', short);
      fd.append('description', desc);
      fd.append('source_language', document.getElementById('tr-source').value);

      const res = await fetch(window.location.pathname.replace(/\/$/, '') + '/translate-auto', { method: 'POST', body: fd })
        .then(r => r.json()).catch(() => ({ ok: false }));

      trBtn.disabled = false;
      if (!res.ok) { status.textContent = res.error || tr('Translate failed'); return; }

      Object.entries(res.translations).forEach(([lang, fields]) => {
        Object.entries(fields).forEach(([field, value]) => {
          const input = document.querySelector(`#translations-form [data-tr-lang="${lang}"][data-tr-field="${field}"]`);
          if (!input) return;
          if (!overwrite && input.value.trim() !== '') return;
          input.value = value;
        });
      });
      status.textContent = tr('Detected language') + ': ' + res.source.toUpperCase();
    });
  }

  function debounce(fn, ms){ let t; return function(){ clearTimeout(t); t = setTimeout(() => fn.apply(this, arguments), ms); }; }
})();

(() => {
 const btn=document.getElementById('generate-ai-card'); if(!btn)return;
 const form=document.getElementById('prod-form'),status=document.getElementById('ai-card-status'),preview=document.getElementById('ai-card-preview');
 const fields=['name','short_description','description','meta_title','meta_description','tags'];
 const labels={'name':'Name','short_description':'Short description','description':'Description','meta_title':'Meta title','meta_description':'Meta description','tags':'Tags'};
 const t=k=>(window.APP_I18N||{})[k]||k; let draft=null;
 btn.addEventListener('click',async()=>{
  btn.disabled=true;status.textContent=t('AI card working');preview.hidden=true;draft=null;
  try{
   const fd=new FormData();fd.set('_csrf',form.querySelector('[name="_csrf"]').value);
   ['name','short_description','description'].forEach(k=>fd.set(k,form.querySelector('[name="'+k+'"]').value));
   fd.set('attributes',JSON.stringify([...document.querySelectorAll('#params-list .param-row')].map(row=>({name:row.querySelector('[name="pname[]"]').value,value:row.querySelector('[name="pvalue[]"]').value}))));
   const response=await fetch(location.pathname.replace(/\/$/,'')+'/ai-card',{method:'POST',body:fd});const data=await response.json();
   if(!response.ok||!data.ok)throw new Error(data.error||t('AI unavailable'));
   draft=data.card;const body=preview.querySelector('tbody');body.replaceChildren();
   fields.forEach(field=>{const tr=document.createElement('tr'),th=document.createElement('th'),td=document.createElement('td');th.textContent=t(labels[field]);td.textContent=draft[field]||'';tr.append(th,td);body.append(tr)});
   preview.hidden=false;status.textContent=t('AI card ready');
  }catch(error){status.textContent=error.message||t('AI unavailable')}finally{btn.disabled=false}
 });
 document.getElementById('apply-ai-card').addEventListener('click',()=>{
  if(!draft)return;
  const overwrite=document.getElementById('ai-card-overwrite').checked;
  fields.forEach(field=>{const input=form.querySelector('[name="'+field+'"]');if(input&&draft[field]&&(overwrite||!input.value.trim()))input.value=draft[field]});
  preview.hidden=true;status.textContent=t('AI card applied');draft=null;
 });
})();

(() => {
 const btn=document.getElementById('generate-params'); if(!btn)return;
 const status=document.getElementById('ai-params-status'),preview=document.getElementById('ai-params-preview');let rows=[];
 const t=k=>(window.APP_I18N||{})[k]||k;
 btn.addEventListener('click',async()=>{
  btn.disabled=true;status.textContent=t('AI working');preview.hidden=true;
  try{
   const fd=new FormData();fd.set('_csrf',document.querySelector('#params-form [name="_csrf"]').value);
   ['name','description','short_description'].forEach(k=>fd.set(k,document.querySelector('#prod-form [name="'+k+'"]')?.value||''));
   const res=await fetch(location.pathname.replace(/\/$/,'')+'/ai-params',{method:'POST',body:fd});const data=await res.json();
   if(!res.ok||!data.ok)throw new Error(data.error||t('AI unavailable'));
   rows=data.attributes;const body=preview.querySelector('tbody');body.replaceChildren();
   rows.forEach(r=>{const tr=document.createElement('tr');[r.name,r.value].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.append(td)});body.append(tr)});
   preview.hidden=!rows.length;status.textContent=rows.length?'':t('AI empty');
  }catch(e){status.textContent=e.message||t('AI unavailable')}finally{btn.disabled=false}
 });
 document.getElementById('dismiss-ai-params').onclick=()=>{preview.hidden=true;rows=[]};
 document.getElementById('apply-ai-params').onclick=()=>{
  const names=new Set([...document.querySelectorAll('#params-list [name="pname[]"]')].map(e=>e.value.trim().toLocaleLowerCase()));
  rows.forEach(r=>{const key=r.name.trim().toLocaleLowerCase();if(names.has(key))return;names.add(key);document.getElementById('add-param').click();const row=document.getElementById('params-list').lastElementChild;row.querySelector('[name="pname[]"]').value=r.name;row.querySelector('[name="pvalue[]"]').value=r.value;});
  preview.hidden=true;status.textContent=t('AI applied');
 };
})();

(() => {
 const search=document.getElementById('mapping-search'); if(!search)return;
 const rows=[...document.querySelectorAll('[data-mapping-row]')],counter=document.getElementById('mapping-visible-count'),empty=document.getElementById('mapping-no-results');
 const update=()=>{
  const query=search.value.trim().toLocaleLowerCase();let visible=0;
  rows.forEach(row=>{const match=!query||row.textContent.toLocaleLowerCase().includes(query);row.hidden=!match;if(match)visible++});
  if(counter)counter.textContent=((window.APP_I18N||{})['Mapping visible count']||'Показано %d из %d').replace('%d',String(visible)).replace('%d',String(rows.length));
  if(empty)empty.hidden=visible>0;
 };
 search.addEventListener('input',update);update();
})();

(() => {
 const form=document.getElementById('ai-batch-form'); if(!form)return;
 const t=k=>(window.APP_I18N||{})[k]||k, checks=[...form.querySelectorAll('[name="product_ids[]"]')];
 const start=document.getElementById('ai-batch-start'),stop=document.getElementById('ai-batch-stop'),select=document.getElementById('ai-batch-select'),progress=document.getElementById('ai-batch-progress');
 let cancelled=false;
 select?.addEventListener('click',()=>{const all=checks.every(c=>c.checked);checks.forEach(c=>c.checked=!all)});
 stop?.addEventListener('click',()=>{cancelled=true;stop.disabled=true;progress.textContent=t('AI batch stopping')});
 form.addEventListener('submit',async event=>{
  event.preventDefault(); const selected=checks.filter(c=>c.checked);
  if(!selected.length){progress.textContent=t('AI batch select first');return}
  if(selected.length>20){progress.textContent=t('AI batch max products');return}
  cancelled=false; start.disabled=true;stop.disabled=false;
  let done=0,failed=0;
  for(const checkbox of selected){
   if(cancelled)break;
   const id=checkbox.value,row=form.querySelector('[data-ai-batch-row="'+id+'"]'),cell=row?.querySelector('.ai-batch-row-status');
   if(cell)cell.textContent=t('AI batch generating');
   const data=new FormData();data.set('_csrf',form.querySelector('[name="_csrf"]').value);data.set('product_id',id);
   try{
    const response=await fetch(form.dataset.endpoint,{method:'POST',body:data,credentials:'same-origin'}),body=await response.json();
    if(!response.ok||!body.ok)throw new Error(body.error||t('AI unavailable'));
    if(cell)cell.textContent=t('AI batch draft created')+' #'+body.draft_id;done++;
   }catch(error){if(cell)cell.textContent=error.message||t('AI unavailable');failed++}
   progress.textContent=t('AI batch progress').replace('{done}',String(done+failed)).replace('{total}',String(selected.length)).replace('{created}',String(done)).replace('{failed}',String(failed));
  }
  start.disabled=false;stop.disabled=true;
  if(cancelled)progress.textContent+=` · ${t('AI batch stopped')}`;
  if(done||failed)progress.textContent+=` · ${t('AI batch review note')}`;
 });
})();
