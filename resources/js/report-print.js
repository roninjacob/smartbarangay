// Pag-print ng reports: binubuksan ng Print button ang print dialog ng browser. Sa printout, buo ang bawat
// chart at bukas ang bawat "View data" table; isinasara ulit pagkatapos ang dating sarado. Pareho rin sa
// Ctrl+P.
const reportPage = document.querySelector('.report-page');

if (reportPage) {
    let reopened = [];

    window.addEventListener('beforeprint', () => {
        reportPage.querySelectorAll('.chart').forEach((chart) => chart.classList.add('drawn'));
        reopened = [...reportPage.querySelectorAll('details.report-chart-data:not([open])')];
        reopened.forEach((details) => { details.open = true; });
    });
    window.addEventListener('afterprint', () => {
        reopened.forEach((details) => { details.open = false; });
        reopened = [];
    });
    reportPage.querySelectorAll('[data-report-print]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });
}
