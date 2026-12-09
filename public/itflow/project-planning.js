(() => {
    'use strict';

    const statuses = {planned: 'Direncanakan', in_progress: 'Berjalan', on_hold: 'Ditunda', completed: 'Selesai', cancelled: 'Dibatalkan'};
    const healthLabels = {on_track: 'Sesuai rencana', at_risk: 'Berisiko', off_track: 'Di luar rencana', not_assessed: 'Belum dinilai'};
    const prefixes = ['projectPlanCreate', 'subProjectPlanCreate'];
    let metadata = null;
    let panel;
    let requestNumber = 0;
    let activeRequest;
    let activePath = null;
    let modalRequestNumber = 0;

    const manager = () => typeof currentRole !== 'undefined' && ['atl', 'manager_it', 'developer'].includes(currentRole);
    const node = (tag, text, className) => {
        const element = document.createElement(tag);
        if (text !== undefined && text !== null) element.textContent = String(text);
        if (className) element.className = className;
        return element;
    };
    const display = value => value === null || value === undefined || value === '' ? 'Tidak diketahui' : String(value);
    const percent = value => typeof value === 'number' && Number.isFinite(value) ? `${Math.round(value * 10) / 10}%` : 'N/A';

    async function request(path, {method = 'GET', data, signal} = {}) {
        const response = await fetch(`${itflowData.workspace === 'finance' ? '/finance' : ''}/board/api${path}`, {
            method, signal, credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
            body: data ? JSON.stringify(data) : undefined,
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || (response.status === 401 ? 'Sesi berakhir. Silakan masuk kembali.' : 'Data perencanaan tidak dapat dimuat.'));
        if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Respons tidak valid. Muat ulang halaman atau masuk kembali.');
        return result;
    }

    function field(container, id, label, type = 'text', options) {
        const wrapper = node('div', null, 'pp-field');
        const caption = node('label', label);
        caption.htmlFor = id;
        const input = node(options ? 'select' : type === 'textarea' ? 'textarea' : 'input');
        input.id = id;
        if (options) Object.entries(options).forEach(([value, text]) => input.append(new Option(text, value)));
        else if (type === 'textarea') input.rows = 2;
        else input.type = type;
        wrapper.append(caption, input);
        container.append(wrapper);
        return input;
    }

    function ownerOptions(select, selected = '', ownerName) {
        select.replaceChildren(new Option('Belum ditentukan', ''));
        (metadata?.assignees || []).forEach(owner => select.append(new Option(owner.name, String(owner.id))));
        if (selected && !Array.from(select.options).some(option => option.value === String(selected))) {
            select.append(new Option(ownerName || `Owner #${selected} (tidak aktif)`, String(selected)));
        }
        select.value = selected ? String(selected) : '';
    }

    function createFields() {
        if (!manager()) return;
        ['formCreateProject', 'formAddSubProjectToExisting'].forEach((formId, index) => {
            const form = document.getElementById(formId);
            const prefix = prefixes[index];
            if (!form || document.getElementById(`${prefix}StartDate`)) return;
            const section = node('fieldset', null, 'pp-create');
            section.append(node('legend', 'Perencanaan (opsional)'));
            const grid = node('div', null, 'pp-grid');
            const start = field(grid, `${prefix}StartDate`, 'Mulai rencana', 'date');
            const end = field(grid, `${prefix}TargetEndDate`, 'Target selesai', 'date');
            const owner = field(grid, `${prefix}OwnerId`, 'Owner / PIC', 'text', {'': 'Memuat owner...'});
            field(grid, `${prefix}LifecycleStatus`, 'Status proyek', 'text', {'': 'Belum dikelola', ...statuses});
            ownerOptions(owner);
            const sync = () => { end.min = start.value; start.max = end.value; };
            start.addEventListener('input', sync);
            end.addEventListener('input', sync);
            section.append(grid);
            form.lastElementChild.before(section);
        });
    }

    window.projectPlanningCreateValues = kind => {
        if (!manager()) return {};
        const prefix = ['subProject', 'sub_project', 'sub-project', 'subproject', 'subProjectPlanCreate'].includes(kind) ? prefixes[1] : prefixes[0];
        const value = suffix => document.getElementById(`${prefix}${suffix}`)?.value || null;
        return {start_date: value('StartDate'), target_end_date: value('TargetEndDate'), owner_id: value('OwnerId') ? Number(value('OwnerId')) : null, lifecycle_status: value('LifecycleStatus')};
    };

    function row(container, label, value) {
        const item = node('div', null, 'pp-value');
        item.append(node('dt', label), node('dd', display(value)));
        container.append(item);
    }

    function historyList(container, history) {
        const details = node('details', null, 'pp-history');
        details.append(node('summary', `Riwayat perubahan (${history.length})`));
        history.forEach(entry => {
            const timestamp = typeof formatTaskTimestamp === 'function' ? formatTaskTimestamp(entry.changed_at) : display(entry.changed_at);
            details.append(node('p', `${timestamp} | ${entry.changed_by_name || 'Sistem / tidak diketahui'}\n${entry.changed_field}: ${display(entry.old_value)} -> ${display(entry.new_value)}\nAlasan: ${display(entry.reason)}`));
        });
        container.append(details);
    }

    function editForm(container, result, path, version) {
        const entity = result.entity;
        const form = node('form', null, 'pp-editor');
        form.append(node('h4', 'Ubah perencanaan'));
        const grid = node('div', null, 'pp-grid');
        const start = field(grid, 'projectPlanDetailStartDate', 'Mulai rencana', 'date');
        const end = field(grid, 'projectPlanDetailTargetEndDate', 'Target selesai', 'date');
        const owner = field(grid, 'projectPlanDetailOwnerId', 'Owner / PIC', 'text', {'': 'Belum ditentukan'});
        const status = field(grid, 'projectPlanDetailLifecycleStatus', 'Status proyek', 'text', {'': 'Belum dikelola', ...statuses});
        start.value = entity.start_date || '';
        end.value = entity.target_end_date || '';
        ownerOptions(owner, entity.owner_id, entity.owner?.name);
        status.value = entity.lifecycle_status || '';
        const deadlineReason = field(grid, 'projectPlanDetailDeadlineReason', 'Alasan revisi deadline (wajib jika berubah)', 'textarea');
        const health = field(grid, 'projectPlanDetailHealthStatus', 'Override kesehatan', 'text', {'': 'Otomatis / reset override', ...healthLabels});
        health.value = entity.health_status || '';
        const healthReason = field(grid, 'projectPlanDetailHealthReason', 'Alasan override / reset (wajib jika berubah)', 'textarea');
        const notes = field(grid, 'projectPlanDetailHealthNotes', 'Catatan kesehatan', 'textarea');
        notes.value = entity.health_notes || '';
        const sync = () => {
            end.min = start.value;
            start.max = end.value;
            deadlineReason.required = end.value !== (entity.target_end_date || '');
            healthReason.required = health.value !== (entity.health_status || '');
        };
        [start, end, health].forEach(input => input.addEventListener('input', sync));
        sync();
        const error = node('p', '', 'pp-error');
        error.setAttribute('role', 'alert');
        const button = node('button', 'Simpan perencanaan', 'pp-button');
        button.type = 'submit';
        form.append(grid, error, button);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!form.reportValidity() || button.disabled) return;
            const data = {start_date: start.value || null, target_end_date: end.value || null, owner_id: owner.value ? Number(owner.value) : null, lifecycle_status: status.value || null, health_notes: notes.value.trim() || null};
            if (end.value !== (entity.target_end_date || '')) data.deadline_change_reason = deadlineReason.value.trim();
            if (health.value !== (entity.health_status || '')) {
                data.health_status = health.value || null;
                data.health_override_reason = healthReason.value.trim();
            }
            if ((deadlineReason.required && !data.deadline_change_reason) || (healthReason.required && !data.health_override_reason)) {
                error.textContent = 'Alasan perubahan wajib diisi, bukan hanya spasi.';
                return;
            }
            const controls = Array.from(form.elements);
            controls.forEach(input => { input.disabled = true; });
            button.textContent = 'Menyimpan...';
            error.textContent = '';
            try {
                const updated = await request(path, {method: 'PATCH', data});
                if (version !== requestNumber || path !== activePath) return;
                render(updated, path, version);
                if (typeof showToast === 'function') showToast('Perencanaan berhasil disimpan.', 'success');
            } catch (failure) {
                if (version === requestNumber) error.textContent = failure.message;
            } finally {
                controls.forEach(input => { input.disabled = false; });
                button.textContent = 'Simpan perencanaan';
            }
        });
        container.append(form);
    }

    function render(result, path, version) {
        const body = panel.querySelector('.pp-body');
        body.replaceChildren();
        const entity = result.entity;
        panel.querySelector('.pp-summary-label').textContent = `Perencanaan: ${entity.name}`;
        const scope = result.scope === 'visible_tasks' ? 'Hanya task yang dapat Anda lihat; bukan total proyek.' : 'Seluruh task dalam lingkup proyek ini.';
        body.append(node('p', scope, 'pp-muted'));
        if (result.uat_summary) {
            const summary = result.uat_summary;
            body.append(node('p', `UAT / Trial: ${summary.total} sesi | ${summary.approved} disetujui | ${summary.pending_sign_off} menunggu sign-off | ${summary.rejected} ditolak`, 'pp-muted'));
        }
        const values = node('dl', null, 'pp-grid pp-values');
        row(values, 'Owner / PIC', entity.owner?.name);
        row(values, 'Status', statuses[entity.lifecycle_status] || 'Belum dikelola');
        row(values, 'Mulai rencana', entity.start_date);
        row(values, 'Target selesai', entity.target_end_date);
        row(values, 'Mulai awal (read-only)', entity.original_start_date);
        row(values, 'Deadline awal (read-only)', entity.original_end_date);
        row(values, 'Selesai aktual (read-only)', entity.actual_end_date);
        row(values, 'Kesehatan efektif', healthLabels[result.health?.effective] || result.health?.effective);
        row(values, 'Kesehatan otomatis', healthLabels[result.health?.calculated] || result.health?.calculated);
        const milestoneProgress = result.progress?.method === 'milestone_weights';
        row(values, milestoneProgress ? 'Progress rencana (milestone)' : 'Progress rencana (provisional)', percent(result.progress?.planned));
        row(values, milestoneProgress ? 'Progress aktual (milestone)' : 'Progress task aktual (provisional)', percent(result.progress?.actual));
        row(values, 'Varians (poin persentase)', typeof result.progress?.variance === 'number' ? `${Math.round(result.progress.variance * 10) / 10} pp` : 'N/A');
        body.append(values, node('p', milestoneProgress ? 'Progress berbobot milestone sesuai perhitungan server; bukan penerimaan UAT. Task pendukung dan persetujuan ditampilkan pada panel milestone.' : 'Rencana sementara: target linear akhir hari pada kalender baseline awal. Aktual: persentase jumlah task selesai dengan bobot sama, bukan milestone atau penerimaan UAT.', 'pp-muted'));
        const stats = result.statistics || {};
        const statistics = node('dl', null, 'pp-stats');
        [['Total', stats.total], ['Selesai', stats.done], ['Terbuka', typeof stats.total === 'number' && typeof stats.done === 'number' ? stats.total - stats.done : null], ['Overdue', stats.overdue], ['Terhambat', stats.blocked]].forEach(([label, value]) => row(statistics, label, value));
        body.append(statistics);
        const blockers = Array.isArray(result.blockers) ? result.blockers : [];
        body.append(node('h4', `Task terhambat (${blockers.length})`));
        if (!blockers.length) body.append(node('p', 'Tidak ada task terhambat dalam lingkup ini.', 'pp-muted'));
        blockers.forEach(task => {
            const item = node('div', null, 'pp-list-item');
            const link = node('button', `${task.code}: ${task.title}`, 'pp-link');
            link.type = 'button';
            link.addEventListener('click', () => { if (typeof openDetailModal === 'function') openDetailModal(String(task.id)); });
            item.append(link, node('p', task.blocked_reason || 'Alasan belum dicatat.'));
            body.append(item);
        });
        if (Array.isArray(result.sub_projects) && result.sub_projects.length) {
            body.append(node('h4', 'Sub-project'));
            result.sub_projects.forEach(sub => {
                const button = node('button', `${sub.entity.name} | ${statuses[sub.entity.lifecycle_status] || 'Belum dikelola'} | ${sub.progress?.method === 'milestone_weights' ? 'Milestone' : 'Task provisional'} ${percent(sub.progress?.actual)} | ${healthLabels[sub.health?.effective] || display(sub.health?.effective)}`, 'pp-link pp-list-item');
                button.type = 'button';
                button.addEventListener('click', () => selectSidebarScope(selectedBoardFilter, String(sub.entity.id)));
                body.append(button);
            });
        }
        if (result.can_manage && manager()) {
            if (entity.health_notes) body.append(node('p', `Catatan kesehatan: ${entity.health_notes}`));
            editForm(body, result, path, version);
            historyList(body, Array.isArray(result.history) ? result.history : []);
        }
    }

    async function loadScope() {
        if (!panel) return;
        const version = ++requestNumber;
        activeRequest?.abort();
        activeRequest = new AbortController();
        const signal = activeRequest.signal;
        activePath = null;
        const prefix = selectedBoardFilter;
        const subId = selectedSubProjectFilter;
        panel.hidden = prefix === 'ALL';
        if (panel.hidden) return;
        const body = panel.querySelector('.pp-body');
        panel.querySelector('.pp-summary-label').textContent = 'Perencanaan proyek';
        body.replaceChildren(node('p', 'Memuat perencanaan...', 'pp-muted'));
        try {
            const meta = await request('/meta', {signal});
            if (version !== requestNumber) return;
            metadata = meta;
            const project = meta.projects.find(item => item.prefix === prefix);
            if (!project) throw new Error('Project tidak ditemukan. Muat ulang halaman.');
            const path = subId && subId !== 'ALL' ? `/sub-projects/${encodeURIComponent(subId)}` : `/projects/${encodeURIComponent(project.id)}`;
            activePath = path;
            const result = await request(path, {signal});
            if (version === requestNumber) render(result, path, version);
        } catch (failure) {
            if (version !== requestNumber || failure.name === 'AbortError') return;
            const message = node('p', failure.message, 'pp-error');
            message.setAttribute('role', 'alert');
            body.replaceChildren(message);
        }
    }

    function init() {
        const style = node('style');
        style.textContent = `
            .pp-panel,.pp-create{color:#334155;font-size:12px;line-height:1.5}.pp-panel{flex-shrink:0;margin:8px 20px 0;border:1px solid #cbd5e1;border-radius:12px;background:#fff;overflow:hidden}.pp-panel[hidden],.dashboard-mode .pp-panel,.chat-mode .pp-panel{display:none!important}.pp-panel>summary{padding:10px 14px;cursor:pointer;font-weight:700}.pp-panel>summary:focus-visible,.pp-link:focus-visible{outline:2px solid #6366f1;outline-offset:-2px}.pp-body{padding:0 14px 14px;max-height:42vh;overflow:auto;overflow-wrap:anywhere}.pp-body h4,.pp-editor h4{font-weight:700;margin:14px 0 6px}.pp-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 16px}.pp-values{grid-template-columns:repeat(3,minmax(0,1fr));margin:12px 0}.pp-value dt,.pp-muted{color:#64748b}.pp-value dd{margin:0;font-weight:600;white-space:pre-wrap}.pp-stats{display:flex;flex-wrap:wrap;gap:12px 24px;padding:10px 0;border-block:1px solid #e2e8f0}.pp-field label{display:block;font-weight:600;margin-bottom:4px}.pp-field input,.pp-field select,.pp-field textarea{width:100%;min-width:0;border:1px solid #cbd5e1;border-radius:9px;padding:7px 9px;background:#f8fafc;color:inherit;font:inherit}.pp-field :focus{outline:2px solid #6366f1;outline-offset:1px}.pp-field :disabled{opacity:.6}.pp-create{border-top:1px solid #e2e8f0;padding-top:10px}.pp-create legend{font-weight:700;padding:4px 0}.pp-button{padding:8px 12px;border-radius:9px;background:#4f46e5;color:white;font-weight:700;margin-top:8px;cursor:pointer}.pp-button:disabled{opacity:.6;cursor:wait}.pp-error{color:#be123c;white-space:pre-wrap}.pp-link{color:#4338ca;text-align:left;cursor:pointer}.pp-link:hover{text-decoration:underline}.pp-list-item{display:block;padding:8px 0;white-space:pre-wrap}.pp-history{margin-top:12px}.pp-history summary{cursor:pointer;font-weight:700}.pp-history p{padding:8px 0;border-bottom:1px solid #e2e8f0;white-space:pre-wrap}.pp-editor{border-top:1px solid #e2e8f0;margin-top:12px}#newBoardModal>div{max-height:92dvh;overflow-y:auto}
            html.dark .pp-panel,html.dark .pp-create{color:#e2e8f0}html.dark .pp-panel{background:#0f172a;border-color:#334155}html.dark .pp-field input,html.dark .pp-field select,html.dark .pp-field textarea{background:#1e293b;border-color:#475569}html.dark .pp-muted,html.dark .pp-value dt{color:#94a3b8}html.dark .pp-link{color:#a5b4fc}html.dark .pp-error{color:#fda4af}html.dark .pp-stats,html.dark .pp-editor,html.dark .pp-history p,html.dark .pp-create{border-color:#334155}@media(max-width:640px){.pp-panel{margin:6px 12px 0}.pp-grid,.pp-values{grid-template-columns:minmax(0,1fr)}.pp-body{max-height:38vh}.pp-stats{gap:8px 16px}}
        `;
        document.head.append(style);
        createFields();
        const originalOpen = openNewBoardModal;
        openNewBoardModal = function (...args) {
            const result = originalOpen.apply(this, args);
            if (!manager()) return result;
            const modalVersion = ++modalRequestNumber;
            prefixes.forEach(prefix => ['StartDate', 'TargetEndDate', 'OwnerId', 'LifecycleStatus'].forEach(suffix => {
                const input = document.getElementById(`${prefix}${suffix}`);
                if (input) { input.value = ''; if (input.type === 'date') { input.min = ''; input.max = ''; } }
            }));
            request('/meta').then(meta => {
                if (modalVersion !== modalRequestNumber) return;
                metadata = meta;
                prefixes.forEach(prefix => {
                    const select = document.getElementById(`${prefix}OwnerId`);
                    if (select) ownerOptions(select, select.value);
                });
            }).catch(failure => { if (modalVersion === modalRequestNumber && typeof showToast === 'function') showToast(failure.message, 'error'); });
            return result;
        };
        const header = document.getElementById('activeScopeTitle')?.closest('header');
        if (!header) return;
        panel = node('details', null, 'pp-panel');
        panel.id = 'projectPlanningPanel';
        panel.open = true;
        panel.hidden = true;
        const summary = node('summary');
        summary.append(node('span', 'Perencanaan proyek', 'pp-summary-label'));
        const body = node('div', null, 'pp-body');
        const refresh = node('button', 'Muat ulang perencanaan', 'pp-link');
        refresh.type = 'button';
        refresh.addEventListener('click', loadScope);
        const footer = node('div', null, 'pp-body');
        footer.append(refresh);
        panel.append(summary, body, footer);
        header.after(panel);
        const originalSelect = selectSidebarScope;
        selectSidebarScope = function (...args) {
            const result = originalSelect.apply(this, args);
            loadScope();
            return result;
        };
        const originalRequest = boardRequest;
        boardRequest = async function (path, method = 'GET', ...args) {
            const result = await originalRequest.call(this, path, method, ...args);
            if (method !== 'GET' && /^\/tasks(?:\/|$)/.test(path)) loadScope();
            return result;
        };
        window.addEventListener('milestones:changed', loadScope);
        window.addEventListener('uat:changed', loadScope);
        loadScope();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
