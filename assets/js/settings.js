/* Progressive enhancement for the Kit settings screen. WordPress owns all saves. */
(() => {
    'use strict';
    const root = document.querySelector('.iu-kit[data-tab]');
    if (!root) return;

    const one = (selector, node = root) => node.querySelector(selector);
    const all = (selector, node = root) => Array.from(node.querySelectorAll(selector));
    const element = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    };
    const byId = id => /^[\w-]+$/.test(id) ? one('[id="' + id + '"]') : null;
    const form = one('#iu-settings, #iu-outgoing-email form');
    const email = form && form.closest('#iu-outgoing-email');
    const mobile = one('#destination');
    const header = root.closest('.iu-kit-screen')?.querySelector('.iu-kit > header.title') || root;
    const results = one('#results', header);
    const search = one('#search', header);
    const index = JSON.parse(one('#iu-search-index')?.textContent || '[]');
    const normal = text => String(text).toLocaleLowerCase('el').normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '').replace(/ς/g, 'σ').replace(/[_-]/g, ' ');
    const entries = index.map(item => ({
        ...item,
        matchText: normal([item.label, item.old, item.hint, item.section, item.tab, item.key].join(' '))
    }));

    function find() {
        results.replaceChildren();
        const query = normal(search.value.trim());
        if (!query) return;
        const terms = query.split(/\s+/);
        const matches = entries.filter(item => terms.every(term => item.matchText.includes(term)));
        matches.sort((a, b) => Number(normal(b.label).includes(query)) - Number(normal(a.label).includes(query)));
        for (const item of matches) {
            const link = element('a', item.label);
            link.href = item.url;
            link.append(element('small', item.tab + ' → ' + item.section));
            results.append(link);
        }
        if (!matches.length) results.append(element('p', 'Δεν βρέθηκε ρύθμιση.'));
    }
    if (search && results) {
        search.addEventListener('input', find);
        search.addEventListener('focus', find);
        const container = search.closest('.search');
        document.addEventListener('click', event => {
            if (!container.contains(event.target)) results.replaceChildren();
        });
        container.addEventListener('focusout', event => {
            if (event.relatedTarget && !container.contains(event.relatedTarget)) results.replaceChildren();
        });
        container.addEventListener('keydown', event => {
            const links = all('a', results);
            const index = links.indexOf(event.target);
            if (event.key === 'Escape') {
                search.focus();
                results.replaceChildren();
            } else if (event.key === 'Enter' && index < 0 && links.length) {
                event.preventDefault();
                links[0].click();
            } else if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                const target = event.key === 'ArrowDown' ? links[index + 1] || links[0] : links[index - 1] || search;
                target?.focus();
            }
        });
    }

    for (const filter of all('[data-filter]')) {
        filter.addEventListener('click', () => {
            const type = filter.dataset.filter;
            for (const button of all('[data-filter]')) button.setAttribute('aria-pressed', String(button === filter));
            const items = all('.item[data-on]');
            for (const item of items) {
                item.hidden = type !== 'all' && item.dataset[type] !== '1';
                const details = one('details', item);
                if (details) details.open = type === 'on';
            }
            if (one('#iu-empty')) one('#iu-empty').hidden = items.some(item => !item.hidden);
        });
    }

    function jump(hash, smooth = false) {
        let target = byId(hash.slice(1));
        if (!target) return false;
        const hidden = target.closest('[data-parent][hidden]');
        if (hidden) target = byId(hidden.dataset.parent) || target;
        const field = target.closest('.field');
        const panel = field || target;
        const focus = target.matches('input:enabled,textarea:enabled,select:enabled') ? target : one('h3', panel) || panel;
        all('.field.hit').forEach(node => node.classList.remove('hit'));
        if (field) field.classList.add('hit');
        if (focus.tabIndex < 0) focus.tabIndex = -1;
        focus.focus({ preventScroll: true });
        panel.scrollIntoView({
            block: field ? 'center' : 'start',
            behavior: smooth && !matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto'
        });
        return true;
    }

    // Work with real links so modified clicks and opening another tab still work.
    let navigate = url => location.assign(url);
    function handleKitLink(event) {
        const link = event.target.closest('a[href]');
        if (!link || link.target === '_blank' || event.defaultPrevented || event.button ||
            event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (link.dataset.risk && !window.confirm(link.dataset.risk)) {
            event.preventDefault();
            return;
        }
        const url = new URL(link.href);
        if (url.origin !== location.origin) return;
        const result = link.closest('#results');
        if (result) {
            search.value = '';
            results.replaceChildren();
        }
        // A search result can point to the current panel via a canonical URL even
        // when this page has iu_saved, a legacy tab alias, or a debug flag.
        const current = url.pathname === location.pathname && url.search === location.search;
        if ((current || result) && url.hash && jump(url.hash, true)) {
            event.preventDefault();
            if (location.hash !== url.hash) history.pushState(null, '', url.hash);
        } else if (link.closest('#storage')) {
            // These are nonce-bound tool actions. Use the native unload prompt,
            // never turn them into a post-save redirect.
            return;
        } else if (url.searchParams.get('page') === 'istodata-utilities' || url.searchParams.has('iu_refresh_widgets')) {
            event.preventDefault();
            navigate(url.href);
        }
    }
    root.addEventListener('click', handleKitLink);
    results?.addEventListener('click', handleKitLink);
    if (mobile) {
        const picker = mobile.form;
        const chooseTab = () => {
            if (!mobile.value || mobile.selectedOptions[0].defaultSelected) return;
            const destination = new URL(picker.action);
            destination.search = new URLSearchParams(new FormData(picker));
            // Keep the current tab selected if navigation is cancelled or validation fails.
            picker.reset();
            navigate(destination.href);
        };
        mobile.setAttribute('aria-label', 'Καρτέλα — η επιλογή ανοίγει αμέσως την ενότητα');
        mobile.addEventListener('change', chooseTab);
        picker.addEventListener('submit', event => {
            event.preventDefault();
            chooseTab();
        });
        window.addEventListener('pageshow', () => picker.reset());
    }
    root.classList.add('iu-ready');
    if (location.hash) requestAnimationFrame(() => jump(location.hash));
    if (!form) return;

    const submit = one('#submit, #iu_mail_submit', form);
    const savebar = one('#savebar', form);
    // A pointer click on an already focused switch can retain :focus-visible.
    for (const toggle of all('.iu-widget-switch input', form)) {
        const clearPointer = () => toggle.classList.remove('iu-pointer');
        toggle.closest('label').addEventListener('pointerdown', () => toggle.classList.add('iu-pointer'));
        toggle.addEventListener('keydown', clearPointer);
        toggle.addEventListener('focusout', clearPointer);
        toggle.addEventListener('pointercancel', clearPointer);
    }
    const review = one('#review', form);
    const undo = one('#undo', form);
    const status = one('#iu-dirty', form);
    const next = form.elements.namedItem('iu_next');
    const rejected = form.dataset.invalid === '1';

    // This local helper has no named fields, save actions or network requests.
    const builder = one('.iu-cdn-builder', form);
    if (builder) {
        const {host, path} = builder.dataset;
        const mode = byId('iu-cdn-mode');
        const paths = byId('iu-cdn-paths');
        const expression = byId('iu-cdn-expression');
        const copy = byId('iu-cdn-copy');
        const result = byId('iu-cdn-result');

        function renderExpression() {
            const wide = mode.value === 'uploads';
            byId('iu-cdn-files').hidden = wide;
            byId('iu-cdn-wide').hidden = !wide;
            copy.disabled = true;
            expression.hidden = true;
            expression.textContent = '';
            result.textContent = '';
            let match;
            if (wide) {
                match = 'starts_with(http.request.uri.path, "' + path +
                    '") and http.request.uri.path.extension in {"jpg" "jpeg" "png"}';
            } else {
                const files = new Set();
                for (const [index, raw] of paths.value.split('\n').entries()) {
                    const line = raw.trim();
                    if (!line) continue;
                    const invalid = 'Ελέγξτε τη γραμμή ' + (index + 1) + '. Χρησιμοποιήστε αρχικό αρχείο από την παραπάνω διαδρομή.';
                    const file = line.replace(/^https?:\/\/[^/]+/i, '');
                    const prefix = line.slice(0, line.length - file.length).toLowerCase();
                    if ((prefix && prefix !== 'https://' + host && prefix !== 'http://' + host) ||
                        !file.startsWith(path) || !/\.(jpe?g|png)$/i.test(file) ||
                        /[\\?#"\s\x00-\x1f\x7f]|\/\/|\/\.|%(?![89a-f][0-9a-f]|20)/i.test(file)) {
                        result.textContent = invalid;
                        return;
                    }
                    // Use the URL path sent by the browser, including UTF-8 percent encoding.
                    const encoded = new URL(file, 'https://' + host).pathname;
                    try {
                        decodeURIComponent(encoded);
                    } catch {
                        result.textContent = invalid;
                        return;
                    }
                    files.add('"' + encoded + '"');
                }
                if (!files.size) {
                    result.textContent = 'Προσθέστε τουλάχιστον μία ελεγμένη δημόσια εικόνα.';
                    return;
                }
                match = 'http.request.uri.path in {' + Array.from(files).join(' ') + '}';
            }
            const rule = '(http.host eq "' + host + '" and http.request.uri.query eq "" and ' + match + ')';
            if (rule.length > 4000) {
                result.textContent = 'Η έκφραση είναι πολύ μεγάλη. Χωρίστε τις εικόνες σε μικρότερες λίστες.';
                return;
            }
            expression.textContent = rule;
            expression.hidden = false;
            copy.disabled = false;
        }
        mode.addEventListener('change', renderExpression);
        paths.addEventListener('input', renderExpression);
        form.addEventListener('reset', () => queueMicrotask(renderExpression));
        window.addEventListener('pageshow', renderExpression);
        renderExpression();
        // Write directly on the confirmation click, without returning from a browser prompt.
        async function copyRule(rule) {
            if (!rule || rule !== expression.textContent) return;
            try {
                await navigator.clipboard.writeText(rule);
                if (expression.textContent === rule) result.textContent = 'Η έκφραση αντιγράφηκε.';
            } catch {
                if (expression.textContent !== rule) return;
                expression.focus();
                window.getSelection()?.selectAllChildren(expression);
                result.textContent = 'Η αυτόματη αντιγραφή δεν είναι διαθέσιμη. Αντιγράψτε την επιλεγμένη έκφραση με Ctrl+C ή ⌘C.';
            }
        }
        copy.addEventListener('click', () => {
            const rule = expression.textContent;
            if (!rule) return;
            const scope = mode.value === 'uploads'
                ? 'όλες οι εικόνες JPG, JPEG και PNG στον φάκελο ' + host + path + ', μαζί με όσες θα προστεθούν στο μέλλον,'
                : 'όλες οι επιλεγμένες εικόνες στο ' + host;
            showDialog('Αντιγραφή έκφρασης', [
                element('p', 'Επιβεβαιώνετε ότι ' + scope + ' είναι δημόσιες και μπορούν να αποθηκευτούν στο CDN;')
            ], [['Ακύρωση'], ['Αντιγραφή', () => copyRule(rule), 'button-primary']]);
        });
    }

    const controls = all('input:not([type=hidden],[type=submit],[type=button]),textarea,select', form)
        .filter(input => !input.closest('.iu-cdn-builder, .iu-e2') && (!input.disabled || input.name === 'email'));
    const value = input => input.type === 'checkbox' || input.type === 'radio' ? input.checked : input.value;
    const initial = new Map(controls.map(input => [input, value(input)]));
    const childGroups = all('[data-parent]', form);
    const locked = new Set(all('input:disabled,textarea:disabled,select:disabled', form));
    const mailMode = () => email && one('input[name="mode"]:checked', form)?.value;
    const recipient = email && form.elements.namedItem('email');
    const consent = email && form.elements.namedItem('confirm');
    const checked = key => byId(key)?.checked;
    const title = input => input.getAttribute('aria-label') ||
        input.labels?.[0]?.textContent.trim() || input.name;

    function syncDependencies() {
        for (const group of childGroups) {
            group.hidden = !checked(group.dataset.parent);
        }
        for (const group of childGroups) {
            // The server also checks parents. Exclude hidden zero-value markers as well.
            for (const input of all('input,textarea,select', group)) {
                input.disabled = locked.has(input) || Boolean(input.closest('[data-locked],[data-parent][hidden]'));
                if (input.id === 'storage_limit') input.required = !input.disabled;
            }
        }
        for (const warning of all('[data-warning-key]', form)) {
            const key = warning.dataset.warningKey;
            if (byId(key)) warning.hidden = !checked(key);
        }
        if (email) {
            const redirect = mailMode() === 'redirect';
            recipient.disabled = !redirect;
            const wrapper = one('#recipient', form) || recipient.closest('p');
            if (wrapper) wrapper.hidden = !redirect;
            consent.required = mailMode() !== 'disabled';
            one('#iu-mail-warning', form).hidden = !consent.required;
        }
    }

    let changes = [];
    let leaving = false;
    const dirty = () => rejected || changes.length > 0 || Boolean(consent?.checked);
    function update() {
        syncDependencies();
        changes = controls.filter(input => !input.disabled && input !== consent &&
            value(input) !== initial.get(input) && (input.type !== 'radio' || input.checked));
        const count = changes.length;
        all('.changed', form).forEach(node => node.classList.remove('changed'));
        changes.forEach(input => input.closest('.field, td')?.classList.add('changed'));
        all('[data-count]', form).forEach(label => {
            const n = changes.filter(input => label.closest('section')?.contains(input)).length;
            label.textContent = n ? n + (n === 1 ? ' αλλαγή' : ' αλλαγές') : '';
        });
        // Preview the fallback without preventing submission. The server validates the address.
        const address = recipient?.value || '';
        const fallback = mailMode() === 'redirect' && (
            address.length > 254 ||
            !/^[a-z0-9.!#$%&'*+\/=?^_\x60{|}~-]{1,64}@(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/i.test(address)
            || address.startsWith('.') || address.includes('..') || address.includes('.@') || /\s/.test(address)
        );
        if (email) one('#iu-mail-target', form).textContent = mailMode() === 'redirect' && !fallback
            ? 'Για 24 ώρες όλα τα μηνύματα και τα συνημμένα θα αποστέλλονται στη διεύθυνση ' + address + '. Μετά οι αποστολές θα αποκλειστούν.'
            : 'Οι αποστολές θα αποκλειστούν μέχρι να αλλάξω τη ρύθμιση.';
        if (email) {
            one('#iu-mail-fallback', form).textContent = fallback ?
                'Χωρίς έγκυρο παραλήπτη θα εφαρμοστεί αποκλεισμός email.' : '';
            const blockHelp = one('#iu-mail-block-help', form);
            blockHelp.hidden = blockHelp.dataset.active !== '1' && mailMode() !== 'block' && !fallback;
        }
        const renew = mailMode() === 'redirect' && !count && !fallback;
        if (status) status.textContent = rejected ? 'Διορθώστε τις αλλαγές πριν από την αποθήκευση.' :
            count ? count + (count === 1 ? ' μη αποθηκευμένη αλλαγή' : ' μη αποθηκευμένες αλλαγές') :
            renew ? 'Νέα αποθήκευση ξεκινά νέο 24ωρο.' : consent?.checked ? 'Επιβεβαίωση αποκλεισμού email.' : '';
        if (savebar) savebar.hidden = !dirty();
        if (review) review.hidden = !count;
        if (undo) undo.disabled = !dirty();
        if (submit) {
            submit.disabled = !dirty();
            if (email) submit.value = fallback ? 'Αποθήκευση αποκλεισμού' :
                renew ? 'Ανανέωση ανακατεύθυνσης για 24 ώρες' : 'Αποθήκευση ρύθμισης email';
        }
    }
    function edited(event) {
        if (email && (event.target.name === 'mode' ||
            event.target === recipient)) consent.checked = false;
        update();
    }
    form.addEventListener('input', edited);
    form.addEventListener('change', edited);
    window.addEventListener('pageshow', () => {
        leaving = false;
        if (consent) consent.checked = false;
        update();
    });
    window.addEventListener('beforeunload', event => {
        if (!leaving && dirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    function changeList() {
        const list = element('ul');
        for (const input of changes) {
            const item = element('li');
            if (input.type === 'radio') {
                item.textContent = 'Τρόπος αποστολής · ' + title(input);
            } else {
                const display = v => typeof v === 'boolean' ? (v ? 'Ναι' : 'Όχι') : v || '—';
                item.append(element('strong', title(input)), element('br'),
                    display(initial.get(input)) + ' → ' + display(value(input)));
            }
            list.append(item);
        }
        return list;
    }

    function showDialog(heading, nodes, choices) {
        const dialog = element('dialog');
        const header = element('h2', heading);
        header.id = 'iu-dialog-title';
        dialog.setAttribute('aria-labelledby', header.id);
        const buttons = element('div', null, 'flex');
        for (const [label, action, style] of choices) {
            const button = element('button', label, 'button ' + (style || ''));
            button.type = 'button';
            button.addEventListener('click', () => {
                dialog.close();
                action?.();
            });
            buttons.append(button);
        }
        dialog.append(header, ...nodes, buttons);
        root.append(dialog);
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
        dialog.showModal();
    }

    review?.addEventListener('click', () => {
        showDialog('Μη αποθηκευμένες αλλαγές', [changeList()], [['Κλείσιμο']]);
    });
    undo?.addEventListener('click', () => {
        if (rejected) {
            leaving = true;
            location.assign(location.href.split('#')[0]);
            return;
        }
        const returnTo = changes[0] || consent;
        form.reset();
        if (consent) consent.checked = false;
        update();
        // The undo button disappears along with the bar.
        returnTo?.focus({ preventScroll: true });
    });

    let pending = '';
    let accepted = false;
    function save(destination = '') {
        pending = destination;
        // The native submitter and browser constraints must also apply to save-and-go.
        try {
            form.requestSubmit(submit);
        } finally {
            pending = '';
        }
    }
    function risks() {
        const risks = [];
        for (const group of all('[data-risk]', form)) {
            const input = one('input[type="checkbox"]', group);
            if (input?.checked && !input.disabled && (rejected || !initial.get(input))) risks.push(...group.dataset.risk.split('\n'));
        }
        if (byId('istodata_hosted') && !checked('istodata_hosted') && initial.get(byId('site_suspended'))) {
            risks.push('Η διακοπή φιλοξενίας θα άρει την αναστολή δημόσιας πρόσβασης.');
        }
        return risks;
    }
    form.addEventListener('submit', event => {
        update();
        const warnings = risks();
        if (!accepted && warnings.length) {
            event.preventDefault();
            const destination = pending;
            const list = element('ul');
            warnings.forEach(warning => list.append(element('li', warning)));
            const nodes = [list, changeList()];
            const image = byId('image_format_cache');
            if (image?.checked && !image.disabled && (rejected || !initial.get(image))) {
                nodes.unshift(element('p', 'Πριν ενεργοποιήσετε τη λειτουργία, επιβεβαιώστε τα παρακάτω.'));
            }
            showDialog('Εφαρμογή στο ' + (root.dataset.host || location.hostname), nodes, [
                ['Ακύρωση'],
                ['Επιβεβαίωση και αποθήκευση', () => {
                    accepted = true;
                    try { save(destination); } finally { accepted = false; }
                }, 'danger']
            ]);
            return;
        }
        const confirmation = form.elements.namedItem('iu_image_confirm');
        if (confirmation && accepted && checked('image_format_cache')) confirmation.value = confirmation.dataset.token;
        if (next) next.value = pending;
        leaving = true;
    });
    navigate = url => {
        if (!dirty()) return location.assign(url);
        showDialog('Μη αποθηκευμένες αλλαγές', [
            element('p', 'Υπάρχουν εκκρεμείς αλλαγές στην τρέχουσα καρτέλα.'),
            changeList()
        ], [
            ['Παραμονή'],
            ['Απόρριψη και μετάβαση', () => {
                leaving = true;
                location.assign(url);
            }],
            ['Αποθήκευση και μετάβαση', () => save(url), 'button-primary']
        ]);
    };
    update();
})();
