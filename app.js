/* ==================================================================
   DCS Student Grade Portal – vanilla JavaScript (no libraries)
   ================================================================== */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var $  = function (sel, ctx) { return (ctx || document).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };

    /* -------------------------------------------------------------
     * Page loader: show the spinning logo ~0.5s on first load only
     * ------------------------------------------------------------- */
    var loader = $('#pageLoader');
    if (loader) {
        var seen = false;
        try { seen = sessionStorage.getItem('dcsLoaderSeen') === '1'; } catch (e) { /* storage may be blocked */ }
        if (seen || reduceMotion) {
            loader.classList.add('hide');            // only on the first page of a visit
        } else {
            try { sessionStorage.setItem('dcsLoaderSeen', '1'); } catch (e) { }
            setTimeout(function () { loader.classList.add('hide'); }, 1000); // CSS fades it at ~0.5s
        }
    }

    /* -------------------------------------------------------------
     * Admin pages: cards animate when they scroll into view (same
     * motion as the admin dashboard) instead of all at once on load.
     * ------------------------------------------------------------- */
    if (document.body.classList.contains('role-admin') || document.body.classList.contains('role-student')) {
        $$('.content .reveal').forEach(function (el) {
            el.classList.remove('reveal');
            el.classList.add('ax-anim');
            el.setAttribute('data-ax-observe', '');
        });
    }

    /* -------------------------------------------------------------
     * Staggered card reveal
     * ------------------------------------------------------------- */
    $$('.reveal').forEach(function (el, i) {
        el.style.setProperty('--i', Math.min(i, 12));
        // next frame so the transition actually runs
        requestAnimationFrame(function () { el.classList.add('in'); });
    });

    /* -------------------------------------------------------------
     * Sidebar (mobile)
     * ------------------------------------------------------------- */
    var toggle = $('#sidebarToggle');
    if (toggle) {
        toggle.addEventListener('click', function () { document.body.classList.toggle('sidebar-open'); });
        var backdrop = $('#sidebarBackdrop');
        if (backdrop) backdrop.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });
    }

    /* -------------------------------------------------------------
     * Toast notifications
     * ------------------------------------------------------------- */
    var icons = { success: 'fa-circle-check', error: 'fa-circle-xmark', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
    function showToast(type, message) {
        var stack = $('#toastStack');
        if (!stack) return;
        type = icons[type] ? type : 'info';
        var t = document.createElement('div');
        t.className = 'toast ' + type;
        t.setAttribute('role', type === 'error' ? 'alert' : 'status');
        var i = document.createElement('i');
        i.className = 'fa-solid ' + icons[type];
        var span = document.createElement('span');
        span.textContent = message; // textContent = no HTML injection
        t.appendChild(i);
        t.appendChild(span);
        stack.appendChild(t);
        var close = function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 350); };
        t.addEventListener('click', close);
        setTimeout(close, type === 'error' ? 7000 : 4500);
    }
    window.showToast = showToast;
    (window.__FLASHES__ || []).forEach(function (f, idx) {
        setTimeout(function () { showToast(f.type, f.message); }, 550 + idx * 150);
    });

    /* -------------------------------------------------------------
     * Animated count-up (GPA, totals, stats)
     * ------------------------------------------------------------- */
    function countUp(el) {
        var target = parseFloat(el.getAttribute('data-count'));
        var decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);
        if (isNaN(target)) return;
        if (reduceMotion) { el.textContent = target.toFixed(decimals); return; }
        var duration = 1100, start = null;
        function step(ts) {
            if (!start) start = ts;
            var p = Math.min((ts - start) / duration, 1);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = (target * eased).toFixed(decimals);
            if (p < 1) requestAnimationFrame(step); else el.textContent = target.toFixed(decimals);
        }
        el.textContent = (0).toFixed(decimals);
        requestAnimationFrame(step);
    }
    var counters = $$('[data-count]');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) { countUp(en.target); io.unobserve(en.target); }
            });
        }, { threshold: .3 });
        counters.forEach(function (c) { io.observe(c); });
    } else {
        counters.forEach(countUp);
    }

    /* Bar chart grow-in */
    $$('.bar-chart').forEach(function (ch) { setTimeout(function () { ch.classList.add('animate'); }, 400); });

    /* -------------------------------------------------------------
     * Accordion (Grade History)
     * ------------------------------------------------------------- */
    $$('.accordion-head').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var acc = btn.closest('.accordion');
            var open = acc.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) $$('[data-count]', acc).forEach(countUp);
        });
    });

    /* Open the term named in the URL (#term-ID), e.g. from the dashboard's degree path */
    if (location.hash && /^#term-\d+$/.test(location.hash)) {
        var target = document.getElementById(location.hash.slice(1));
        if (target && target.classList.contains('accordion')) {
            $$('.accordion.open').forEach(function (a) {
                a.classList.remove('open');
                var h = $('.accordion-head', a); if (h) h.setAttribute('aria-expanded', 'false');
            });
            target.classList.add('open');
            var head = $('.accordion-head', target); if (head) head.setAttribute('aria-expanded', 'true');
            setTimeout(function () { target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' }); }, 250);
        }
    }

    /* History filter (School Year + Semester) */
    var filters = $$('[data-history-filter]');
    if (filters.length) {
        var applyFilter = function () {
            var sy = $('#filterSy').value, sem = $('#filterSem').value, shown = 0;
            $$('.accordion[data-sy]').forEach(function (acc) {
                var ok = (!sy || acc.dataset.sy === sy) && (!sem || acc.dataset.sem === sem);
                acc.hidden = !ok;
                if (ok) shown++;
            });
            $$('.sy-heading').forEach(function (h) {
                h.hidden = !$$('.accordion[data-sy="' + h.dataset.sy + '"]').some(function (a) { return !a.hidden; });
            });
            var empty = $('#historyEmpty');
            if (empty) empty.hidden = shown > 0;
        };
        filters.forEach(function (f) { f.addEventListener('change', applyFilter); });
    }

    /* -------------------------------------------------------------
     * ID Number input mask: YYYY-NNNNN
     * ------------------------------------------------------------- */
    $$('[data-id-mask]').forEach(function (input) {
        var field = input.closest('.lg-field, .float-field') || input.parentElement;
        var bar = field ? $('[data-id-progress]', field) : null;
        var update = function () {
            var digits = input.value.replace(/\D/g, '').slice(0, 9);
            input.value = digits.length > 4 ? digits.slice(0, 4) + '-' + digits.slice(4) : digits;
            if (bar) {   // progress bar under the ID field (9 digits = complete)
                bar.style.width = (digits.length / 9 * 100) + '%';
                bar.classList.toggle('done', digits.length === 9);
            }
            var box = input.closest('.lg-input, .nl-input');
            if (box) box.classList.toggle('is-complete', digits.length === 9);
        };
        input.addEventListener('input', update);
        update();
    });

    /* Caps Lock hint on password fields */
    $$('[data-capslock]').forEach(function (input) {
        var wrap = input.closest('.lg-field, .float-field') || input.parentElement;
        var hint = wrap ? $('.lx-caps', wrap) : null;
        if (!hint) return;
        var check = function (ev) {
            if (ev.getModifierState) hint.hidden = !ev.getModifierState('CapsLock');
        };
        input.addEventListener('keydown', check);
        input.addEventListener('keyup', check);
        input.addEventListener('blur', function () { hint.hidden = true; });
    });

    /* Show / hide password */
    $$('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            if (btn.classList.contains('nl-eye')) {
                btn.classList.toggle('is-on', show);          // icons cross-fade in CSS
            } else {
                btn.innerHTML = show ? '<i class="fa-solid fa-eye-slash"></i>' : '<i class="fa-solid fa-eye"></i>';
            }
        });
    });

    function shake(el) {
        el.classList.remove('shake');
        void el.offsetWidth; // restart animation
        el.classList.add('shake');
        setTimeout(function () { el.classList.remove('shake'); }, 600);
    }

    /* -------------------------------------------------------------
     * Login form: client validation + spinner
     * ------------------------------------------------------------- */
    $$('form[data-loading-form]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            var id = $('[data-id-mask]', form);
            var card = form.closest('.login-card') || form;
            if (id && !/^\d{4}-\d{5}$/.test(id.value)) {
                ev.preventDefault();
                shake(card);
                id.focus();
                return;
            }
            var empty = $$('input[required]', form).some(function (i) { return !i.value.trim(); });
            if (empty) { ev.preventDefault(); shake(card); return; }
            var btn = $('button[type=submit]', form);
            if (btn) btn.classList.add('is-loading');
        });
    });

    /* Copy-to-clipboard chips (e.g. the student's ID number) */
    $$('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-copy');
            var done = function () {
                btn.classList.add('copied');
                showToast('success', 'ID Number copied: ' + text);
                setTimeout(function () { btn.classList.remove('copied'); }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done, function () { showToast('info', text); });
            } else {   // http:// on localhost/InfinityFree free subdomain without SSL
                var ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); done(); } catch (e) { showToast('info', text); }
                ta.remove();
            }
        });
    });

    /* -------------------------------------------------------------
     * Section dropdowns: PREFIX + year + A..Z (e.g. INF1A … INF1Z),
     * rebuilt whenever the course or the year level changes
     * ------------------------------------------------------------- */
    $$('select[data-section-select]').forEach(function (sel) {
        var form = sel.form;
        var courseSel = form ? $('[data-section-course]', form) : null;
        var yearSel = form ? $('[data-section-year]', form) : null;
        var original = sel.getAttribute('data-current') || '';
        function prefix() {
            if (sel.getAttribute('data-prefix')) return sel.getAttribute('data-prefix');
            var opt = courseSel && courseSel.selectedOptions[0];
            return opt ? (opt.getAttribute('data-prefix') || '') : '';
        }
        function rebuild() {
            var y = yearSel ? yearSel.value : '1', p = prefix() + y, keep = sel.value;
            var list = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('').map(function (l) { return p + l; });
            sel.innerHTML = '';
            list.forEach(function (s) {
                var o = document.createElement('option'); o.value = s; o.textContent = s;
                if (s === keep || (list.indexOf(keep) === -1 && s === original)) o.selected = true;
                sel.appendChild(o);
            });
            if (list.indexOf(sel.value) === -1) sel.selectedIndex = 0;
        }
        if (courseSel) courseSel.addEventListener('change', function () { keepLetter(); });
        if (yearSel) yearSel.addEventListener('change', function () { keepLetter(); });
        // keep the same letter when switching year/course (INF1C → INF2C)
        function keepLetter() {
            var letter = (sel.value || '').slice(-1);
            rebuild();
            var want = prefix() + (yearSel ? yearSel.value : '1') + letter;
            if ($('option[value="' + want + '"]', sel)) sel.value = want;
        }
    });

    /* -------------------------------------------------------------
     * Grade encoding – live search of enrolled students (ID or name).
     * Enter opens the student when exactly one row is left.
     * ------------------------------------------------------------- */
    $$('form[data-gx-search]').forEach(function (form) {
        var input = $('input[type=search]', form);
        var table = $('[data-gx-table]');
        var empty = $('[data-gx-empty]');
        if (!input || !table) return;
        var rows = $$('[data-gx-row]', table);
        function filter() {
            var q = input.value.trim().toLowerCase(), shown = [];
            rows.forEach(function (r) {
                var ok = !q || r.getAttribute('data-search').indexOf(q) !== -1;
                r.hidden = !ok;
                if (ok) shown.push(r);
            });
            if (empty) empty.hidden = shown.length > 0;
            table.closest('.table-wrap').hidden = shown.length === 0;
            return shown;
        }
        input.addEventListener('input', filter);
        form.addEventListener('submit', function (ev) {
            var shown = filter();
            var exact = shown.filter(function (r) { return r.getAttribute('data-search').split(' ')[0] === input.value.trim().toLowerCase(); });
            var pick = exact.length === 1 ? exact[0] : (shown.length === 1 ? shown[0] : null);
            if (pick) { ev.preventDefault(); window.location.href = pick.getAttribute('data-href'); }
            else if (shown.length > 1) { ev.preventDefault(); }       // stay and let them pick
        });
        rows.forEach(function (r) {
            r.addEventListener('dblclick', function () { window.location.href = r.getAttribute('data-href'); });
        });
        if (input.value) filter();
    });

    /* -------------------------------------------------------------
     * Login: "Remember me" keeps ONLY the ID number / username on this
     * device (never the password). Forgot-password help panel.
     * ------------------------------------------------------------- */
    $$('form[data-remember-form]').forEach(function (form) {
        var field = $('[data-remember]', form), box = $('[data-remember-box]', form);
        if (!field || !box) return;
        var key = 'dcs_remember_' + field.name;
        try {
            var saved = localStorage.getItem(key);
            if (saved && !field.value) {
                field.value = saved;
                field.dispatchEvent(new Event('input'));           // re-run the ID mask / progress bar
            }
            box.checked = !!saved;
            if (saved) { var pw = $('input[type=password]', form); if (pw) pw.focus(); }
        } catch (e) { /* storage blocked */ }
        form.addEventListener('submit', function () {
            try {
                if (box.checked && field.value.trim()) localStorage.setItem(key, field.value.trim());
                else localStorage.removeItem(key);
            } catch (e) { }
        });
    });
    $$('[data-forgot]').forEach(function (btn) {
        var panel = document.getElementById(btn.getAttribute('aria-controls'));
        if (!panel) return;
        btn.addEventListener('click', function () {
            var open = panel.hidden;
            panel.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    $$('.nl-submit').forEach(function (btn) {               // glow follows the pointer
        btn.addEventListener('pointermove', function (ev) {
            var r = btn.getBoundingClientRect();
            btn.style.setProperty('--mx', ((ev.clientX - r.left) / r.width * 100).toFixed(1) + '%');
        });
    });

    /* -------------------------------------------------------------
     * Login polish (glass card page)
     * ------------------------------------------------------------- */
    (function () {
        var card = $('.login-card');
        if (!card) return;
        var bg = $('[data-parallax]');
        var finePointer = window.matchMedia && window.matchMedia('(pointer: fine)').matches;

        // 1) Gentle 3D tilt of the card + opposite drift of the photo (desktop only)
        if (finePointer && !reduceMotion && card.hasAttribute('data-tilt')) {
            setTimeout(function () {              // after the entrance / shake animations
                card.classList.remove('shake');
                card.style.animation = 'none';
                if (bg) { bg.style.animation = 'none'; bg.classList.add('is-live'); }
                card.classList.add('is-live');
                var raf = null;
                window.addEventListener('pointermove', function (ev) {
                    if (raf) return;
                    raf = requestAnimationFrame(function () {
                        raf = null;
                        var x = ev.clientX / window.innerWidth - .5, y = ev.clientY / window.innerHeight - .5;
                        card.style.transform = 'perspective(1200px) rotateY(' + (x * 4).toFixed(2) + 'deg) rotateX(' + (-y * 4).toFixed(2) + 'deg)';
                        if (bg) bg.style.transform = 'scale(1.04) translate(' + (-x * 14).toFixed(1) + 'px,' + (-y * 10).toFixed(1) + 'px)';
                    });
                });
                document.addEventListener('pointerleave', function () {
                    card.style.transform = ''; if (bg) bg.style.transform = 'scale(1.04)';
                });
            }, 2700);
        }

        // 2) Live date and time (Philippine time) in the caption
        var clock = $('[data-clock]');
        if (clock && window.Intl) {
            var tick = function () {
                var d = new Date();
                var opt = { timeZone: 'Asia/Manila' };
                var day = d.toLocaleDateString('en-US', Object.assign({ weekday: 'short', month: 'short', day: 'numeric' }, opt));
                var time = d.toLocaleTimeString('en-US', Object.assign({ hour: 'numeric', minute: '2-digit' }, opt));
                clock.textContent = day + ' · ' + time;
                clock.setAttribute('datetime', d.toISOString());
            };
            tick(); setInterval(tick, 15000);
        }

        // 3) Start in the right field
        if (finePointer) {
            var idField = $('#id_number, #username', card), pw = $('#password', card);
            var target = idField && !idField.value ? idField : pw;
            if (target && !$('[data-lock]', card)) setTimeout(function () { target.focus({ preventScroll: true }); }, 1700);
        }

        // 4) "SIGNING IN…" on the button while the form is sent
        var form = $('form.login-form', card);
        if (form) form.addEventListener('submit', function (ev) {
            if (ev.defaultPrevented) return;
            var label = $('[data-busy-label]', form);
            if (label) label.textContent = label.getAttribute('data-busy-label');
        });

        // 5) Gentle hint when the ID is incomplete
        var idInput = $('[data-id-mask]', card), hint = $('[data-id-hint]', card);
        if (idInput && hint) {
            idInput.addEventListener('blur', function () {
                var n = idInput.value.replace(/\D/g, '').length;
                hint.hidden = !(n > 0 && n < 9);
            });
            idInput.addEventListener('input', function () {
                var n = idInput.value.replace(/\D/g, '').length;
                if (n === 0 || n === 9) hint.hidden = true;
            });
        }

        // 6) Lockout countdown: button unlocks by itself
        var lockBox = $('[data-lock]', card);
        if (lockBox) {
            var left = parseInt(lockBox.getAttribute('data-lock'), 10) || 0;
            var out = $('[data-lock-left]', lockBox);
            var btn = $('button[type=submit]', card);
            if (btn) { btn.disabled = true; btn.classList.add('is-locked'); }
            var timer = setInterval(function () {
                left--;
                if (left <= 0) {
                    clearInterval(timer);
                    lockBox.className = lockBox.classList.contains('nl-alert') ? 'nl-alert nl-alert-success' : 'alert alert-success';
                    lockBox.innerHTML = '<i class="fa-solid fa-circle-check"></i><span>You can try again now.</span>';
                    if (btn) { btn.disabled = false; btn.classList.remove('is-locked'); }
                    var f = $('#password', card); if (f) f.focus();
                    return;
                }
                if (out) out.textContent = Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2);
            }, 1000);
        }
    })();

    /* -------------------------------------------------------------
     * Admin dashboard: panels animate when they scroll into view;
     * function tiles get a spotlight that follows the cursor.
     * ------------------------------------------------------------- */
    (function () {
        var targets = $$('[data-ax-observe]');
        if (!targets.length) return;
        if (reduceMotion || !('IntersectionObserver' in window)) {
            targets.forEach(function (t) { t.classList.add('in-view'); });
        } else {
            var obs = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) { en.target.classList.add('in-view'); obs.unobserve(en.target); }
                });
            }, { threshold: .12, rootMargin: '0px 0px -40px 0px' });
            targets.forEach(function (t) { obs.observe(t); });
        }
        $$('.ax-modules a').forEach(function (a) {
            a.addEventListener('pointermove', function (ev) {
                var r = a.getBoundingClientRect();
                a.style.setProperty('--mx', (ev.clientX - r.left) + 'px');
                a.style.setProperty('--my', (ev.clientY - r.top) + 'px');
            });
        });
    })();

    /* Student change-password: live rules, strength bar and match check */
    $$('form[data-pw-form]').forEach(function (form) {
        var nw = $('[data-pw-new]', form), cf = $('[data-pw-confirm]', form);
        var bar = $('[data-pw-bar]', form), match = $('[data-pw-match]', form);
        var rules = { len: $('[data-rule=len]', form), mix: $('[data-rule=mix]', form), name: $('[data-rule=name]', form) };
        var last = rules.name ? rules.name.getAttribute('data-last') : '';
        function check() {
            var v = nw.value;
            var ok = {
                len: v.length >= 8,
                mix: /[A-Za-z]/.test(v) && /\d/.test(v),
                name: v !== '' && v.trim().toUpperCase() !== last
            };
            var score = (ok.len ? 1 : 0) + (ok.mix ? 1 : 0) + (ok.name ? 1 : 0) + (v.length >= 12 ? 1 : 0) + (/[^A-Za-z0-9]/.test(v) ? 1 : 0);
            Object.keys(rules).forEach(function (k) { if (rules[k]) rules[k].classList.toggle('ok', ok[k]); });
            if (bar) {
                bar.style.width = (v ? Math.max(12, score * 20) : 0) + '%';
                bar.style.background = score >= 4 ? '#13804f' : (score >= 3 ? '#E9A90C' : '#C8372D');
            }
            if (match) {
                match.hidden = !cf.value;
                var same = cf.value === v;
                match.textContent = same ? 'Passwords match.' : 'Passwords do not match yet.';
                match.className = 'sx-pw-match ' + (same ? 'ok' : 'bad');
            }
            return ok.len && ok.mix && ok.name && cf.value === v;
        }
        nw.addEventListener('input', check);
        cf.addEventListener('input', check);
        form.addEventListener('submit', function (ev) {
            if (!check()) { ev.preventDefault(); shake(form.closest('.sx-pw-card') || form); }
        });
    });

    /* Confirmation before destructive actions */
    $$('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.confirm(form.getAttribute('data-confirm'))) ev.preventDefault();
        });
    });

    /* Auto-submit filter forms when a select changes */
    $$('form[data-autosubmit]').forEach(function (form) {
        $$('select', form).forEach(function (sel) {
            sel.addEventListener('change', function () {
                // Changing an earlier selector resets the dependent ones (grade encoding)
                var order = ['sy', 'sem', 'course', 'section', 'subject'];
                var idx = order.indexOf(sel.name);
                if (idx > -1) {
                    order.slice(idx + 1).forEach(function (n) {
                        var dep = form.elements[n];
                        if (dep && (n === 'section' || n === 'subject')) dep.value = '';
                    });
                }
                form.submit();
            });
        });
    });

    /* -------------------------------------------------------------
     * Grade inputs: only 1.0 – 5.0, max one decimal.
     * Bad keystrokes (e.g. 5.1, 6, 0.9, 1.25) are blocked instantly
     * with a red shake + tooltip. The server re-validates everything.
     * ------------------------------------------------------------- */
    var PARTIAL = /^$|^[1-4](\.\d?)?$|^5(\.0?)?$/;   // allowed while typing
    var FINAL   = /^$|^[1-4](\.\d)?$|^5(\.0)?$/;     // allowed when done

    function reason(v) {
        if (/[^0-9.]/.test(v)) return 'Numbers only (1.0 – 5.0)';
        if ((v.match(/\./g) || []).length > 1) return 'Only one decimal point';
        if (/\.\d{2,}/.test(v)) return 'Only 1 decimal place (e.g. 1.5)';
        var n = parseFloat(v);
        if (!isNaN(n) && n > 5) return 'Maximum grade is 5.0';
        if (/^0/.test(v) || (!isNaN(n) && n < 1)) return 'Minimum grade is 1.0';
        return 'Grade must be 1.0 – 5.0';
    }

    function tip(input, msg) {
        var wrap = input.parentElement;
        var old = $('.grade-tip', wrap);
        if (old) old.remove();
        var t = document.createElement('span');
        t.className = 'grade-tip';
        t.textContent = msg;
        wrap.appendChild(t);
        clearTimeout(input._tipTimer);
        input._tipTimer = setTimeout(function () { t.remove(); }, 1800);
        input.classList.add('is-invalid');
        shake(input);
        setTimeout(function () { if (FINAL.test(input.value)) input.classList.remove('is-invalid'); }, 900);
    }

    $$('[data-grade-input]').forEach(function (input) {
        input._last = input.value;

        input.addEventListener('beforeinput', function (ev) {
            if (!ev.inputType || ev.inputType.indexOf('delete') === 0) return; // deletions are always fine
            var data = ev.data;
            if (data == null && ev.dataTransfer) data = ev.dataTransfer.getData('text');
            if (data == null) return;
            var s = input.selectionStart, e = input.selectionEnd;
            if (s == null) { s = e = input.value.length; }
            var candidate = input.value.slice(0, s) + data.trim() + input.value.slice(e);
            if (!PARTIAL.test(candidate)) {
                ev.preventDefault();
                tip(input, reason(candidate));
            }
        });

        // Safety net (autofill, old browsers without beforeinput)
        input.addEventListener('input', function () {
            if (!PARTIAL.test(input.value)) {
                var bad = input.value;
                input.value = input._last;
                tip(input, reason(bad));
            } else {
                input._last = input.value;
                if (FINAL.test(input.value)) input.classList.remove('is-invalid');
            }
        });

        // Normalise on blur: "2" → "2.0", "3." → "3.0"
        input.addEventListener('blur', function () {
            var v = input.value.trim();
            if (/^[1-5]\.?$/.test(v)) v = v.replace('.', '') + '.0';
            input.value = v;
            input._last = v;
            input.classList.toggle('is-invalid', !FINAL.test(v));
        });
    });

    /* -------------------------------------------------------------
     * Gradebook (admin grade encoding, all subjects of a class)
     * ------------------------------------------------------------- */
    $$('table[data-gb]').forEach(function (table) {
        // Show / hide the GCompl (completion grade) boxes
        var gcToggle = $('[data-gb-gcompl]');
        if (gcToggle) gcToggle.addEventListener('change', function () { table.classList.toggle('show-gc', gcToggle.checked); });

        // Colour a cell: amber for 3.1–4.9, red for 5.0
        function paint(input) {
            var td = input.closest('td');
            var v = input.value.trim(), n = parseFloat(v);
            var ok = FINAL.test(v) && v !== '';
            td.classList.toggle('gb-fail', ok && n >= 5);
            td.classList.toggle('gb-cond', ok && n > 3 && n < 5);
        }

        // Live GPA per student (same rule as the server: average of posted grades,
        // completion grade replaces the grade, rounded half-up to 2 decimals)
        function gpa(row) {
            var sum = 0, count = 0;
            $$('td.gb-cell', row).forEach(function (td) {
                // a saved completion grade (data-gcompl) replaces the grade, like on the server
                var g = $('[data-gb-grade]', td);
                var gv = g ? g.value.trim() : '', cv = g ? (g.getAttribute('data-gcompl') || '') : '';
                var use = (cv !== '' && FINAL.test(cv)) ? cv : ((gv !== '' && FINAL.test(gv)) ? gv : '');
                if (use !== '') { sum += Math.round(parseFloat(use) * 10); count++; }
            });
            var out = $('[data-gb-gpa]', row);
            if (!out) return;
            if (!count) { out.textContent = '—'; return; }
            var hundredths = Math.floor((sum * 20 + count) / (2 * count));
            out.textContent = (hundredths / 100).toFixed(2);
        }

        $$('input[data-grade-input]', table).forEach(function (input) {
            if (input.hasAttribute('data-gb-grade')) paint(input);
            input.addEventListener('input', function () {
                if (input.hasAttribute('data-gb-grade')) paint(input);
                gpa(input.closest('tr'));
            });
            input.addEventListener('blur', function () {
                if (input.hasAttribute('data-gb-grade')) paint(input);
                gpa(input.closest('tr'));
            });
        });

        // Enter → next student, same subject (Shift+Enter → previous)
        table.addEventListener('keydown', function (ev) {
            var t = ev.target;
            if (ev.key !== 'Enter' || !t.matches('[data-gb-grade]')) return;
            ev.preventDefault();
            // nearest student below (or above) who is enrolled in this subject
            var col = t.getAttribute('data-col'), cur = parseInt(t.getAttribute('data-row'), 10);
            var same = $$('[data-gb-grade][data-col="' + col + '"]', table).filter(function (i) {
                var r = parseInt(i.getAttribute('data-row'), 10);
                return ev.shiftKey ? r < cur : r > cur;
            });
            var next = ev.shiftKey ? same[same.length - 1] : same[0];
            if (next) { next.focus(); next.select(); }
            else if (!ev.shiftKey) {
                var save = $('button[type=submit]', table.closest('form'));
                if (save) save.focus();
            }
        });

        // Highlighted column (from the dashboard's "Missing grades" list): jump to its first blank grade
        var focusCol = table.getAttribute('data-focus-col');
        if (focusCol) {
            var first = $$('[data-gb-grade][data-col="' + focusCol + '"]', table).filter(function (i) { return !i.value; })[0]
                     || $('[data-gb-grade][data-col="' + focusCol + '"]', table);
            if (first) setTimeout(function () {
                first.scrollIntoView({ block: 'center', inline: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
                first.focus({ preventScroll: true });
            }, 400);
        }
    });

    $$('form[data-grade-form]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            var bad = $$('[data-grade-input]', form).filter(function (i) {
                i.dispatchEvent(new Event('blur'));
                return !FINAL.test(i.value.trim());
            });
            if (bad.length) {
                ev.preventDefault();
                bad.forEach(function (i) { tip(i, reason(i.value)); });
                bad[0].focus();
                showToast('error', 'Please fix the highlighted grades (1.0 – 5.0, one decimal).');
                return;
            }
            var btn = $('button[type=submit]', form);
            if (btn) btn.classList.add('is-loading');
        });
    });

    /* -------------------------------------------------------------
     * Idle sign-out warning. The server signs you out after
     * SESSION_TIMEOUT_MINUTES without a request; one minute before that,
     * offer "Stay signed in" (pings keepalive.php to reset the timer).
     * ------------------------------------------------------------- */
    (function () {
        var cfg = window.__SESSION__;
        if (!cfg || !cfg.timeout) return;
        var warnAt = Math.max(30, cfg.timeout - 60) * 1000, endAt = cfg.timeout * 1000;
        var warnTimer, endTimer, box;

        function hide() { if (box) { box.remove(); box = null; } }
        function schedule() {
            clearTimeout(warnTimer); clearTimeout(endTimer); hide();
            warnTimer = setTimeout(warn, warnAt);
            endTimer = setTimeout(function () { window.location.reload(); }, endAt + 1500); // shows the sign-in page + message
        }
        function warn() {
            var stack = $('#toastStack');
            if (!stack) return;
            box = document.createElement('div');
            box.className = 'toast warning idle-toast';
            box.setAttribute('role', 'alertdialog');
            box.innerHTML = '<i class="fa-solid fa-hourglass-half"></i><span>You will be signed out in 1 minute because of inactivity.</span>';
            var btn = document.createElement('button');
            btn.type = 'button'; btn.className = 'btn btn-primary btn-sm'; btn.textContent = 'Stay signed in';
            btn.addEventListener('click', function () {
                fetch(cfg.ping, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d && d.signedIn) { schedule(); showToast('success', 'You are still signed in.'); }
                        else { window.location.reload(); }
                    })
                    .catch(function () { window.location.reload(); });
            });
            box.appendChild(btn);
            stack.appendChild(box);
            btn.focus();
        }
        schedule();
    })();

    /* -------------------------------------------------------------
     * Smooth page transitions for internal links
     * ------------------------------------------------------------- */
    if (!reduceMotion) {
        document.addEventListener('click', function (ev) {
            var a = ev.target.closest && ev.target.closest('a[href]');
            if (!a || a.target === '_blank' || a.hasAttribute('download') || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
            var href = a.getAttribute('href');
            if (!href || href.charAt(0) === '#' || /^(https?:)?\/\//i.test(href) || /^mailto:/i.test(href)) return;
            if (!$('.page-transition')) return;
            ev.preventDefault();
            document.body.classList.add('leaving');
            setTimeout(function () { window.location.href = a.href; }, 160);
        });
        // Back/forward cache: remove the fade state
        window.addEventListener('pageshow', function () { document.body.classList.remove('leaving'); });
    }
})();