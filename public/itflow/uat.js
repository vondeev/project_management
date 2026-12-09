(() => {
    'use strict';

    const states = {planned: 'Direncanakan', in_progress: 'Berjalan', ready_for_sign_off: 'Menunggu sign-off', approved: 'Disetujui', rejected: 'Ditolak', cancelled: 'Dibatalkan'};
    const outcomes = {not_tested: 'Belum diuji', passed: 'Lulus', failed: 'Gagal', blocked: 'Terhambat'};
    const types = {user_acceptance_test: 'UAT', operational_trial: 'Trial operasional'};
    let panel, body, editor, meta, scope, abort, timer;
    let version = 0, milestoneId = '', archived = false;
    const node = (tag, text, className) => {
        const element = document.createElement(tag);
        if (text !== undefined && text !== null) element.textContent = String(text);
        if (className) element.className = className;
        return element;
    };
    const button = (text, action) => {
        const element = node('button', text, 'uat-button');
        element.type = 'button'; element.addEventListener('click', action); return element;
    };
    const percent = value => typeof value === 'number' && Number.isFinite(value) ? `${Math.round(value * 10) / 10}%` : 'N/A';
    const time = value => value ? formatTaskTimestamp(value) : 'N/A';
    const text = value => value === null || value === undefined || value === '' ? 'N/A' : typeof value === 'object' ? JSON.stringify(value) : String(value);
    const path = session => `/uat-sessions/${session.id}`;

    async function request(url, {method = 'GET', data, signal} = {}) {
        const multipart = data instanceof FormData;
        const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''};
        if (!multipart) headers['Content-Type'] = 'application/json';
        const response = await fetch(`${itflowData.workspace === 'finance' ? '/finance' : ''}/board/api${url}`, {method, signal, credentials: 'same-origin', headers, body: data === undefined ? undefined : multipart ? data : JSON.stringify(data)});
        if (response.status === 204) return {};
        const result = await response.json().catch(() => ({}));
        if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Sesi berakhir atau respons tidak valid. Muat ulang halaman.');
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'UAT tidak dapat dimuat atau disimpan.');
        return result;
    }

    function field(form, name, label, type = 'text', choices, initial) {
        const wrapper = node('label', null, 'uat-field');
        wrapper.append(node('span', label));
        const input = node(choices ? 'select' : type === 'textarea' ? 'textarea' : 'input'); input.name = name;
        if (choices) Object.entries(choices).forEach(([key, value]) => input.append(new Option(value, key)));
        else if (type === 'textarea') input.rows = 3;
        else input.type = type;
        if (type === 'checkbox') input.checked = Boolean(initial);
        else if (initial !== undefined && initial !== null) input.value = initial;
        wrapper.append(input); form.append(wrapper); return input;
    }

    function people(form, name, label, initial, person) {
        const input = field(form, name, label, 'text', {'': 'Pilih pengguna'});
        (meta.assignees || []).forEach(item => input.append(new Option(item.name, String(item.id))));
        if (initial && !Array.from(input.options).some(item => item.value === String(initial))) input.append(new Option(person?.name || `#${initial}`, String(initial)));
        input.value = initial ? String(initial) : ''; return input;
    }

    function localTime(value) {
        if (!value) return '';
        const raw = String(value).replace(' ', 'T');
        const date = new Date(/(?:Z|[+-]\d{2}:?\d{2})$/i.test(raw) ? raw : `${raw}Z`);
        if (!Number.isFinite(date.getTime())) return '';
        const pad = number => String(number).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    }

    function form(title, url, method, collect, after) {
        editor.replaceChildren();
        const current = version;
        const element = node('form', null, 'uat-editor'); element.append(node('h4', title));
        const fields = node('div', null, 'uat-grid'); element.append(fields);
        const error = node('p', '', 'uat-error'); error.setAttribute('role', 'alert');
        const submit = node('button', 'Simpan', 'uat-button uat-primary'); submit.type = 'submit';
        element.append(error, submit, button('Batal', () => editor.replaceChildren())); editor.append(element);
        element.addEventListener('submit', async event => {
            event.preventDefault();
            if (element.dataset.busy || current !== version || !element.reportValidity()) return;
            error.textContent = '';
            let data;
            try { data = collect(); } catch (failure) { error.textContent = failure.message; return; }
            const controls = Array.from(element.elements).map(input => ({input, disabled: input.disabled}));
            element.dataset.busy = '1'; controls.forEach(({input}) => { input.disabled = true; });
            try {
                const result = await request(url, {method, data});
                window.dispatchEvent(new CustomEvent('uat:changed', {detail: {sessionId: result.session?.id, taskId: result.task_id}}));
                if (after) {
                    try { await after(result); }
                    catch (failure) { if (typeof showToast === 'function') showToast(`Perubahan tersimpan; task belum dimuat: ${failure.message}`, 'error'); }
                }
                if (current === version) await load();
            } catch (failure) { if (current === version) error.textContent = failure.message; }
            finally { delete element.dataset.busy; controls.forEach(({input, disabled}) => { input.disabled = disabled; }); }
        });
        element.scrollIntoView({block: 'nearest'}); return fields;
    }

    const nonblank = (input, label) => {
        const value = input.value.trim();
        if (!value) throw new Error(`${label} wajib diisi, bukan hanya spasi.`);
        return value;
    };

    function sessionForm(session) {
        const active = {...scope};
        const values = {};
        const fields = form(session ? `Ubah / buka kembali: ${session.name}` : 'Sesi UAT / Trial baru', session ? path(session) : '/uat-sessions', session ? 'PATCH' : 'POST', () => {
            const data = {};
            Object.entries(values).forEach(([key, input]) => { data[key] = input.value.trim() || null; });
            data.name = nonblank(values.name, 'Nama'); data.tester_id = Number(values.tester_id.value);
            data.milestone_id = values.milestone_id.value ? Number(values.milestone_id.value) : null;
            data.trial_duration_days = values.trial_duration_days.value ? Number(values.trial_duration_days.value) : null;
            if (!session) { data.project_id = active.projectId; data.sub_project_id = active.subId ? Number(active.subId) : null; }
            if (session && data.due_date !== (session.due_date || null)) nonblank(values.deadline_change_reason, 'Alasan revisi deadline');
            if (data.status === 'cancelled' || (session && ['approved', 'rejected', 'cancelled'].includes(session.status))) nonblank(values.change_reason, 'Alasan perubahan');
            return data;
        });
        values.name = field(fields, 'name', 'Nama', 'text', null, session?.name); values.name.required = true; values.name.maxLength = 255;
        values.type = field(fields, 'type', 'Jenis', 'text', types, session?.type || 'user_acceptance_test');
        values.tester_id = people(fields, 'tester_id', 'Tester / PIC', session?.tester_id, session?.tester); values.tester_id.required = true;
        const milestones = {'': 'Tanpa milestone'};
        active.milestones.filter(item => !item.archived_at && String(item.sub_project_id || '') === String(session ? session.sub_project_id || '' : active.subId)).forEach(item => { milestones[item.id] = item.name; });
        if (session?.milestone_id && !milestones[session.milestone_id]) milestones[session.milestone_id] = `Milestone #${session.milestone_id}`;
        values.milestone_id = field(fields, 'milestone_id', 'Milestone terkait', 'text', milestones, session?.milestone_id || milestoneId);
        values.type.disabled = Boolean(session);
        if (session?.cases?.length) values.milestone_id.disabled = true;
        values.status = field(fields, 'status', 'Status (approval hanya melalui sign-off)', 'text', {planned: states.planned, in_progress: states.in_progress, ready_for_sign_off: states.ready_for_sign_off, cancelled: states.cancelled}, ['approved', 'rejected', 'cancelled'].includes(session?.status) ? 'in_progress' : session?.status || 'planned');
        values.start_date = field(fields, 'start_date', 'Tanggal mulai', 'date', null, session?.start_date);
        values.due_date = field(fields, 'due_date', 'Deadline', 'date', null, session?.due_date);
        values.trial_duration_days = field(fields, 'trial_duration_days', 'Durasi trial (hari penuh)', 'number', null, session?.trial_duration_days); values.trial_duration_days.min = '1'; values.trial_duration_days.max = '36500';
        values.evaluation_criteria = field(fields, 'evaluation_criteria', 'Kriteria evaluasi trial', 'textarea', null, session?.evaluation_criteria);
        values.description = field(fields, 'description', 'Deskripsi', 'textarea', null, session?.description);
        values.notes = field(fields, 'notes', 'Catatan', 'textarea', null, session?.notes);
        values.change_reason = field(fields, 'change_reason', 'Alasan perubahan / pembukaan kembali / pembatalan', 'textarea');
        if (session) values.deadline_change_reason = field(fields, 'deadline_change_reason', 'Alasan revisi deadline (jika berubah)', 'textarea');
        const sync = () => {
            values.due_date.min = values.start_date.value; values.start_date.max = values.due_date.value;
            const trial = values.type.value === 'operational_trial' && values.status.value === 'ready_for_sign_off';
            values.start_date.required = values.trial_duration_days.required = values.evaluation_criteria.required = trial;
        };
        [values.type, values.status, values.start_date, values.due_date].forEach(input => input.addEventListener('input', sync)); sync();
    }

    function caseForm(session, item) {
        let scenario, expected, tester, required, notes, linked, reason;
        const fields = form(item ? 'Ubah test case' : 'Test case baru', `${path(session)}/cases${item ? `/${item.id}` : ''}`, item ? 'PATCH' : 'POST', () => ({scenario: nonblank(scenario, 'Skenario'), expected_result: nonblank(expected, 'Hasil yang diharapkan'), tester_id: Number(tester.value), required: required.checked, notes: notes.value.trim() || null, linked_task_id: linked.value ? Number(linked.value) : null, change_reason: reason.value.trim() || null}));
        scenario = field(fields, 'scenario', 'Skenario', 'textarea', null, item?.scenario); scenario.required = true;
        expected = field(fields, 'expected_result', 'Hasil yang diharapkan', 'textarea', null, item?.expected_result); expected.required = true;
        tester = people(fields, 'tester_id', 'Tester', item?.tester_id || session.tester_id, item?.tester || session.tester); tester.required = true;
        required = field(fields, 'required', 'Wajib (tidak dapat diturunkan setelah ditetapkan)', 'checkbox', null, item?.required ?? true); required.disabled = item?.required === true;
        const choices = {'': 'Tanpa task'};
        tasks.filter(task => task.board === scope.prefix && (!session.sub_project_id || String(task.subProjectId) === String(session.sub_project_id))).forEach(task => { choices[task.id] = `${task.code}: ${task.title}`; });
        if (item?.linked_task_id) choices[item.linked_task_id] = item.linked_task ? `${item.linked_task.code}: ${item.linked_task.title}` : `Task #${item.linked_task_id}`;
        linked = field(fields, 'linked_task_id', 'Task terkait (bukan hasil UAT otomatis)', 'text', choices, item?.linked_task_id || ''); linked.disabled = Boolean(item?.linked_task_id);
        notes = field(fields, 'notes', 'Catatan', 'textarea', null, item?.notes);
        reason = field(fields, 'change_reason', 'Alasan perubahan (wajib jika sudah disetujui)', 'textarea'); reason.required = session.status === 'approved';
        fields.append(node('p', 'Perubahan skenario, hasil harapan, atau tester menghapus hasil saat ini; riwayat retest tetap tersimpan.', 'uat-muted'));
    }

    function resultForm(session, item) {
        let actual, status, tested, evidence, notes, reason;
        const fields = form(`Catat hasil / retest: ${item.scenario}`, `${path(session)}/cases/${item.id}/results`, 'POST', () => {
            if (['passed', 'failed'].includes(status.value)) nonblank(actual, 'Hasil aktual');
            if (session.status === 'approved') nonblank(reason, 'Alasan retest');
            const date = tested.value ? new Date(tested.value) : null;
            if (date && (!Number.isFinite(date.getTime()) || date > new Date())) throw new Error('Waktu pengujian tidak valid atau di masa depan.');
            return {actual_result: actual.value.trim() || null, status: status.value, tested_at: date ? date.toISOString() : null, evidence: evidence.value.trim() || null, notes: notes.value.trim() || null, change_reason: reason.value.trim() || null};
        });
        status = field(fields, 'status', 'Hasil', 'text', outcomes, item.status);
        actual = field(fields, 'actual_result', 'Hasil aktual', 'textarea', null, item.actual_result);
        tested = field(fields, 'tested_at', `Waktu pengujian (${Intl.DateTimeFormat().resolvedOptions().timeZone}, dikirim ISO UTC)`, 'datetime-local', null, localTime(new Date().toISOString())); tested.max = localTime(new Date().toISOString());
        evidence = field(fields, 'evidence', 'Bukti / referensi evidence privat', 'textarea');
        notes = field(fields, 'notes', 'Catatan hasil', 'textarea');
        reason = field(fields, 'change_reason', 'Alasan retest / perubahan', 'textarea'); reason.required = session.status === 'approved';
        const sync = () => { actual.required = ['passed', 'failed'].includes(status.value); }; status.addEventListener('change', sync); sync();
    }

    function archiveForm(session, item) {
        let reason;
        const fields = form(item ? 'Arsipkan test case' : 'Arsipkan sesi', item ? `${path(session)}/cases/${item.id}` : path(session), 'DELETE', () => ({change_reason: nonblank(reason, 'Alasan arsip')}));
        fields.append(node('p', 'Arsip mempertahankan riwayat. Case wajib yang belum lulus tetap membutuhkan pengecualian resmi saat sign-off.', 'uat-muted'));
        reason = field(fields, 'change_reason', 'Alasan arsip', 'textarea'); reason.required = true;
    }

    function signoffForm(session) {
        let decision, approver, external, evidence, reason, exception;
        const fields = form(`Sign-off bisnis: ${session.name}`, `${path(session)}/sign-off`, 'POST', () => {
            if (Boolean(approver.value) === Boolean(external.value.trim())) throw new Error('Pilih approver internal ATAU isi nama approver eksternal.');
            if (decision.value === 'rejected') nonblank(reason, 'Alasan penolakan');
            const data = {decision: decision.value, approver_id: approver.value ? Number(approver.value) : null, external_approver_name: external.value.trim() || null, approval_evidence: nonblank(evidence, 'Bukti persetujuan / penolakan'), reason: reason.value.trim() || null};
            if (exception) data.exception_reason = exception.value.trim() || null;
            return data;
        });
        decision = field(fields, 'decision', 'Keputusan', 'text', {approved: states.approved, rejected: states.rejected});
        approver = people(fields, 'approver_id', 'Approver internal');
        external = field(fields, 'external_approver_name', 'Atau nama approver eksternal'); external.maxLength = 255;
        evidence = field(fields, 'approval_evidence', 'Bukti persetujuan / penolakan bisnis (teks wajib)', 'textarea'); evidence.required = true;
        reason = field(fields, 'reason', 'Alasan penolakan', 'textarea');
        if (['atl', 'manager_it', 'developer'].includes(currentRole)) exception = field(fields, 'exception_reason', 'Pengecualian diterima: alasan jika case wajib belum lulus (manager saja)', 'textarea');
        fields.append(node('p', 'Lulus pengujian tidak otomatis disetujui. Trial harus memenuhi durasi penuh dan kriteria evaluasi. Persetujuan eksternal dicatat sebagai pernyataan oleh pencatat, bukan tanda tangan elektronik.', 'uat-muted'));
        decision.addEventListener('change', () => { reason.required = decision.value === 'rejected'; });
    }

    function uploadForm(session, item) {
        let file;
        const fields = form('Unggah evidence privat', `${path(session)}/evidence`, 'POST', () => {
            const selected = file.files[0];
            if (!selected || selected.size > 10 * 1024 * 1024) throw new Error('Pilih PDF, PNG, JPG, atau TXT maksimum 10 MiB.');
            const data = new FormData(); data.append('evidence_file', selected); if (item) data.append('case_id', String(item.id)); return data;
        });
        file = field(fields, 'evidence_file', 'PDF / PNG / JPG / TXT, maksimum 10 MiB', 'file'); file.required = true; file.accept = '.pdf,.png,.jpg,.jpeg,.txt';
        fields.append(node('p', 'File disimpan privat. Unduhan memerlukan sesi login dan akses ke seluruh sesi UAT.', 'uat-muted'));
    }

    function bugForm(session, item) {
        let assignee, due;
        const activeScope = {...scope};
        const fields = form('Create Bug Fix (Maintenance, High)', `${path(session)}/cases/${item.id}/bug-fix`, 'POST', () => ({assignee_id: Number(assignee.value), category: 'maintenance', priority: 'high', due_date: due.value || null}), async result => {
            if (!result.task_id) return;
            const response = await request(`/tasks/${result.task_id}`);
            if (selectedBoardFilter !== activeScope.prefix || String(selectedSubProjectFilter || 'ALL') !== String(activeScope.subId || 'ALL')) return;
            const task = toPrototypeTask(response.task || response);
            const index = tasks.findIndex(item => String(item.id) === String(task.id));
            if (index < 0) tasks.unshift(task); else tasks[index] = task;
            if (typeof renderSidebarProjectTree === 'function') renderSidebarProjectTree();
            if (typeof renderBoard === 'function') renderBoard();
            if (typeof showToast === 'function') showToast(result.created ? 'Bug Fix dibuat.' : 'Bug Fix sudah ada; tidak dibuat ulang.', 'success');
        });
        assignee = people(fields, 'assignee_id', 'PIC Bug Fix', item.tester_id, item.tester); assignee.required = true;
        due = field(fields, 'due_date', 'Deadline Bug Fix (opsional)', 'date');
        fields.append(node('p', 'Task ditautkan secara idempoten. Task Done tidak meluluskan case atau menyetujui UAT; catat retest secara eksplisit.', 'uat-muted'));
    }

    function info(container, label, value) { const row = node('div'); row.append(node('dt', label), node('dd', text(value))); container.append(row); }

    function render(result) {
        const expanded = new Set(Array.from(body.querySelectorAll('details[data-session][open]')).map(item => item.dataset.session));
        body.replaceChildren();
        const sessions = result.sessions || [];
        panel.querySelector('summary').textContent = `UAT / Trial (${sessions.length})`;
        const toolbar = node('div', null, 'uat-toolbar');
        if (['atl', 'manager_it', 'developer', 'tl'].includes(currentRole)) toolbar.append(button('Tambah sesi', () => sessionForm()));
        toolbar.append(button('Muat ulang', load));
        const filter = field(toolbar, 'milestone_filter', 'Filter milestone', 'text', {'': 'Semua milestone', ...Object.fromEntries(scope.milestones.map(item => [item.id, item.name]))}, milestoneId);
        filter.addEventListener('change', () => { milestoneId = filter.value; load(); });
        const toggle = field(toolbar, 'include_archived', 'Sertakan arsip', 'checkbox', null, archived); toggle.addEventListener('change', () => { archived = toggle.checked; load(); });
        body.append(toolbar, node('p', `${result.scope === 'visible_sessions' ? 'Hanya sesi yang seluruhnya dapat Anda akses.' : 'Sesi dalam lingkup proyek terpilih.'} Eksekusi = case aktif passed/failed; blocked belum selesai. Pass rate = passed / executed; denominator kosong ditampilkan N/A.`, 'uat-muted'));
        body.append(node('p', `Ringkasan: ${sessions.length} sesi | ${sessions.filter(item => item.status === 'approved').length} disetujui | ${sessions.filter(item => item.status === 'ready_for_sign_off').length} menunggu sign-off | ${sessions.filter(item => item.status === 'rejected').length} ditolak`, 'uat-summary'));
        editor = node('div'); body.append(editor);
        if (!sessions.length) body.append(node('p', 'Belum ada sesi UAT / Trial dalam filter ini.', 'uat-muted'));
        sessions.forEach(session => {
            const card = node('details', null, 'uat-card'); card.dataset.session = String(session.id); card.open = expanded.has(String(session.id));
            card.append(node('summary', `${session.name} | ${types[session.type] || session.type} | ${states[session.status] || session.status}${session.archived_at ? ' | Arsip' : ''}`));
            const values = node('dl', null, 'uat-grid uat-values');
            [['Tester / PIC', session.tester?.name], ['Mulai', session.start_date], ['Deadline', session.due_date], ['Deadline awal', session.original_due_date], ['Milestone', scope.milestones.find(item => String(item.id) === String(session.milestone_id))?.name || session.milestone_id], ['Durasi trial (hari penuh)', session.trial_duration_days], ['Eksekusi case aktif', `${session.metrics?.executed ?? 0}/${session.metrics?.total ?? 0} (${percent(session.metrics?.execution_completion_percent)})`], ['Pass rate case aktif', `${session.metrics?.passed ?? 0}/${session.metrics?.executed ?? 0} (${percent(session.metrics?.pass_rate)})`], ['Disetujui', time(session.approved_at)], ['Approver', session.approver?.name || session.external_approver_name], ['Pencatat', session.recorder?.name], ['Penerimaan selesai', time(session.completed_at)]].forEach(([label, value]) => info(values, label, value));
            card.append(values);
            [['Deskripsi', session.description], ['Catatan', session.notes], ['Kriteria evaluasi', session.evaluation_criteria], ['Bukti persetujuan', session.approval_evidence], ['Pengecualian diterima', session.exception_reason]].forEach(([label, value]) => { if (value) card.append(node('p', `${label}: ${value}`, 'uat-text')); });
            const actions = node('div', null, 'uat-toolbar');
            if (session.can_manage) actions.append(button('Ubah / buka kembali', () => sessionForm(session)), button('Tambah case', () => caseForm(session)));
            if (session.can_archive) actions.append(button('Arsipkan sesi', () => archiveForm(session)));
            if (session.can_sign_off) actions.append(button('Sign-off bisnis', () => signoffForm(session)));
            if (session.can_manage && !session.archived_at && !['approved', 'cancelled'].includes(session.status)) actions.append(button('Unggah evidence sesi', () => uploadForm(session)));
            card.append(actions);
            (session.cases || []).forEach(item => {
                const section = node('details', null, 'uat-case'); section.append(node('summary', `${item.required ? 'Wajib' : 'Opsional'} | ${outcomes[item.status] || item.status} | ${item.scenario}${item.archived_at ? ' | Arsip' : ''}`));
                [['Hasil harapan', item.expected_result], ['Tester', item.tester?.name], ['Hasil aktual', item.actual_result], ['Diuji', time(item.tested_at)], ['Bukti', item.evidence], ['Catatan', item.notes]].forEach(([label, value]) => section.append(node('p', `${label}: ${text(value)}`, 'uat-text')));
                if (item.linked_task_id) section.append(button(item.linked_task ? `${item.linked_task.code}: ${item.linked_task.title} (${item.linked_task.status})` : `Task #${item.linked_task_id}`, () => openDetailModal(String(item.linked_task_id))));
                const controls = node('div', null, 'uat-toolbar');
                if (!item.archived_at && session.can_manage) controls.append(button('Ubah case', () => caseForm(session, item)), button('Arsipkan case', () => archiveForm(session, item)));
                if (item.can_execute) {
                    controls.append(button('Catat hasil / retest', () => resultForm(session, item)));
                    if (item.status === 'failed' && session.status !== 'approved') controls.append(button('Create Bug Fix', () => bugForm(session, item)));
                }
                if (!item.archived_at && !session.archived_at && !['approved', 'cancelled'].includes(session.status) && (session.can_manage || item.can_execute)) controls.append(button('Unggah evidence case', () => uploadForm(session, item)));
                section.append(controls);
                const attempts = (session.results || []).filter(result => String(result.case_id) === String(item.id));
                const history = node('details'); history.append(node('summary', `Riwayat eksekusi / retest (${attempts.length})`));
                attempts.forEach(result => history.append(node('p', `${time(result.tested_at)} | ${outcomes[result.status] || result.status} | Tester #${result.tester_id} | Pencatat #${result.actor_id}\nAktual: ${text(result.actual_result)}\nBukti: ${text(result.evidence)}\nCatatan: ${text(result.notes)}`, 'uat-text')));
                section.append(history); card.append(section);
            });
            const evidence = session.attachments || [];
            const files = node('details', null, 'uat-history'); files.append(node('summary', `Evidence privat (${evidence.length})`));
            if (Array.isArray(evidence)) evidence.forEach(file => {
                const link = node('a', `${file.original_name} | ${file.mime} | ${file.size} byte${file.case_id ? ` | Case #${file.case_id}` : ''}`, 'uat-download');
                // Build only the authenticated route, never accept storage/public URLs from metadata.
                if (/^\d+$/.test(String(file.id))) { link.href = `${itflowData.workspace === 'finance' ? '/finance' : ''}/board/api/uat-evidence/${file.id}`; files.append(link); }
            });
            card.append(files);
            const history = node('details', null, 'uat-history'); history.append(node('summary', `Riwayat sesi (${(session.history || []).length})`));
            (session.history || []).forEach(entry => history.append(node('p', `${time(entry.changed_at)} | ${entry.actor_name || 'Sistem / tidak diketahui'}${entry.case_id ? ` | Case #${entry.case_id}` : ''}\n${entry.changed_field}: ${text(entry.old_value)} -> ${text(entry.new_value)}\nAlasan: ${text(entry.reason)}`, 'uat-text')));
            card.append(history); body.append(card);
        });
    }

    async function load() {
        if (!panel) return;
        const current = ++version; abort?.abort(); abort = new AbortController(); const signal = abort.signal;
        const prefix = selectedBoardFilter;
        const subId = selectedSubProjectFilter && selectedSubProjectFilter !== 'ALL' ? String(selectedSubProjectFilter) : '';
        if (scope && (scope.prefix !== prefix || scope.subId !== subId)) milestoneId = '';
        scope = null; panel.hidden = prefix === 'ALL';
        if (panel.hidden) { body.replaceChildren(); return; }
        if (editor) editor.replaceChildren();
        body.setAttribute('aria-busy', 'true'); body.inert = true;
        try {
            const metadata = await request('/meta', {signal}); if (current !== version) return;
            const project = (metadata.projects || []).find(item => item.prefix === prefix); if (!project) throw new Error('Project tidak ditemukan.');
            const query = new URLSearchParams({project_id: String(project.id)}); if (subId) query.set('sub_project_id', subId);
            const milestones = await request(`/milestones?${query}`, {signal}); if (current !== version) return;
            if (milestoneId) query.set('milestone_id', milestoneId); if (archived) query.set('include_archived', '1');
            const result = await request(`/uat-sessions?${query}`, {signal}); if (current !== version) return;
            meta = metadata; scope = {prefix, subId, projectId: project.id, milestones: milestones.milestones || []}; render(result);
        } catch (failure) {
            if (current !== version || failure.name === 'AbortError') return;
            const error = node('p', failure.message, 'uat-error'); error.setAttribute('role', 'alert'); body.replaceChildren(error, button('Coba lagi', load));
        } finally { if (current === version) { body.removeAttribute('aria-busy'); body.inert = false; } }
    }

    function init() {
        const anchor = document.getElementById('milestonesPanel') || document.getElementById('projectPlanningPanel'); if (!anchor) return;
        const style = node('style'); style.textContent = `
            .uat-panel{flex-shrink:0;margin:8px 20px 0;border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#334155;font-size:12px;line-height:1.5;overflow:hidden}.uat-panel[hidden],.dashboard-mode .uat-panel,.chat-mode .uat-panel{display:none!important}.uat-panel>summary{padding:10px 14px;font-weight:700;cursor:pointer}.uat-body{padding:0 14px 14px;max-height:48vh;overflow:auto;overflow-wrap:anywhere}.uat-body[aria-busy=true]{opacity:.65;pointer-events:none}.uat-panel h4{font-weight:700;margin:8px 0}.uat-muted,.uat-values dt{color:#64748b}.uat-toolbar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:10px 0}.uat-button{border:1px solid #cbd5e1;border-radius:8px;padding:6px 10px;cursor:pointer;color:inherit;background:transparent;font:inherit}.uat-primary{background:#4f46e5;color:white;border-color:#4f46e5}.uat-button:disabled{opacity:.5;cursor:wait}.uat-panel :focus-visible{outline:2px solid #6366f1;outline-offset:2px}.uat-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 16px}.uat-field{display:block}.uat-field>span{display:block;font-weight:600;margin-bottom:4px}.uat-field input:not([type=checkbox]),.uat-field select,.uat-field textarea{width:100%;min-width:0;border:1px solid #cbd5e1;border-radius:8px;padding:7px 9px;background:#f8fafc;color:inherit;font:inherit}.uat-field :disabled{opacity:.55}.uat-editor{padding:12px;border:1px solid #a5b4fc;border-radius:10px;margin:10px 0}.uat-card,.uat-case{padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;margin-top:10px}.uat-card>summary,.uat-case>summary{font-weight:700;cursor:pointer}.uat-values{margin:10px 0;grid-template-columns:repeat(3,minmax(0,1fr))}.uat-values dd{margin:2px 0;font-weight:600}.uat-text,.uat-history p{white-space:pre-wrap;margin:8px 0}.uat-history{margin-top:10px}.uat-error{color:#be123c}.uat-download{display:block;color:#4f46e5;text-decoration:underline;margin:8px 0}.uat-summary{font-weight:600}html.dark .uat-panel{background:#0f172a;color:#e2e8f0;border-color:#334155}html.dark .uat-field input:not([type=checkbox]),html.dark .uat-field select,html.dark .uat-field textarea{background:#1e293b;border-color:#475569}html.dark .uat-muted,html.dark .uat-values dt{color:#94a3b8}html.dark .uat-card,html.dark .uat-case,html.dark .uat-button{border-color:#475569}html.dark .uat-download{color:#a5b4fc}html.dark .uat-error{color:#fda4af}@media(max-width:640px){.uat-panel{margin:6px 12px 0}.uat-grid,.uat-values{grid-template-columns:minmax(0,1fr)}.uat-body{max-height:42vh}.uat-editor{padding:8px}}
        `; document.head.append(style);
        panel = node('details', null, 'uat-panel'); panel.id = 'uatPanel'; panel.hidden = true;
        body = node('div', null, 'uat-body'); panel.append(node('summary', 'UAT / Trial'), body); anchor.after(panel);
        const select = selectSidebarScope;
        selectSidebarScope = function (...args) { milestoneId = ''; const result = select.apply(this, args); load(); return result; };
        const original = boardRequest;
        boardRequest = async function (url, method = 'GET', ...args) {
            const result = await original.call(this, url, method, ...args);
            if (method !== 'GET' && /^\/tasks(?:\/|$)/.test(url)) { clearTimeout(timer); timer = setTimeout(load, 80); }
            return result;
        };
        window.addEventListener('uat:scope', event => {
            milestoneId = event.detail?.milestoneId ? String(event.detail.milestoneId) : '';
            panel.open = true; load(); panel.scrollIntoView({block: 'nearest'});
        });
        window.addEventListener('milestones:changed', load);
        load();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
