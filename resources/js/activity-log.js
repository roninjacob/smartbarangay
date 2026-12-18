// Loading state ng Activity log: habang naglo-load ang susunod na page galing sa filter, chip o page link,
// lumalabo ang listahan at may spinner (CSS, hindi gumagalaw kapag reduced motion), at naka-busy para sa
// screen readers. Server pa rin ang gumagawa ng page.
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
    // Kapag bumalik gamit ang Back button, galing sa cache ang page at walang bagong load.
    window.addEventListener('pageshow', () => {
        results.classList.remove('is-loading');
        results.removeAttribute('aria-busy');
    });
}
