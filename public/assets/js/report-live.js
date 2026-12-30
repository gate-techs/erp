/**
 * Filters of a report that apply as they change: only its results are loaded again,
 * and the page, its lists and the place of the reader stay as they are.
 *
 * <form data-live-report="#results" data-error="...">  the action of the form gives
 * the results alone to an AJAX request. Links marked data-report-print and
 * data-report-export follow the filters. The page links of the results load in place,
 * and a title marked data-live-sort="column" fills the sort and direction fields of the form.
 * The box marked data-live-scroll keeps its place sideways. The form loads its results
 * again on the event report:reload.
 */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';

  const $ = window.jQuery;
  const form = document.querySelector('form[data-live-report]');
  if (!form) return;

  const TYPING_PAUSE = 600;
  const SHORTEST_SEARCH = 2;

  const results = document.querySelector(form.dataset.liveReport);
  const loading = document.querySelector('[data-live-loading]');
  const search = form.querySelector('input[name="search"]');
  const entity = form.querySelector('select[name="entity_id"]');
  const entityOfLists = entity?.value;

  let timer;
  let request;
  let shown = filters().toString();

  /** What the form sends. A field sent twice (a switch and its "off" value) keeps the last one. */
  function filters() {
    const params = new URLSearchParams();
    new FormData(form).forEach((value, name) => params.set(name, value.trim()));
    [...params].forEach(([name, value]) => value || params.delete(name));
    return params;
  }

  function schedule(delay) {
    clearTimeout(timer);
    timer = setTimeout(load, delay);
  }

  function showLoading(isLoading) {
    results.classList.toggle('is-loading', isLoading);
    results.setAttribute('aria-busy', isLoading);
    if (loading) loading.hidden = !isLoading;
  }

  /** Any change of the filters starts again from the first page. */
  async function load(page) {
    clearTimeout(timer);
    const params = filters();
    if (page > 1) params.set('page', page);

    // The lists of the form belong to one entity, so another entity needs the whole page
    if (entity && entity.value !== entityOfLists) {
      ['cost_center_id', 'party'].forEach(name => params.delete(name));
      showLoading(true);
      location.assign(`${form.action}?${params}`);
      return;
    }

    request?.abort();
    if (params.toString() === shown) {
      showLoading(false);
      return;
    }

    const current = (request = new AbortController());
    const address = `${form.action}?${params}`;
    showLoading(true);

    try {
      const response = await fetch(address, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        cache: 'no-store',
        signal: current.signal
      });

      // The session ended: the page itself leads to the login
      if (response.redirected || response.status === 401 || response.status === 419) {
        location.assign(address);
        return;
      }
      if (!response.ok) throw new Error(response.status);

      const html = await response.text();
      if (current !== request) return;

      const sideways = results.querySelector('[data-live-scroll]')?.scrollLeft;
      results.innerHTML = html;
      if (sideways) results.querySelector('[data-live-scroll]')?.scrollTo({ left: sideways });
      shown = params.toString();
      history.replaceState(null, '', address);
      updateLinks(params);
      updateSearchBox();
      $(results).trigger('report:loaded');
    } catch (error) {
      if (current !== request || error.name === 'AbortError') return;
      shown = null;
      results.innerHTML = '<div class="alert alert-danger mb-0" role="alert"></div>';
      results.firstChild.textContent = form.dataset.error;
    }

    showLoading(false);
  }

  function updateLinks(params) {
    params.delete('page');
    document.querySelectorAll('[data-report-print], [data-report-export]').forEach(link => {
      const url = new URL(link.href);
      const query = new URLSearchParams(params);
      ['template_id', 'orientation', 'by_branch'].forEach(name => {
        if (url.searchParams.has(name)) query.set(name, url.searchParams.get(name));
      });
      url.search = query;
      link.href = url.href;
    });
  }

  function updateSearchBox() {
    const found = results.querySelector('[data-live-search-result]');
    const label = form.querySelector('[data-search-result]');
    const clear = form.querySelector('[data-search-clear]');
    if (label) label.textContent = found ? found.content.textContent.replace(/\s+/g, ' ').trim() : '';
    if (clear) clear.hidden = !search.value;
  }

  // The same filters again, for what is saved on the server (the columns of the report)
  $(form).on('report:reload', () => {
    shown = null;
    load(Number(new URLSearchParams(location.search).get('page')) || 1);
  });

  // jQuery events: select2 and the page's own buttons only fire those
  $(form)
    .on('change', 'select, input:not([name="search"])', () => schedule(50))
    .on('submit', event => {
      event.preventDefault();
      load();
    });

  results.addEventListener('click', event => {
    const pageLink = event.target.closest('a.page-link');
    const title = event.target.closest('[data-live-sort]');

    if (pageLink) {
      event.preventDefault();
      load(Number(new URL(pageLink.href).searchParams.get('page')) || 1);
    } else if (title) {
      const { sort, direction } = form.elements;
      const isSame = sort.value === title.dataset.liveSort;
      direction.value = isSame && direction.value !== 'desc' ? 'desc' : 'asc';
      sort.value = title.dataset.liveSort;
      load();
    }
  });

  search?.addEventListener('input', () => {
    const length = search.value.trim().length;
    clearTimeout(timer);
    if (!length || length >= SHORTEST_SEARCH) schedule(TYPING_PAUSE);
  });
});
