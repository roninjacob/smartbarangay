// Laging may scrollbar track ang root (tokens.css), kaya padding lang ang idadagdag ng scrollbar compensation
// ng Bootstrap modal/offcanvas at gagalaw ang page. Tinatanggal ito bago ang susunod na paint.
const body = document.body;
if (body) {
    new MutationObserver(() => {
        if (body.style.paddingRight) body.style.removeProperty('padding-right');
    }).observe(body, { attributes: true, attributeFilter: ['style'] });
}
