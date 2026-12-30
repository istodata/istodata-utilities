(() => {
    'use strict';
    const panel = document.querySelector('.iu-kit .iu-e2');
    if (!panel) return;
    const field = name => panel.querySelector('#iu-e2-' + name);
    const profile = field('profile');
    const approval = field('public');
    const generate = field('generate');
    const status = field('status');
    const output = field('output');
    const check = field('check');
    const state = field('state');
    let revision = 0;
    let proof = '';

    function append(parent, tag, text) {
        const node = document.createElement(tag);
        node.textContent = text;
        parent.append(node);
        return node;
    }

    function reset() {
        revision++;
        proof = '';
        field('selected').hidden = profile.value !== 'selected';
        approval.checked = false;
        field('approval').hidden = true;
        generate.disabled = true;
        check.disabled = false;
        for (const id of ['issues', 'library', 'output', 'initial', 'status']) field(id).replaceChildren();
        state.className = 'chip';
        state.textContent = state.hidden ? '' : 'Δεν έχει ελεγχθεί';
    }

    function coverage(data) {
        const box = field('library');
        box.replaceChildren();
        if (data.errors.length) return;
        const suggested = profile.querySelector('option[value="' + data.suggestion + '"]');
        append(box, 'strong', 'Πρόταση · ' + suggested.textContent);
        append(box, 'p', data.eligible_flat + data.eligible_ym === 0 ?
            'Η πρόταση βασίζεται μόνο στη ρύθμιση του WordPress. Δεν βρέθηκε επαρκές δείγμα.' :
            'Απευθείας στα uploads ' + data.flat + ' · Έτος/μήνας ' + data.ym + ' · Άλλες διαδρομές ' + (data.other + data.ambiguous));
        if (data.eligible_flat && data.eligible_ym) {
            append(box, 'p', 'Δυνητική κάλυψη ανά διαδρομή · Flat ' + data.eligible_flat +
                ' · Year/Month ' + data.eligible_ym + ' · Mixed ' + (data.eligible_flat + data.eligible_ym) +
                '. Το Mixed περιλαμβάνει και μελλοντικά αρχεία. Δεν επιλέγεται αυτόματα.');
        }
        const percent = data.covered > 0 && data.covered * 100 < data.total
            ? '<1' : data.percent.toLocaleString('el-GR');
        append(box, 'p', 'Κάλυψη ' + data.covered + ' από ' + data.total +
            (data.total ? ' (' + percent + '%)' : '') + ' · Εκτός επιλογής ' + data.outside);
        if (data.outside) {
            const details = append(box, 'details', '');
            append(details, 'summary', 'Εκτός επιλογής ανά φάκελο');
            const ul = append(details, 'ul', '');
            for (const [dir, count] of Object.entries(data.groups)) append(ul, 'li', dir + ' · ' + count);
        }
        append(box, 'p', 'Η κάλυψη αφορά μόνο τις διαδρομές των συνημμένων JPG, JPEG και PNG. Δεν πιστοποιεί δημόσια πρόσβαση ή λειτουργία του CDN.');
    }

    const steps = {
        Vary: 'Eligible for cache. Vary → Default behavior → Bypass caching. Accept → Use raw header values. Accept-Encoding → Normalize values. Browser TTL → Respect origin. Αφήστε αμετάβλητα το global Browser Cache TTL, το Edge TTL και το cache key.',
        Excluded: 'Cache eligibility → Bypass cache.',
        Guard: 'Modify cache-control directives → Add directive → no-store. Cloudflare only ON.',
        Private: 'Modify cache-control directives → Remove directive → private. Cloudflare only ON. Ενεργοποιήστε τον κανόνα Private τελευταίο.'
    };
    function showRules(data) {
        append(output, 'strong', 'Σύνολο ' + data.id + ' · Cloudflare μη επαληθευμένο');
        Object.entries(steps).forEach(([name, instructions], index) => {
            const title = (index + 1) + '. ' + (index < 2 ? 'Cache Rule' : 'Cache Response Rule') + ' — ' + name;
            append(output, 'h4', title);
            append(output, 'p', instructions);
            const expression = append(output, 'pre', data.rules[name]);
            expression.dir = 'ltr';
            expression.tabIndex = 0;
            const button = append(output, 'button', 'Αντιγραφή ' + name);
            button.type = 'button';
            button.className = 'button';
            append(output, 'span', ' · ' + data.lengths[name] + ' / 4.096');
            const result = append(output, 'p', '');
            result.setAttribute('role', 'status');
            let attempt = 0;
            button.addEventListener('click', async () => {
                if (!approval.checked || !proof || !expression.isConnected) return;
                const current = ++attempt;
                try {
                    await navigator.clipboard.writeText(expression.textContent);
                    if (current === attempt) result.textContent = 'Η έκφραση αντιγράφηκε.';
                } catch {
                    if (!expression.isConnected || current !== attempt) return;
                    expression.focus();
                    window.getSelection()?.selectAllChildren(expression);
                    result.textContent = 'Αντιγράψτε την επιλεγμένη έκφραση με Ctrl+C ή ⌘C.';
                }
            });
        });
    }

    async function run(mode) {
        if (mode === 'check') reset();
        if (mode === 'generate' && !(proof && approval.checked)) return;
        const stamp = ++revision;
        check.disabled = generate.disabled = true;
        output.replaceChildren();
        status.textContent = 'Έλεγχος σε εξέλιξη…';
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'iu_e2', nonce: panel.dataset.nonce, mode, proof,
                    public: approval.checked ? '1' : '0', profile: profile.value,
                    dirs: field('dirs').value, urls: profile.value === 'selected' ? field('urls').value : ''
                })
            });
            const {success, data} = await response.json();
            if (stamp !== revision) return;
            if (!success) {
                reset();
                status.textContent = 'BLOCKED · ' + (typeof data === 'string' ? data : 'Ανανεώστε τη σελίδα και δοκιμάστε ξανά.');
                return;
            }
            field('optimizer').textContent = data.optimizer;
            field('optimizer').className = data.missingOptimizer ? 'chip orange' : '';
            state.hidden = Boolean(data.missingOptimizer);
            if (data.library) coverage(data.library);
            const issues = field('issues');
            issues.replaceChildren();
            const verdict = data.status || (data.errors.length ? 'BLOCKED' : data.warnings.length ? 'WARNING' : 'PASS');
            append(issues, 'strong', (state.hidden ? 'BLOCKED · ' : '') + 'Περιοχή ελέγχου · ' + (data.scope || profile.value));
            for (const message of data.errors) {
                if (message === data.optimizer) continue;
                append(issues, 'p', message.startsWith('UNVERIFIED · ') ? message : 'BLOCKED · ' + message);
            }
            for (const message of data.warnings) append(issues, 'p', 'WARNING · ' + message);
            state.textContent = state.hidden ? '' : verdict;
            state.className = 'chip ' + (verdict === 'PASS' ? 'green' : verdict === 'BLOCKED' ? 'red' : 'orange');
            proof = !data.errors.length && ['PASS', 'WARNING'].includes(verdict) ? data.proof : '';
            field('approval').hidden = !proof;
            if (!proof) approval.checked = false;
            const result = !proof ? 'Δεν παράγονται κανόνες. Διατηρήστε private/BYPASS και ελέγξτε τα ευρήματα.' :
                mode === 'generate' ? 'Δημιουργήθηκαν τέσσερις κανόνες. Δεν εφαρμόστηκαν στο Cloudflare.' :
                'Ο τοπικός έλεγχος επιτρέπει τη δημιουργία κανόνων μετά την επιβεβαίωση δημόσιας χρήσης.';
            status.textContent = result + ' Η ενεργοποίηση και η παράδοση στο Cloudflare δεν έχουν επαληθευτεί.';
            if (proof && mode === 'generate') showRules(data);
        } catch {
            if (stamp !== revision) return;
            reset();
            status.textContent = 'Ο έλεγχος δεν ολοκληρώθηκε. Ανανεώστε τη σελίδα και δοκιμάστε ξανά.';
        } finally {
            if (stamp === revision) {
                check.disabled = false;
                generate.disabled = !proof || !approval.checked;
            }
        }
    }

    panel.querySelector('.iu-e2-inputs').addEventListener('input', reset);
    profile.addEventListener('change', reset);
    panel.closest('form').addEventListener('reset', () => queueMicrotask(reset));
    window.addEventListener('pageshow', event => { if (event.persisted) reset(); });
    approval.addEventListener('change', () => {
        revision++;
        output.replaceChildren();
        check.disabled = false;
        generate.disabled = !approval.checked || !proof;
    });
    check.addEventListener('click', () => run('check'));
    generate.addEventListener('click', () => run('generate'));
})();
