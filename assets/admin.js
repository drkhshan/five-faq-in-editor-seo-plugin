(() => {
    'use strict';
    const $ = (root, selector) => root.querySelector(selector);
    const fa = new Intl.NumberFormat('fa-IR');
    const asText = (value) => typeof value === 'string' ? value : '';
    const questionKey = (value) => value.normalize('NFC').toLowerCase()
        .replace(/[يى]/gu, 'ی').replace(/ك/gu, 'ک').replace(/[\p{P}\p{M}]/gu, '')
        .replace(/[\s\p{Z}\u200b-\u200d\ufeff]+/gu, ' ').trim();
    const chars = (value) => Array.from(value).length;
    const readRows = (value) => Array.isArray(value) ? value.filter((row) => row && typeof row === 'object')
        .map((row) => ({question: asText(row.question), answer: asText(row.answer)})) : [];
    const answerText = (html) => html.replace(/<[^>]*>/gu, '').replace(/&nbsp;|&#160;/gi, '').trim();
    const actionButton = (node) => node.closest('[data-ff-action]');

    async function request(action, fields) {
        const body = new URLSearchParams({action, nonce: fiveFaqAdmin.nonce, ...fields});
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 62000);
        try {
            const reply = await fetch(fiveFaqAdmin.ajax, {method: 'POST', body, credentials: 'same-origin', signal: controller.signal});
            const result = await reply.json().catch(() => null);
            if (!reply.ok || !result?.success) throw new Error(result?.data?.message || 'درخواست انجام نشد. دوباره تلاش کنید.');
            return result.data || {};
        } catch (error) {
            if (error.name === 'AbortError') throw new Error('زمان انتظار سرویس تمام شد. دوباره تلاش کنید.');
            if (error instanceof TypeError) throw new Error('ارتباط با وردپرس برقرار نشد.');
            throw error;
        } finally { clearTimeout(timer); }
    }

    function csvRows(text) {
        const first = text.split(/\r?\n/, 1)[0];
        const sep = first.includes('\t') ? '\t' : first.includes(',') ? ',' : first.includes(';') ? ';' : ',';
        const records = [];
        let row = [], field = '', quoted = false;
        for (let i = 0; i < text.length; i++) {
            const ch = text[i];
            if (quoted) {
                if (ch !== '"') field += ch;
                else if (text[i + 1] === '"') { field += '"'; i++; }
                else quoted = false;
            } else if (ch === '"' && !field) quoted = true;
            else if (ch === sep) { row.push(field); field = ''; }
            else if (ch === '\n' || ch === '\r') {
                row.push(field); records.push(row); row = []; field = '';
                if (ch === '\r' && text[i + 1] === '\n') i++;
            } else field += ch;
        }
        if (quoted) throw new Error('نقل‌قول یکی از سلول‌های CSV بسته نشده است.');
        if (field || row.length) { row.push(field); records.push(row); }
        const header = (records.shift() || []).map((part) => part.trim().toLowerCase());
        const q = header.findIndex((part) => ['question', 'سؤال', 'سوال', 'پرسش'].includes(part));
        const a = header.findIndex((part) => ['answer', 'جواب', 'پاسخ'].includes(part));
        if (q < 0 || a < 0) throw new Error('فایل CSV باید سربرگ question و answer داشته باشد.');
        return records.map((record) => ({question: record[q] || '', answer: record[a] || ''}));
    }

    function editor(root) {
        const payload = $(root, '[data-ff-payload]');
        const list = $(root, '[data-ff-list]');
        const empty = $(root, '[data-ff-empty]');
        const search = $(root, '[data-ff-search]');
        const message = $(root, '[data-ff-message]');
        const file = $(root, '[data-ff-file]');
        const {kind, id} = root.dataset;
        let original = [];
        try { original = readRows(JSON.parse(payload.value)); } catch (_) { /* Server rejects invalid payloads. */ }
        let drag = null;
        const rowTemplate = document.createElement('template');
        rowTemplate.innerHTML = `<article class="ff-row" data-ff-row>
            <div class="ff-row-head"><span class="ff-row-title"><button type="button" class="ff-handle" aria-label="دستگیرهٔ جابه‌جایی" draggable="true" title="برای جابه‌جایی بکشید">⠿</button><strong data-ff-index></strong><span class="ff-row-state" data-ff-state></span></span>
            <span class="ff-row-actions"><button type="button" class="button" data-ff-action="up" aria-label="انتقال سؤال به بالا">↑</button><button type="button" class="button" data-ff-action="down" aria-label="انتقال سؤال به پایین">↓</button><button type="button" class="button ff-remove" data-ff-action="remove">حذف</button></span></div>
            <label class="ff-label">سؤال <small data-ff-q-count></small><input type="text" data-ff-q dir="auto"></label>
            <div class="ff-rich" role="group" aria-label="قالب‌بندی پاسخ">
                <button type="button" class="button" data-ff-action="bold">پررنگ</button><button type="button" class="button" data-ff-action="italic">مورب</button><button type="button" class="button" data-ff-action="link">پیوند</button><button type="button" class="button" data-ff-action="bullets">فهرست</button>
            </div>
            <label class="ff-label">پاسخ <small data-ff-a-count></small><textarea rows="3" data-ff-a dir="auto" placeholder="پاسخ را بنویسید…"></textarea></label>
        </article>`;
        const say = (text, error = false) => { message.textContent = text; message.hidden = !text; message.classList.toggle('ff-error', error); };
        const rows = () => Array.from(list.children);
        const values = (row) => ({question: $(row, '[data-ff-q]').value, answer: $(row, '[data-ff-a]').value});
        const all = () => rows().map(values);

        function sync() {
            const nodes = rows();
            const term = questionKey(search.value);
            const seen = new Set();
            const complete = new Set();
            let displayed = 0;
            const data = nodes.map((node, index) => {
                const row = values(node);
                const key = questionKey(row.question);
                const ready = !!key && !!answerText(row.answer);
                const duplicate = !!key && seen.has(key);
                if (key) seen.add(key);
                if (ready) complete.add(key);
                node.classList.toggle('ff-duplicate', duplicate);
                $(node, '[data-ff-state]').textContent = duplicate ? 'تکراری · فقط یک نسخه ذخیره می‌شود' : (ready ? 'آماده' : 'ناقص');
                $(node, '[data-ff-index]').textContent = 'سؤال ' + fa.format(index + 1);
                $(node, '[data-ff-q-count]').textContent = fa.format(chars(row.question)) + ' نویسه';
                $(node, '[data-ff-a-count]').textContent = fa.format(chars(answerText(row.answer))) + ' نویسه';
                $(node, '[data-ff-action="up"]').disabled = index === 0 || !!term;
                $(node, '[data-ff-action="down"]').disabled = index === nodes.length - 1 || !!term;
                $(node, '.ff-handle').draggable = !term;
                node.hidden = !!term && !questionKey(row.question + ' ' + answerText(row.answer)).includes(term);
                if (!node.hidden) displayed++;
                return row;
            });
            payload.value = JSON.stringify(data);
            $(root, '[data-ff-count]').textContent = fa.format(complete.size) + ' سؤال آماده';
            empty.hidden = displayed > 0;
            empty.textContent = nodes.length ? 'موردی با این عبارت پیدا نشد.' : 'هنوز سؤالی اضافه نشده است.';
        }

        function build(row) {
            const node = rowTemplate.content.firstElementChild.cloneNode(true);
            $(node, '[data-ff-q]').value = row.question;
            $(node, '[data-ff-a]').value = row.answer;
            return node;
        }

        function append(incoming) {
            const current = new Map();
            rows().forEach((node) => {
                const value = values(node);
                const key = questionKey(value.question);
                if (key && (!current.has(key) || answerText(value.answer))) current.set(key, node);
            });
            let added = 0, skipped = 0;
            const fragment = document.createDocumentFragment();
            readRows(incoming).forEach((row) => {
                const key = questionKey(row.question);
                const prior = current.get(key);
                if (prior && answerText(row.answer) && !answerText(values(prior).answer)) {
                    $(prior, '[data-ff-a]').value = row.answer;
                    added++;
                    return;
                }
                if (prior || (!row.question.trim() && !row.answer.trim())) { skipped++; return; }
                const node = build(row);
                fragment.append(node);
                if (key) current.set(key, node);
                added++;
            });
            list.append(fragment);
            search.value = '';
            sync();
            say(added ? `${fa.format(added)} ردیف افزوده یا تکمیل شد.${skipped ? ' موارد تکراری یا خالی رد شدند.' : ''} برای اعمال، صفحه را ذخیره کنید.` : 'سؤال تازه‌ای برای افزودن پیدا نشد.');
        }

        function format(name, node) {
            const area = $(node, '[data-ff-a]');
            const start = area.selectionStart, end = area.selectionEnd;
            const selection = area.value.slice(start, end);
            const escape = (value) => value.replace(/[&<>"']/gu, (char) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[char]);
            const text = escape(selection);
            let insert = '';
            if (name === 'bold') insert = `<strong>${text || 'متن برجسته'}</strong>`;
            if (name === 'italic') insert = `<em>${text || 'متن مورب'}</em>`;
            if (name === 'bullets') insert = '<ul>\n' + (selection || 'مورد اول\nمورد دوم').split(/\r?\n/u).map((item) => `<li>${escape(item)}</li>`).join('\n') + '\n</ul>';
            if (name === 'link') {
                const href = window.prompt('نشانی پیوند (https:// یا پیوند داخلی /...)');
                if (!href) return;
                if (!/^(?:https?:\/\/\S+|\/(?!\/)\S*|#\S+)$/iu.test(href.trim())) { say('نشانی پیوند معتبر نیست.', true); return; }
                insert = `<a href="${escape(href.trim())}">${text || 'متن پیوند'}</a>`;
            }
            if (insert) { area.setRangeText(insert, start, end, 'select'); area.focus(); sync(); }
        }

        root.addEventListener('input', (event) => {
            if (event.target.matches('[data-ff-q], [data-ff-a], [data-ff-search]')) sync();
        });
        root.addEventListener('change', (event) => {
            if (event.target.matches('[data-ff-q], [data-ff-a]')) sync();
        });
        root.addEventListener('click', async (event) => {
            const button = actionButton(event.target);
            if (!button) return;
            const action = button.dataset.ffAction;
            const row = button.closest('[data-ff-row]');
            if (action === 'add') {
                search.value = '';
                const node = build({question: '', answer: ''});
                list.append(node); sync(); $(node, '[data-ff-q]').focus(); return;
            }
            if (action === 'remove') {
                const value = values(row);
                if ((value.question.trim() || value.answer.trim()) && !window.confirm('این ردیف از فهرست حذف شود؟')) return;
                const next = row.nextElementSibling || row.previousElementSibling;
                row.remove(); sync(); (next ? $(next, '[data-ff-q]') : $(root, '[data-ff-action="add"]')).focus(); return;
            }
            if (action === 'up' || action === 'down') {
                const adjacent = action === 'up' ? row.previousElementSibling : row.nextElementSibling;
                if (adjacent) { action === 'up' ? adjacent.before(row) : adjacent.after(row); sync(); (button.disabled ? $(row, '[data-ff-q]') : button).focus(); }
                return;
            }
            if (['bold', 'italic', 'bullets', 'link'].includes(action)) { format(action, row); return; }
            if (action === 'import') { file.click(); return; }
            if (action === 'export') {
                const href = URL.createObjectURL(new Blob([JSON.stringify({format: 'five-faq', version: 1, rows: all()}, null, 2)], {type: 'application/json'}));
                const link = document.createElement('a'); link.href = href; link.download = `five-faq-${kind}-${id}.json`; link.click(); setTimeout(() => URL.revokeObjectURL(href), 1000); return;
            }
            const library = $(root, '[data-ff-library]');
            button.disabled = true; say('در حال انجام…');
            try {
                if (action === 'copy') {
                    const source = $(root, '[data-ff-copy-id]').value;
                    if (!Number.isInteger(Number(source)) || Number(source) < 1) throw new Error('شناسهٔ منبع را وارد کنید.');
                    append((await request('five_faq_copy', {kind: $(root, '[data-ff-copy-kind]').value, id: source})).rows);
                } else if (action === 'library-load') {
                    if (!library.value) throw new Error('ابتدا یک الگو انتخاب کنید.');
                    append((await request('five_faq_library', {mode: 'load', key: library.value, kind, entity: id})).rows);
                } else if (action === 'library-save') {
                    const field = $(root, '[data-ff-template-name]');
                    if (!field.value.trim()) throw new Error('یک نام برای الگو وارد کنید.');
                    const result = await request('five_faq_library', {mode: 'save', name: field.value, rows: JSON.stringify(all())});
                    library.add(new Option(result.name, result.key, false, true)); field.value = '';
                    say('الگو در کتابخانه ذخیره شد.');
                } else if (action === 'generate') {
                    const consent = $(root, '[data-ff-consent]');
                    if (consent && !consent.checked) throw new Error('اجازهٔ ارسال محتوا را تأیید کنید.');
                    const count = Number($(root, '[data-ff-ai-count]').value);
                    if (!Number.isInteger(count) || count < 1 || count > 20) throw new Error('تعداد پیشنهاد باید بین ۱ تا ۲۰ باشد.');
                    append((await request('five_faq_generate', {kind, id, count, consent: consent?.checked ? '1' : '0', rows: JSON.stringify(all())})).rows);
                }
            } catch (error) { say(error.message, true); }
            finally { button.disabled = false; }
        });
        file.addEventListener('change', async () => {
            const current = file.files[0];
            if (!current) return;
            try {
                if (current.size > 5 * 1024 * 1024) throw new Error('حجم فایل باید کمتر از ۵ مگابایت باشد.');
                const text = (await current.text()).replace(/^\uFEFF/u, '');
                if (/\.csv$/iu.test(current.name)) append(csvRows(text));
                else {
                    let data;
                    try { data = JSON.parse(text); } catch (_) { throw new Error('فایل JSON معتبر نیست.'); }
                    const imported = Array.isArray(data) ? data : data?.rows ?? data?.faqs;
                    if (!Array.isArray(imported)) throw new Error('فایل JSON باید آرایهٔ سؤال‌ها یا فیلد rows داشته باشد.');
                    append(imported);
                }
            } catch (error) { say(error.message, true); }
            finally { file.value = ''; }
        });
        list.addEventListener('dragstart', (event) => {
            if (!event.target.closest('.ff-handle') || search.value.trim()) { event.preventDefault(); return; }
            drag = event.target.closest('[data-ff-row]');
            drag.classList.add('ff-dragging'); event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', 'five-faq-row');
        });
        const clearDrag = () => { list.querySelectorAll('.ff-before, .ff-after, .ff-dragging').forEach((node) => node.classList.remove('ff-before', 'ff-after', 'ff-dragging')); drag = null; };
        list.addEventListener('dragover', (event) => {
            const target = event.target.closest('[data-ff-row]');
            if (!drag || !target || target === drag) return;
            event.preventDefault(); event.dataTransfer.dropEffect = 'move';
            list.querySelectorAll('.ff-before, .ff-after').forEach((node) => node.classList.remove('ff-before', 'ff-after'));
            const box = target.getBoundingClientRect(); target.classList.add(event.clientY < box.top + box.height / 2 ? 'ff-before' : 'ff-after');
        });
        list.addEventListener('drop', (event) => {
            const target = event.target.closest('[data-ff-row]');
            if (!drag || !target || target === drag) return;
            event.preventDefault();
            const box = target.getBoundingClientRect(); event.clientY < box.top + box.height / 2 ? target.before(drag) : target.after(drag);
            clearDrag(); sync();
        });
        list.addEventListener('dragend', clearDrag);
        original.forEach((row) => list.append(build(row)));
        sync();
        $(root, '.ff-editor-ui').hidden = false;

        // Core uses an AJAX form and clears the editable fields when a term is created.
        if (kind === 'term' && !Number(id) && window.jQuery) {
            window.jQuery(document).ajaxComplete((_, xhr, options) => {
                if (typeof options.data !== 'string' || new URLSearchParams(options.data).get('action') !== 'add-tag') return;
                const xml = xhr.responseXML;
                if (!xml?.querySelector('taxonomy, term') || xml.querySelector('wp_error')) return;
                list.replaceChildren(); search.value = ''; say('');
                root.querySelectorAll('select[name^="five_faq_"]').forEach((field) => { field.selectedIndex = Array.from(field.options).findIndex((option) => option.defaultSelected); if (field.selectedIndex < 0) field.selectedIndex = 0; });
                $(root, '[name="five_faq_title"]').value = '';
                sync();
            });
        }
    }

    function settings(form) {
        const provider = $(form, '[data-ff-provider]');
        const changeProvider = () => form.querySelectorAll('[data-ff-provider-panel]').forEach((panel) => { panel.hidden = panel.dataset.ffProviderPanel !== provider.value; });
        const preview = $(form, '[data-ff-preview]');
        const get = (name) => $(form, '[data-ff-preview-' + name + ']').value;
        function paint() {
            const style = get('style'), simple = style === 'simple';
            const section = document.createElement('section'); section.className = 'ff-faq ff-faq--' + style;
            section.style.setProperty('--ff-faq-radius', Math.max(0, Math.min(30, Number(get('radius')))) + 'px');
            section.style.setProperty('--ff-faq-gap', Math.max(0, Math.min(40, Number(get('gap')))) + 'px');
            if (/^#(?:[\da-f]{3}|[\da-f]{6})$/i.test(get('accent'))) section.style.setProperty('--ff-faq-accent', get('accent'));
            const title = document.createElement('h2'); title.className = 'ff-faq__title'; title.textContent = get('title') || 'پرسش‌های متداول';
            const list = document.createElement('div'); list.className = 'ff-faq__items';
            ['چطور می‌توانم پرسش تازه‌ای اضافه کنم؟', 'آیا این طرح در موبایل هم کار می‌کند؟'].forEach((question, index) => {
                const item = document.createElement(simple ? 'div' : 'details'); item.className = 'ff-faq__item';
                if (!simple) item.open = index === 0 && get('first') === '1';
                const heading = document.createElement(simple ? 'h3' : 'summary'); heading.className = 'ff-faq__question';
                const text = document.createElement('span'); text.textContent = question; heading.append(text);
                if (!simple) { const icon = document.createElement('span'); icon.className = 'ff-faq__toggle'; icon.setAttribute('aria-hidden', 'true'); heading.append(icon); }
                const answer = document.createElement('p'); answer.className = 'ff-faq__answer'; answer.textContent = index ? 'بله. چیدمان با عرض فضای در دسترس سازگار می‌شود.' : 'در صفحهٔ ویرایش، روی «افزودن سؤال جدید» کلیک کنید.';
                item.append(heading, answer); list.append(item);
            });
            section.append(title, list); preview.replaceChildren(section);
        }
        provider.addEventListener('change', changeProvider);
        form.addEventListener('input', (event) => { if (event.target.matches('[data-ff-preview-style], [data-ff-preview-title], [data-ff-preview-first], [data-ff-preview-accent], [data-ff-preview-radius], [data-ff-preview-gap]')) paint(); });
        changeProvider(); paint();
    }

    document.querySelectorAll('[data-ff-editor]').forEach(editor);
    document.querySelectorAll('[data-ff-settings]').forEach(settings);
    document.querySelectorAll('[data-ff-manage-library]').forEach((panel) => panel.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-ff-delete-template]');
        if (!button || !window.confirm('این الگو از کتابخانه حذف شود؟')) return;
        const message = $(panel, '[data-ff-library-message]'); button.disabled = true;
        try { await request('five_faq_library', {mode: 'delete', key: button.dataset.ffDeleteTemplate}); button.closest('li').remove(); message.textContent = 'الگو حذف شد.'; }
        catch (error) { button.disabled = false; message.textContent = error.message; }
    }));
})();
