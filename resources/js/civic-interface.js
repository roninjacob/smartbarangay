// Dagdag lang sa UI. Ang naka-markang GET filter form lang ang sinu-submit.
const summary = document.querySelector('[data-validation-summary]');
if (summary) summary.focus({ preventScroll: false });

const worklistFilters = document.querySelector('form[data-worklist-filters][method="GET"]');
worklistFilters?.querySelector('[data-worklist-status]')?.addEventListener('change', () => {
    worklistFilters.requestSubmit();
});

// Nasa sariling scrollable na area (kaya ng keyboard) ang malapad na tables.
document.querySelectorAll('.civic-ui .table-responsive').forEach((region) => {
    if (!region.hasAttribute('tabindex')) region.tabIndex = 0;
    if (!region.hasAttribute('role')) region.setAttribute('role', 'region');
    if (!region.hasAttribute('aria-label') && !region.hasAttribute('aria-labelledby')) {
        const caption = region.querySelector('caption')?.textContent.trim();
        region.setAttribute('aria-label', caption || 'Data table: scroll to see more columns');
    }
});

// May hiwalay na public na paliwanag ang rejection; hindi nagiging public ang internal notes.
const statusInput = document.querySelector('[data-reservation-status]');
const rejectionPanel = document.querySelector('[data-rejection-message]');
if (statusInput && rejectionPanel) {
    const input = rejectionPanel.querySelector('textarea');
    const update = () => {
        const rejecting = statusInput.value === 'rejected';
        rejectionPanel.hidden = !rejecting;
        input.required = rejecting;
        input.disabled = !rejecting;
    };
    statusInput.addEventListener('change', update);
    update();
}
