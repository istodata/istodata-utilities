(() => {
    'use strict';
    const storage = document.querySelector('.iu-kit #storage[data-poll]');
    if (!storage) return;
    const find = id => storage.querySelector('#' + id);
    const text = find('iu-progress-text');
    const manual = find('iu-manual-calc');
    const retry = find('iu-storage-retry');
    const queue = find('iu-queue');
    const step = find('iu-queue-step');
    let timer, poll;

    async function request(url, options = {}) {
        const response = await fetch(url, { cache: 'no-store', ...options });
        if (!response.ok) throw new Error();
        const result = await response.json();
        if (!result.success || !result.data) throw new Error();
        return result.data;
    }

    // Replace measurements only. The settings form, focus and unsaved draft stay intact.
    async function refresh() {
        clearTimeout(timer);
        retry.hidden = true;
        poll = new AbortController();
        try {
            const state = await request(storage.dataset.poll, { signal: poll.signal });
            storage.querySelectorAll('[data-stat]').forEach(node => {
                const value = state[node.dataset.stat];
                if (node.textContent !== value) node.textContent = value;
            });
            storage.querySelector('.storage-progress-bar').value = state.percent;
            queue.hidden = !state.pending;
            queue.querySelector('progress').value = state.index;
            if (step) step.hidden = !state.pending;
            find('iu-stale').hidden = !state.stale;
            if (state.pending) timer = setTimeout(refresh, 10000);
        } catch (error) {
            if (error.name === 'AbortError') return;
            text.textContent = 'Η κατάσταση δεν ενημερώθηκε. Οι αλλαγές στη φόρμα διατηρούνται.';
            retry.hidden = false;
        }
    }

    retry.addEventListener('click', () => {
        text.textContent = '';
        refresh();
    });

    manual.addEventListener('click', async () => {
        clearTimeout(timer);
        poll?.abort();
        retry.hidden = true;
        manual.disabled = true;
        find('iu-calc-progress').hidden = false;
        const bar = find('iu-progress-bar');
        bar.value = 0;
        text.textContent = 'Υπολογισμός αρχείων σε παρτίδες…';
        let batch = { dir_index: 0, dir_position: 0, total_size: 0 };
        try {
            do {
                const { dir_index, dir_position, total_size } = batch;
                batch = await request(window.ajaxurl, {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'iu_manual_batch_calc', nonce: manual.dataset.nonce,
                        dir_index, dir_position, total_size
                    })
                });
                bar.value = batch.dir_index;
                if (!batch.completed) {
                    text.textContent = 'Κατάλογος ' + (batch.dir_index + 1) + '/3 · Αρχεία ' + batch.formatted_size;
                    await new Promise(resolve => setTimeout(resolve, 500));
                }
            } while (!batch.completed);
            text.textContent = 'Ο υπολογισμός σε παρτίδες ολοκληρώθηκε.';
            await refresh();
        } catch {
            text.textContent = 'Ο υπολογισμός διακόπηκε. Δοκιμάστε ξανά ή ανανεώστε την κατάσταση.';
            retry.hidden = false;
        } finally {
            manual.disabled = false;
        }
    });
    if (storage.dataset.pending === '1') timer = setTimeout(refresh, 10000);
})();
