// Activity log loading state: while a filter, chip or page link loads the next page, the list dims and shows a
// spinner (CSS, still for reduced motion) and is marked busy for screen readers. The page itself is server-rendered.
const page = document.querySelector('[data-activity-log]');
const results = page?.querySelector('[data-activity-results]');

function showLoading() {
    results.classList.add('is-loading');
    results.setAttribute('aria-busy', 'true');
}

if (page && results) {
    page.addEventListener('submit', (event) => {
        if (event.target.matches('form[data-activity-filter]')) showLoading();
    });
    page.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-activity-filter], .report-pagination a');
        if (link && !event.defaultPrevented && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey) showLoading();
    });
    // Coming back with the browser's Back button restores the page from cache without a new load.
    window.addEventListener('pageshow', () => {
        results.classList.remove('is-loading');
        results.removeAttribute('aria-busy');
    });
}
