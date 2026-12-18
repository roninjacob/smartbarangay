// Profile page: chine-check at pini-preview ang napiling picture bago i-upload (nagva-validate ulit ang
// server), at pagkatapos ng bigong save, pinupunta ang focus sa unang field na may error para makita sa
// tamang card.
const PREVIEW_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

document.querySelectorAll('[data-profile-picture-form]').forEach((form) => {
    const input = form.querySelector('input[type="file"]');
    const feedback = form.querySelector('[data-picture-feedback]');
    const preview = form.querySelector('[data-profile-preview]');
    const current = form.querySelector('[data-profile-image], [data-profile-placeholder]');
    let previewUrl = null;

    const showPreview = (file) => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = file ? URL.createObjectURL(file) : null;
        if (preview) {
            preview.hidden = !previewUrl;
            if (previewUrl) preview.src = previewUrl; else preview.removeAttribute('src');
        }
        if (current) current.hidden = Boolean(previewUrl);
    };

    input.addEventListener('change', () => {
        const file = input.files[0];
        input.setCustomValidity('');
        feedback.textContent = '';
        if (!file) { showPreview(null); return; }
        if (!PREVIEW_TYPES.includes(file.type) || !/\.(jpe?g|png|webp)$/i.test(file.name)) {
            input.setCustomValidity('Choose a JPG, JPEG, PNG or WebP image.');
        } else if (file.size > 2 * 1024 * 1024) {
            input.setCustomValidity('Choose an image no larger than 2 MB.');
        }
        showPreview(input.validity.valid ? file : null);
        feedback.textContent = input.validationMessage || `${file.name} selected. Choose Upload or Replace to save it.`;
        feedback.classList.toggle('text-danger', !input.validity.valid);
    });
});

const firstInvalid = document.querySelector('.pf-layout [aria-invalid="true"]');
if (firstInvalid) {
    firstInvalid.focus({ preventScroll: true });
    firstInvalid.scrollIntoView({ block: 'center' });
}
