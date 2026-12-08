// Reports print (06F): the Print button opens the browser print dialog. For the printout, every chart is drawn
// in full and every "View data" table is opened; closed tables close again afterwards. Ctrl+P works the same.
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
