(() => {
    'use strict';

    const statuses = {pending: 'Pending', in_progress: 'Berjalan', ready_for_review: 'Siap ditinjau', completed: 'Disetujui / selesai', cancelled: 'Dibatalkan'};
    const delivery = {open: 'Belum selesai', overdue: 'Lewat deadline', done_on_time: 'Tepat waktu', done_late: 'Terlambat', unknown: 'Tidak diketahui', cancelled: 'Dibatalkan'};
    const taskStatuses = {todo: 'To Do', in_progress: 'In Progress', done: 'Done'};
    let panel, body, editor, metadata, scope, controller, refreshTimer;
    let revision = 0;
    let includeArchived = false;
    const canCreate = () => ['atl', 'manager_it', 'developer', 'tl'].includes(currentRole);
    const el = (tag, text, className) => {
        const item = document.createElement(tag);
        if (text !== undefined && text !== null) item.textContent = String(text);
        if (className) item.className = className;
        return item;
    };
    const value = text => text === null || text === undefined || text === '' ? 'Tidak diketahui' : typeof text === 'object' ? JSON.stringify(text) : String(text);
    const timestamp = text => text ? formatTaskTimestamp(text) : 'Tidak diketahui';
    const percent = number => typeof number === 'number' && Number.isFinite(number) ? `${Math.round(number * 10) / 10}%` : 'N/A';
    const button = (text, action) => {
        const item = el('button', text, 'ms-button');
        item.type = 'button';
        item.addEventListener('click', action);
        return item;
    };

    async function request(path, {method = 'GET', data, signal} = {}) {
        const response = await fetch(`${itflowData.workspace === 'finance' ? '/finance' : ''}/board/api${path}`, {
            method, signal, credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
            body: data === undefined ? undefined : JSON.stringify(data),
        });
        if (response.status === 204) return {};
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Milestone tidak dapat dimuat atau disimpan.');
        if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Sesi berakhir atau respons tidak valid. Muat ulang halaman.');
        return result;
    }

    function field(container, name, label, type = 'text', options) {
        const wrapper = el('label', null, 'ms-field');
        wrapper.append(el('span', label));
        const input = el(options ? 'select' : type === 'textarea' ? 'textarea' : 'input');
        input.name = name;
        if (options) Object.entries(options).forEach(([key, text]) => input.append(new Option(text, key)));
        else if (type === 'textarea') input.rows = 2;
        else input.type = type;
        wrapper.append(input);
        container.append(wrapper);
        return input;
    }

    function detail(container, label, text) {
        const item = el('div');
        item.append(el('dt', label), el('dd', value(text)));
        container.append(item);
    }

    function localDatetime(text) {
        if (!text) return '';
        const raw = String(text).replace(' ', 'T');
        const date = new Date(/(?:Z|[+-]\d{2}:?\d{2})$/i.test(raw) ? raw : `${raw}Z`);
        if (!Number.isFinite(date.getTime())) return '';
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}T${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    }

    async function write(form, error, path, method, data, version) {
        if (form.dataset.busy) return;
        form.dataset.busy = '1';
        const controls = Array.from(form.elements).map(input => ({input, disabled: input.disabled}));
        controls.forEach(({input}) => { input.disabled = true; });
        error.textContent = '';
        try {
            await request(path, {method, data});
            window.dispatchEvent(new CustomEvent('milestones:changed'));
            if (version === revision) await loadScope();
            if (typeof showToast === 'function') showToast('Milestone berhasil diperbarui.', 'success');
        } catch (failure) {
            if (version === revision) error.textContent = failure.message;
        } finally {
            delete form.dataset.busy;
            controls.forEach(({input, disabled}) => { input.disabled = disabled; });
        }
    }

    function actionForm(milestone, action) {
        editor.replaceChildren();
        const version = revision;
        const form = el('form', null, 'ms-editor');
        const archive = action === 'archive';
        const reopen = action === 'reopen';
        form.append(el('h4', `${archive ? 'Arsipkan' : reopen ? 'Buka kembali' : 'Setujui'}: ${milestone.name}`));
        form.append(el('p', archive ? 'Arsip mempertahankan data dan riwayat; bukan penghapusan permanen.' : reopen ? 'Persetujuan dan pencapaian saat ini akan dibuka kembali. Riwayat tetap disimpan.' : 'Persetujuan dicatat sekarang, terpisah dari tanggal pencapaian aktual.', 'ms-muted'));
        let status;
        if (reopen) status = field(form, 'status', 'Status setelah dibuka', 'text', {pending: statuses.pending, in_progress: statuses.in_progress});
        let reason;
        if (archive || reopen) {
            reason = field(form, 'change_reason', 'Alasan (wajib)', 'textarea');
            reason.required = true;
        }
        const error = el('p', '', 'ms-error');
        error.setAttribute('role', 'alert');
        const submit = el('button', archive ? 'Arsipkan milestone' : reopen ? 'Buka kembali' : 'Konfirmasi persetujuan', 'ms-button ms-primary');
        submit.type = 'submit';
        form.append(error, submit, button('Batal', () => editor.replaceChildren()));
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            if (reason && !reason.value.trim()) { error.textContent = 'Alasan tidak boleh hanya spasi.'; return; }
            const data = reason ? {change_reason: reason.value.trim()} : {};
            if (status) data.status = status.value;
            write(form, error, `/milestones/${milestone.id}${action === 'approve' ? '/approve' : ''}`, archive ? 'DELETE' : reopen ? 'PATCH' : 'POST', data, version);
        });
        editor.append(form);
        form.scrollIntoView({block: 'nearest'});
    }

    function editForm(milestone = null) {
        if (!scope) return;
        editor.replaceChildren();
        const version = revision;
        const activeScope = {...scope};
        const form = el('form', null, 'ms-editor');
        form.append(el('h4', milestone ? `Ubah: ${milestone.name}` : 'Milestone baru'));
        const grid = el('div', null, 'ms-grid');
        const name = field(grid, 'name', 'Nama');
        name.required = true;
        name.maxLength = 255;
        const owner = field(grid, 'owner_id', 'Owner / PIC', 'text', {'': 'Pilih owner'});
        owner.required = true;
        (metadata.assignees || []).forEach(person => owner.append(new Option(person.name, String(person.id))));
        if (milestone?.owner_id && !Array.from(owner.options).some(option => option.value === String(milestone.owner_id))) owner.append(new Option(milestone.owner?.name || `Owner #${milestone.owner_id}`, String(milestone.owner_id)));
        const start = field(grid, 'start_date', 'Mulai rencana', 'date');
        const due = field(grid, 'due_date', 'Target selesai', 'date');
        const weight = field(grid, 'weight', 'Bobot', 'number');
        weight.min = '0.0001'; weight.max = '99999999.9999'; weight.step = '0.0001'; weight.required = true;
        const status = field(grid, 'status', 'Status', 'text', {pending: statuses.pending, in_progress: statuses.in_progress, ready_for_review: statuses.ready_for_review, cancelled: statuses.cancelled});
        const description = field(grid, 'description', 'Deskripsi', 'textarea');
        const notes = field(grid, 'notes', 'Catatan', 'textarea');
        const deadlineReason = milestone ? field(grid, 'deadline_change_reason', 'Alasan revisi deadline (wajib jika berubah)', 'textarea') : null;
        name.value = milestone?.name || '';
        owner.value = milestone?.owner_id ? String(milestone.owner_id) : '';
        start.value = milestone?.start_date || '';
        due.value = milestone?.due_date || '';
        weight.value = milestone?.weight ?? 1;
        status.value = milestone?.status || 'pending';
        description.value = milestone?.description || '';
        notes.value = milestone?.notes || '';
        form.append(grid);

        const links = el('fieldset', null, 'ms-task-choices');
        links.append(el('legend', 'Task pendukung'));
        links.append(el('p', 'Pilih task dalam lingkup ini. Hanya task wajib yang menentukan pencapaian otomatis.', 'ms-muted'));
        const choices = new Map();
        tasks.filter(task => task.board === activeScope.prefix && (!activeScope.subId || String(task.subProjectId) === activeScope.subId)).forEach(task => choices.set(String(task.id), {...task}));
        (milestone?.supporting_tasks || []).forEach(task => {
            choices.set(String(task.id), {...choices.get(String(task.id)), ...task, completedAt: task.completed_at});
        });
        const selected = new Map((milestone?.supporting_tasks || []).map(task => [String(task.id), task]));
        const taskInputs = [];
        choices.forEach(task => {
            const row = el('div', null, 'ms-task-choice');
            const label = el('label');
            const input = el('input'); input.type = 'checkbox'; input.checked = selected.has(String(task.id));
            label.append(input, el('span', `${task.code || `#${task.id}`} | ${task.title} | ${taskStatuses[task.status] || task.status} | ${task.category || 'Task'}`));
            const requiredLabel = el('label');
            const required = el('input'); required.type = 'checkbox'; required.checked = selected.get(String(task.id))?.required ?? true;
            required.disabled = !input.checked;
            requiredLabel.append(required, el('span', 'Wajib'));
            row.append(label, requiredLabel); links.append(row);
            taskInputs.push({task, input, required});
            input.addEventListener('change', () => { required.disabled = !input.checked; sync(); });
            required.addEventListener('change', sync);
        });
        if (!choices.size) links.append(el('p', 'Tidak ada task yang dapat dipilih. Gunakan bukti pencapaian manual.', 'ms-muted'));
        form.append(links);
        const manual = el('fieldset', null, 'ms-grid');
        manual.append(el('legend', 'Pencapaian manual'));
        const evidence = field(manual, 'evidence', 'Bukti pencapaian', 'textarea');
        evidence.value = milestone?.evidence || '';
        const actual = field(manual, 'completed_at', `Pencapaian aktual (${Intl.DateTimeFormat().resolvedOptions().timeZone}, bukan tanggal approval)`, 'datetime-local');
        actual.value = localDatetime(milestone?.completed_at);
        actual.max = localDatetime(new Date().toISOString());
        form.append(manual);
        form.append(el('p', 'Tanpa task wajib, atau bila task Done tidak memiliki tanggal selesai, isi bukti dan waktu pencapaian sebelum mengajukan tinjauan. Tanggal persetujuan hanya dicatat server.', 'ms-muted'));
        function sync() {
            due.min = start.value; start.max = due.value;
            if (deadlineReason) deadlineReason.required = due.value !== (milestone.due_date || '');
            const requiredTasks = taskInputs.filter(item => item.input.checked && item.required.checked);
            const manualAllowed = !requiredTasks.length || requiredTasks.some(item => item.task.status === 'done' && !(item.task.completedAt || item.task.completed_at));
            actual.disabled = !manualAllowed;
            evidence.required = actual.required = manualAllowed && status.value === 'ready_for_review';
        }
        [start, due, status].forEach(input => input.addEventListener('input', sync));
        sync();
        const error = el('p', '', 'ms-error'); error.setAttribute('role', 'alert');
        const submit = el('button', 'Simpan milestone', 'ms-button ms-primary'); submit.type = 'submit';
        form.append(error, submit, button('Batal', () => editor.replaceChildren()));
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            if (!name.value.trim() || (deadlineReason?.required && !deadlineReason.value.trim()) || (evidence.required && !evidence.value.trim())) {
                error.textContent = 'Nama, bukti, dan alasan wajib tidak boleh hanya spasi.'; return;
            }
            const data = {name: name.value.trim(), owner_id: Number(owner.value), start_date: start.value || null, due_date: due.value || null, weight: Number(weight.value), status: status.value, description: description.value.trim() || null, notes: notes.value.trim() || null, evidence: evidence.value.trim() || null, tasks: taskInputs.filter(item => item.input.checked).map(item => ({id: Number(item.task.id), required: item.required.checked}))};
            if (!milestone) { data.project_id = activeScope.projectId; data.sub_project_id = activeScope.subId ? Number(activeScope.subId) : null; }
            if (deadlineReason?.required) data.deadline_change_reason = deadlineReason.value.trim();
            if (!actual.disabled) data.completed_at = actual.value ? (milestone?.completed_at && actual.value === localDatetime(milestone.completed_at) ? milestone.completed_at : new Date(actual.value).toISOString()) : null;
            write(form, error, `/milestones${milestone ? `/${milestone.id}` : ''}`, milestone ? 'PATCH' : 'POST', data, version);
        });
        editor.append(form);
        form.scrollIntoView({block: 'nearest'});
    }

    function timeline(container, milestones) {
        const actualDate = text => {
            if (!text) return null;
            const raw = String(text).replace(' ', 'T');
            const date = new Date(/(?:Z|[+-]\d{2}:?\d{2})$/i.test(raw) ? raw : `${raw}Z`);
            if (!Number.isFinite(date.getTime())) return null;
            const parts = new Intl.DateTimeFormat('en-CA', {timeZone: boardTimezone, year: 'numeric', month: '2-digit', day: '2-digit'}).formatToParts(date);
            const part = type => parts.find(item => item.type === type).value;
            return `${part('year')}-${part('month')}-${part('day')}`;
        };
        const dated = milestones.flatMap(item => [item.start_date, item.due_date, item.original_due_date, actualDate(item.completed_at)]).filter(Boolean).map(date => Date.parse(`${date}T00:00:00Z`)).filter(Number.isFinite);
        if (!dated.length) { container.append(el('p', 'Timeline belum memiliki tanggal yang diketahui.', 'ms-muted')); return; }
        const first = Math.min(...dated), last = Math.max(...dated), range = Math.max(last - first, 86400000);
        const chart = el('div', null, 'ms-timeline');
        chart.setAttribute('aria-label', 'Timeline milestone: rentang mulai hingga target, penanda deadline awal dan pencapaian aktual');
        chart.append(el('p', `${new Date(first).toISOString().slice(0, 10)} sampai ${new Date(last).toISOString().slice(0, 10)} | Garis: rencana; titik: aktual; garis putus: deadline awal`, 'ms-muted'));
        milestones.forEach(item => {
            const row = el('div', null, 'ms-timeline-row');
            row.append(el('span', item.name));
            const track = el('div', null, 'ms-track');
            const position = date => Math.max(0, Math.min(100, (Date.parse(`${date.slice(0, 10)}T00:00:00Z`) - first) / range * 100));
            if (item.due_date) {
                const bar = el('span', null, 'ms-bar');
                const left = item.start_date ? position(item.start_date) : position(item.due_date);
                bar.style.left = `${left}%`;
                bar.style.width = `${Math.max(0.6, position(item.due_date) - left)}%`;
                bar.title = `Rencana ${item.start_date || '?'} - ${item.due_date}`;
                track.append(bar);
            }
            [['original_due_date', 'ms-baseline', 'Deadline awal'], ['completed_at', 'ms-actual', 'Aktual']].forEach(([key, className, label]) => {
                if (!item[key]) return;
                const marker = el('span', null, className);
                marker.style.left = `${position(key === 'completed_at' ? actualDate(item[key]) : item[key])}%`;
                marker.title = `${label}: ${key === 'completed_at' ? `${timestamp(item[key])} (${boardTimezone})` : item[key]}`;
                track.append(marker);
            });
            row.append(track); chart.append(row);
        });
        container.append(chart);
    }

    function render(result) {
        body.replaceChildren();
        const milestones = Array.isArray(result.milestones) ? result.milestones : [];
        panel.querySelector('.ms-title').textContent = `Milestone & timeline (${milestones.length})`;
        body.append(el('p', result.scope === 'visible_tasks' ? 'Hanya milestone dan task yang dapat Anda lihat, bukan total proyek.' : 'Milestone dalam lingkup proyek yang dipilih.', 'ms-muted'));
        const toolbar = el('div', null, 'ms-toolbar');
        if (canCreate() && result.can_manage !== false) toolbar.append(button('Tambah milestone', () => editForm()));
        toolbar.append(button('Muat ulang', loadScope));
        const archiveLabel = el('label', null, 'ms-toggle');
        const toggle = el('input'); toggle.type = 'checkbox'; toggle.checked = includeArchived;
        toggle.addEventListener('change', () => { includeArchived = toggle.checked; loadScope(); });
        archiveLabel.append(toggle, el('span', 'Sertakan arsip')); toolbar.append(archiveLabel); body.append(toolbar);
        editor = el('div'); body.append(editor);
        if (!milestones.length) { body.append(el('p', 'Belum ada milestone dalam lingkup ini.', 'ms-muted')); return; }
        timeline(body, milestones);
        milestones.forEach(item => {
            const card = el('details', null, 'ms-card');
            const summary = el('summary', `${item.name} | ${statuses[item.status] || item.status} | ${percent(item.progress?.percent)}${item.archived_at ? ' | Arsip' : ''}`);
            card.append(summary);
            const values = el('dl', null, 'ms-grid ms-values');
            detail(values, 'Owner', item.owner?.name);
            detail(values, 'Mulai rencana', item.start_date);
            detail(values, 'Mulai awal (read-only)', item.original_start_date);
            detail(values, 'Target saat ini', item.due_date);
            detail(values, 'Deadline awal (read-only)', item.original_due_date);
            detail(values, `Pencapaian aktual (${boardTimezone})`, timestamp(item.completed_at));
            detail(values, `Disetujui (${boardTimezone})`, timestamp(item.approved_at));
            detail(values, 'Pemberi persetujuan', item.approver?.name);
            detail(values, 'Delivery target saat ini', delivery[item.delivery_status] || delivery.unknown);
            detail(values, 'Delivery deadline awal', delivery[item.baseline_delivery_status] || delivery.unknown);
            detail(values, 'Bobot', item.weight);
            detail(values, 'Progress task wajib / manual', item.progress?.unknown ? `${percent(item.progress?.percent)} (pencapaian belum diketahui)` : percent(item.progress?.percent));
            if (item.archived_at) detail(values, 'Diarsipkan', timestamp(item.archived_at));
            card.append(values);
            [['Deskripsi', item.description], ['Catatan', item.notes], ['Bukti pencapaian', item.evidence]].forEach(([label, text]) => { if (text) card.append(el('p', `${label}: ${text}`, 'ms-text')); });
            card.append(el('h4', 'Task pendukung'));
            const supporting = Array.isArray(item.supporting_tasks) ? item.supporting_tasks : [];
            if (!supporting.length) card.append(el('p', 'Tanpa task pendukung; pencapaian harus dibuktikan manual.', 'ms-muted'));
            supporting.forEach(task => {
                const link = button(`${task.code}: ${task.title} | ${task.required ? 'Wajib' : 'Opsional'} | ${taskStatuses[task.status] || task.status} | Selesai: ${timestamp(task.completed_at)}`, () => openDetailModal(String(task.id)));
                link.classList.add('ms-task-link'); card.append(link);
            });
            const actions = el('div', null, 'ms-toolbar');
            actions.append(button(`UAT / Trial (${(item.uat_sessions || []).length})`, () => window.dispatchEvent(new CustomEvent('uat:scope', {detail: {milestoneId: item.id}}))));
            if (!item.archived_at) {
                if (item.can_manage) {
                    actions.append(button(item.status === 'completed' ? 'Buka kembali' : 'Ubah', () => item.status === 'completed' ? actionForm(item, 'reopen') : editForm(item)));
                }
                if (item.can_archive) actions.append(button('Arsipkan', () => actionForm(item, 'archive')));
                if (item.can_approve) actions.append(button('Setujui', () => actionForm(item, 'approve')));
            }
            card.append(actions);
            const history = el('details', null, 'ms-history');
            const entries = Array.isArray(item.history) ? item.history : [];
            history.append(el('summary', `Riwayat (${entries.length})`));
            entries.forEach(entry => history.append(el('p', `${timestamp(entry.changed_at)} | ${entry.changed_by_name || entry.actor_name || entry.changed_by?.name || 'Sistem / tidak diketahui'}\n${entry.changed_field}: ${value(entry.old_value)} -> ${value(entry.new_value)}\nAlasan: ${value(entry.reason)}`)));
            card.append(history); body.append(card);
        });
    }

    async function loadScope() {
        if (!panel) return;
        const version = ++revision;
        controller?.abort(); controller = new AbortController();
        const signal = controller.signal;
        scope = null;
        const prefix = selectedBoardFilter;
        const subId = selectedSubProjectFilter && selectedSubProjectFilter !== 'ALL' ? String(selectedSubProjectFilter) : '';
        panel.hidden = prefix === 'ALL';
        body.replaceChildren();
        if (panel.hidden) return;
        body.append(el('p', 'Memuat milestone...', 'ms-muted'));
        try {
            const meta = await request('/meta', {signal});
            if (version !== revision) return;
            metadata = meta;
            const project = meta.projects.find(item => item.prefix === prefix);
            if (!project) throw new Error('Project tidak ditemukan. Muat ulang halaman.');
            const query = new URLSearchParams({project_id: String(project.id)});
            if (subId) query.set('sub_project_id', subId);
            if (includeArchived) query.set('include_archived', '1');
            const result = await request(`/milestones?${query}`, {signal});
            if (version !== revision) return;
            scope = {projectId: project.id, prefix, subId};
            render(result);
        } catch (failure) {
            if (version !== revision || failure.name === 'AbortError') return;
            const error = el('p', failure.message, 'ms-error'); error.setAttribute('role', 'alert');
            body.replaceChildren(error, button('Coba lagi', loadScope));
        }
    }

    function init() {
        const anchor = document.getElementById('projectPlanningPanel') || document.getElementById('activeScopeTitle')?.closest('header');
        if (!anchor) return;
        const style = el('style');
        style.textContent = `
            .ms-panel{flex-shrink:0;margin:8px 20px 0;border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#334155;font-size:12px;line-height:1.5;overflow:hidden}.ms-panel[hidden],.dashboard-mode .ms-panel,.chat-mode .ms-panel{display:none!important}.ms-panel>summary{padding:10px 14px;font-weight:700;cursor:pointer}.ms-body{padding:0 14px 14px;max-height:44vh;overflow:auto;overflow-wrap:anywhere}.ms-panel h4{font-weight:700;margin:10px 0 6px}.ms-muted,.ms-values dt{color:#64748b}.ms-toolbar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:10px 0}.ms-button{border:1px solid #cbd5e1;border-radius:8px;padding:6px 10px;cursor:pointer;color:inherit;background:transparent;font:inherit}.ms-button:hover{border-color:#6366f1}.ms-primary{background:#4f46e5;color:#fff;border-color:#4f46e5}.ms-button:disabled{opacity:.6;cursor:wait}.ms-panel :focus-visible{outline:2px solid #6366f1;outline-offset:2px}.ms-toggle,.ms-task-choice label{display:flex;align-items:center;gap:6px}.ms-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 16px}.ms-field{display:block}.ms-field>span{display:block;font-weight:600;margin-bottom:4px}.ms-field input,.ms-field select,.ms-field textarea{width:100%;min-width:0;border:1px solid #cbd5e1;border-radius:8px;padding:7px 9px;background:#f8fafc;color:inherit;font:inherit}.ms-field :disabled{opacity:.55}.ms-editor{padding:12px;border:1px solid #a5b4fc;border-radius:10px;margin:10px 0}.ms-editor fieldset{margin:12px 0;min-width:0}.ms-editor legend{font-weight:700;margin-bottom:6px}.ms-task-choices{max-height:220px;overflow:auto}.ms-task-choice{display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid #e2e8f0}.ms-task-choice label:first-child{flex:1;min-width:0}.ms-task-choice input{flex-shrink:0}.ms-card{padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;margin-top:10px}.ms-card>summary{font-weight:700;cursor:pointer}.ms-values{grid-template-columns:repeat(3,minmax(0,1fr));margin:12px 0}.ms-values dd{margin:0;font-weight:600;white-space:pre-wrap}.ms-text,.ms-history p{white-space:pre-wrap}.ms-task-link{display:block;text-align:left;margin:6px 0;color:#4338ca}.ms-history{margin-top:10px}.ms-history summary{cursor:pointer}.ms-history p{padding:8px 0;border-bottom:1px solid #e2e8f0}.ms-error{color:#be123c;white-space:pre-wrap}.ms-timeline{padding:8px 6px 8px 0}.ms-timeline-row{display:grid;grid-template-columns:minmax(100px,30%) 1fr;gap:14px;align-items:center;margin:10px 0}.ms-track{position:relative;height:18px;border-bottom:1px solid #cbd5e1;margin-right:8px}.ms-bar{position:absolute;top:5px;height:8px;border-radius:4px;background:#818cf8;max-width:100%}.ms-baseline{position:absolute;top:0;height:18px;border-left:2px dashed #d97706;transform:translateX(-1px)}.ms-actual{position:absolute;top:3px;width:12px;height:12px;border-radius:50%;background:#059669;transform:translateX(-6px)}
            html.dark .ms-panel{background:#0f172a;color:#e2e8f0;border-color:#334155}html.dark .ms-field input,html.dark .ms-field select,html.dark .ms-field textarea{background:#1e293b;border-color:#475569}html.dark .ms-muted,html.dark .ms-values dt{color:#94a3b8}html.dark .ms-card,html.dark .ms-button,html.dark .ms-history p,html.dark .ms-task-choice{border-color:#475569}html.dark .ms-task-link{color:#a5b4fc}html.dark .ms-error{color:#fda4af}@media(max-width:640px){.ms-panel{margin:6px 12px 0}.ms-grid,.ms-values{grid-template-columns:minmax(0,1fr)}.ms-body{max-height:40vh}.ms-task-choice{align-items:flex-start}.ms-timeline-row{grid-template-columns:minmax(80px,35%) 1fr}.ms-editor{padding:8px}}
        `;
        document.head.append(style);
        panel = el('details', null, 'ms-panel'); panel.id = 'milestonesPanel'; panel.open = false; panel.hidden = true;
        const summary = el('summary'); summary.append(el('span', 'Milestone & timeline', 'ms-title'));
        body = el('div', null, 'ms-body'); panel.append(summary, body); anchor.after(panel);
        const originalSelect = selectSidebarScope;
        selectSidebarScope = function (...args) {
            const result = originalSelect.apply(this, args);
            loadScope();
            return result;
        };
        const originalRequest = boardRequest;
        boardRequest = async function (path, method = 'GET', ...args) {
            const result = await originalRequest.call(this, path, method, ...args);
            if (method !== 'GET' && /^\/tasks(?:\/|$)/.test(path)) {
                clearTimeout(refreshTimer);
                refreshTimer = setTimeout(loadScope, 80);
            }
            return result;
        };
        window.addEventListener('uat:changed', loadScope);
        loadScope();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
