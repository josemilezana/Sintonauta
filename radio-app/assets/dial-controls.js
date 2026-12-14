(() => {
'use strict';
const byId = id => document.getElementById(id);

function attachOrderControls({grid, toggle, help, notice, announcement, opener, model, collectionName, positionLabel}) {
    const toolbar = toggle.closest('.dial-tools');
    const toggleLabel = toggle.querySelector('.order-label');
    const dock = byId('playback-dock');
    let ordering = false;
    let drag = null;
    const visible = () => [...grid.children].filter(card => !card.hidden);
    const nameOf = card => card.querySelector('strong').textContent;

    function updateControls() {
        const cards = visible();
        if (grid.children.length < 2) ordering = false;
        grid.classList.toggle('is-ordering', ordering);
        toggle.setAttribute('aria-pressed', String(ordering));
        toggle.disabled = grid.children.length < 2;
        toggleLabel.textContent = ordering ? 'Listo' : 'Ordenar';
        help.hidden = !ordering;
        for (const card of grid.children) {
            card.querySelector('.station-play').disabled = ordering;
            card.querySelector('.station-remove').disabled = model.busy;
            if (!ordering || card.hidden) continue;
            card.querySelector('[data-step="previous"]').disabled = model.busy || card === cards[0];
            card.querySelector('[data-step="next"]').disabled = model.busy || card === cards[cards.length - 1];
            card.querySelector('.station-handle').disabled = model.busy || cards.length < 2;
        }
    }

    function findCard(id) {
        return [...grid.children].find(card => card.dataset.id === id);
    }

    function focusControl(card, selector, follow = false) {
        if (!card?.isConnected || card.hidden) return;
        const requested = card.querySelector(selector);
        const button = requested && !requested.disabled ? requested : card.querySelector('.station-handle');
        if (!button || button.disabled) return;
        button.focus({preventScroll:true});
        if (follow) {
            button.style.scrollMarginTop = (toolbar.offsetHeight + 6) + 'px';
            button.style.scrollMarginBottom = '6px';
            button.scrollIntoView({block:'nearest', inline:'nearest'});
        }
    }

    async function move(card, target, selector, follow = false) {
        if (!ordering || model.busy || !target || card === target) return;
        const cards = visible();
        if (!cards.includes(card) || !cards.includes(target)) return;
        const id = card.dataset.id;
        const side = cards.indexOf(card) < cards.indexOf(target) ? 'after' : 'before';
        notice.textContent = '';
        try {
            await model.edit('move', {id, anchor:target.dataset.id, side});
            const moved = findCard(id);
            if (!moved) return;
            const position = visible().indexOf(moved) + 1;
            announcement.textContent = nameOf(moved) + ' ocupa la posición ' + position + ' ' + positionLabel + '.';
            if (ordering) focusControl(moved, selector, follow);
        } catch (err) {
            notice.textContent = err.message;
            if (ordering) focusControl(findCard(id), selector);
        }
    }

    function step(card, distance, selector) {
        const cards = visible();
        const at = cards.indexOf(card);
        const to = Math.max(0, Math.min(cards.length - 1, at + distance));
        if (at >= 0 && at !== to) move(card, cards[to], selector, true);
    }

    async function remove(card) {
        if (model.busy) return;
        const name = nameOf(card);
        if (!window.confirm('¿Quitar «' + name + '» de tu ' + collectionName + '?')) return;
        const at = visible().indexOf(card);
        try {
            await model.edit('remove', {id:card.dataset.id});
            notice.textContent = 'Has quitado «' + name + '» de tu ' + collectionName + '.';
            const cards = visible();
            const next = cards[Math.min(at, cards.length - 1)];
            if (next) focusControl(next, ordering ? '.station-handle' : '.station-play');
            else opener.focus({preventScroll:true});
        } catch (err) {
            notice.textContent = err.message;
            card.querySelector('.station-remove')?.focus({preventScroll:true});
        }
    }

    toggle.addEventListener('click', () => {
        endDrag();
        ordering = !ordering;
        notice.textContent = '';
        updateControls();
    });
    grid.addEventListener('dialfilter', () => {endDrag(); updateControls()});
    grid.addEventListener('dialbusy', updateControls);
    grid.addEventListener('click', event => {
        const button = event.target.closest('button');
        const card = button?.closest('.station');
        if (!card || button.disabled) return;
        if (button.matches('.station-remove')) remove(card);
        if (ordering && button.dataset.step) step(card, button.dataset.step === 'next' ? 1 : -1, '[data-step="' + button.dataset.step + '"]');
    });
    grid.addEventListener('keydown', event => {
        if (!ordering || !event.target.matches('.station-handle')) return;
        const card = event.target.closest('.station');
        const cards = visible();
        const columns = Math.max(1, getComputedStyle(grid).gridTemplateColumns.split(/\s+/).filter(Boolean).length);
        const distance = {ArrowLeft:-1, ArrowRight:1, ArrowUp:-columns, ArrowDown:columns, Home:-cards.length, End:cards.length}[event.key];
        if (typeof distance === 'number') {
            event.preventDefault();
            if (!model.busy) step(card, distance, '.station-handle');
        }
    });

    // Only the handle captures a touch. Swiping the rest of a card scrolls the page.
    function endDrag() {
        if (!drag) return;
        const previous = drag;
        drag = null;
        cancelAnimationFrame(previous.frame);
        previous.card.classList.remove('moving');
        previous.target?.removeAttribute('data-insert');
        previous.preview?.remove();
        if (grid.hasPointerCapture?.(previous.id)) grid.releasePointerCapture(previous.id);
    }

    function updateTarget() {
        const under = document.elementFromPoint(drag.x, drag.y)?.closest('.station');
        const target = under && under.parentElement === grid && under !== drag.card && !under.hidden ? under : null;
        if (drag.target === target) return;
        drag.target?.removeAttribute('data-insert');
        drag.target = target;
        if (target) {
            const later = Boolean(drag.card.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_FOLLOWING);
            target.dataset.insert = later ? 'after' : 'before';
        }
    }

    function paintDrag() {
        if (!drag?.preview) return;
        const x = Math.max(6, Math.min(drag.x + 12, innerWidth - drag.preview.offsetWidth - 6));
        const y = Math.max(6, Math.min(drag.y + 14, innerHeight - drag.preview.offsetHeight - 6));
        drag.preview.style.transform = 'translate(' + x + 'px,' + y + 'px)';
        const top = Math.max(0, toolbar.getBoundingClientRect().bottom);
        const bottom = Math.min(innerHeight, dock.getBoundingClientRect().top);
        const band = Math.max(22, Math.min(68, (bottom - top) / 4));
        let speed = 0;
        if (drag.y < top + band) speed = -Math.min(16, Math.ceil((top + band - drag.y) / 3));
        else if (drag.y > bottom - band) speed = Math.min(16, Math.ceil((drag.y - bottom + band) / 3));
        if (speed) window.scrollBy(0, speed);
        updateTarget();
        drag.frame = requestAnimationFrame(paintDrag);
    }

    grid.addEventListener('pointerdown', event => {
        const handle = event.target.closest('.station-handle');
        if (!handle || handle.disabled || drag || !ordering || event.button !== 0 || event.isPrimary === false) return;
        handle.focus({preventScroll:true});
        event.preventDefault();
        drag = {id:event.pointerId, card:handle.closest('.station'), startX:event.clientX, startY:event.clientY,
            x:event.clientX, y:event.clientY, frame:0, preview:null, target:null};
        grid.setPointerCapture(event.pointerId);
    });
    // Cancel the browser's tap gesture on a captured handle as well as its native pan.
    grid.addEventListener('touchstart', event => {
        if (drag && event.target.closest('.station-handle') && event.cancelable) event.preventDefault();
    }, {passive:false});
    grid.addEventListener('pointermove', event => {
        if (!drag || event.pointerId !== drag.id) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.preview && Math.hypot(drag.x - drag.startX, drag.y - drag.startY) >= 5) {
            drag.card.classList.add('moving');
            const preview = document.createElement('div');
            preview.className = 'drag-preview';
            preview.setAttribute('aria-hidden','true');
            preview.textContent = nameOf(drag.card);
            document.body.append(preview);
            drag.preview = preview;
            paintDrag();
        }
    });
    grid.addEventListener('pointerup', event => {
        if (!drag || event.pointerId !== drag.id) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (drag.preview) updateTarget();
        const {card, target} = drag;
        endDrag();
        if (target) move(card, target, '.station-handle');
    });
    grid.addEventListener('pointercancel', endDrag);
    grid.addEventListener('lostpointercapture', endDrag);
    window.addEventListener('blur', endDrag);
    document.addEventListener('keydown', event => {if (event.key === 'Escape') endDrag()});
    document.addEventListener('radio-section-change', endDrag);
    updateControls();
}

window.RadioCollections = {attachOrderControls};
attachOrderControls({
    grid:byId('station-list'), toggle:byId('dial-order-toggle'), help:byId('order-help'),
    notice:byId('dial-notice'), announcement:byId('order-announcement'), opener:byId('directory-open'),
    model:window.RadioDial, collectionName:'dial', positionLabel:'del dial visible'
});
})();
