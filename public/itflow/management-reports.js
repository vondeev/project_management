(function () {
    'use strict';
    const prefix = itflowData.workspace === 'finance' ? '/finance' : '';
    const api = prefix + '/board/api/management-reports';
    const metrics = { task_completion: 'Task completion', on_time_delivery: 'On-time delivery', overdue_task: 'Overdue tasks', project_on_track: 'Projects on track', milestone_on_time: 'Milestones on time', uat_completion: 'UAT / Trial completion' };
    const colors = ['#3b82f6', '#14b8a6', '#f59e0b', '#f43f5e', '#8b5cf6', '#64748b'];
    const state = { initialized: false, report: null, input: null, liveInput: null, meta: null, snapshot: null, section: 'overview', revision: 0, detailRevision: 0, controller: null, detailController: null, focus: null };
    let root;
    const $ = id => document.getElementById(id);
    const node = (tag, text, cls) => { const el = document.createElement(tag); if (text !== undefined && text !== null) el.textContent = String(text); if (cls) el.className = cls; return el; };
    const human = value => String(value ?? '').replace(/_/g, ' ').replace(/\b\w/g, char => char.toUpperCase());
    const number = value => typeof value === 'number' && Number.isFinite(value);
    const pct = value => number(value) ? `${value.toFixed(1)}%` : 'N/A';
    const scalar = value => value === null || value === undefined ? 'N/A' : typeof value === 'boolean' ? (value ? 'Yes' : 'No') : typeof value === 'object' ? 'N/A' : String(value);
    const button = (text, action, cls) => { const el = node('button', text, cls); el.type = 'button'; el.addEventListener('click', action); return el; };
    const empty = (target, message) => { target.replaceChildren(node('p', message, 'mr-empty')); };
    function status(message, error = false) { $('mrStatus').textContent = message; $('mrStatus').dataset.error = String(error); }
    async function request(url, input, signal) {
        const options = { method: input === undefined ? 'GET' : 'POST', credentials: 'same-origin', signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } };
        if (input !== undefined) { options.headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(input); }
        const response = await fetch(url, options);
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || `Request failed (${response.status}).`);
        return data;
    }
    function inputValues() {
        const data = { period: $('mrPeriod').value, project_id: $('mrProject').value || null, sub_project_id: $('mrSubproject').value || null, pic_ids: Array.from($('mrPics').selectedOptions, option => Number(option.value)) };
        if (data.period === 'custom') { data.start_date = $('mrStart').value; data.end_date = $('mrEnd').value; }
        return data;
    }
    function activeInput() { return state.snapshot ? { snapshot_id: state.snapshot } : state.input; }
    function lockFilters(locked) {
        Array.from($('mrFilters').elements).forEach(el => { el.disabled = locked; });
        if (!locked) { const custom = $('mrPeriod').value === 'custom'; $('mrStart').disabled = !custom; $('mrEnd').disabled = !custom; }
        $('mrLive').hidden = !locked;
    }
    function invalidate() {
        state.revision++; state.detailRevision++; state.controller?.abort(); state.detailController?.abort();
        state.report = null; $('mrContent').hidden = true; $('mrSave').disabled = true; $('mrExport').disabled = true;
        if (!$('mrModal').hidden) closeModal();
    }
    async function loadReport(input, snapshotId = null) {
        invalidate();
        const revision = state.revision; const controller = new AbortController(); state.controller = controller;
        state.snapshot = snapshotId; state.input = input; if (!snapshotId) state.liveInput = input; lockFilters(!!snapshotId); root.setAttribute('aria-busy', 'true');
        status(snapshotId ? 'Loading immutable snapshot...' : 'Calculating report...');
        try {
            const data = await request(api, snapshotId ? { snapshot_id: snapshotId } : input, controller.signal);
            if (revision !== state.revision) return;
            if (!data.report?.kpis) throw new Error('The server returned an invalid report.');
            state.report = data.report;
            if (!snapshotId) state.input = { ...input, period: 'custom', start_date: data.report.period.start_date, end_date: data.report.period.end_date, cutoff: data.report.period.cutoff };
            renderReport(); status(''); $('mrContent').hidden = false; $('mrExport').disabled = false; $('mrSave').disabled = !!snapshotId;
        } catch (error) { if (error.name !== 'AbortError' && revision === state.revision) { status(error.message, true); $('mrContext').textContent = 'Report unavailable. No previous results are displayed.'; } }
        finally { if (revision === state.revision) root.setAttribute('aria-busy', 'false'); }
    }
    function fillSelect(id, rows, title) {
        const select = $(id); const selected = select.value; select.replaceChildren();
        if (title) { const option = node('option', title); option.value = ''; select.append(option); }
        (Array.isArray(rows) ? rows : []).forEach(row => { const option = node('option', row.name || row.label || `#${row.id}`); option.value = row.id; select.append(option); });
        select.value = selected;
    }
    function fillSubprojects() {
        const rows = state.meta?.sub_projects || [];
        fillSelect('mrSubproject', rows.filter(row => !$('mrProject').value || String(row.project_id) === $('mrProject').value), 'All sub-projects');
    }
    async function loadMeta() {
        const data = await request(`${api}/meta`); state.meta = data.meta || data;
        fillSelect('mrProject', state.meta.projects, 'All projects'); fillSubprojects(); fillSelect('mrPics', state.meta.users, null);
        const presets = state.meta.presets;
        $('mrPeriod').replaceChildren();
        (Array.isArray(presets) ? presets.map(value => typeof value === 'string' ? { key: value, label: ({ mtd: 'Month to date', ytd: 'Year to date' })[value] || human(value) } : value) : Object.entries(presets || {}).map(([key, value]) => ({ key, label: typeof value === 'string' ? value : value.label }))).forEach(preset => {
            const option = node('option', preset.label || human(preset.key || preset.value)); option.value = preset.key || preset.value; $('mrPeriod').append(option);
        });
        if (!$('mrPeriod').options.length) throw new Error('Reporting periods are unavailable.');
        $('mrPeriod').value = 'mtd';
        lockFilters(false);
    }
    function periodText(period) { return period ? `${period.start_date} to ${period.end_date}` : 'Period unavailable'; }
    function renderReport() {
        const report = state.report;
        if (state.snapshot) {
            $('mrStart').value = report.period?.start_date || ''; $('mrEnd').value = report.period?.end_date || ''; $('mrPeriod').value = 'custom';
            $('mrProject').value = report.filters?.project_id || ''; fillSubprojects(); $('mrSubproject').value = report.filters?.sub_project_id || '';
            Array.from($('mrPics').options).forEach(option => { option.selected = (report.filters?.pic_ids || []).map(String).includes(option.value); });
        } else { $('mrStart').value = report.period?.start_date || ''; $('mrEnd').value = report.period?.end_date || ''; }
        const filters = report.filters || {};
        const filterText = [filters.project_id ? label('projects', filters.project_id) : 'All projects', filters.sub_project_id ? label('sub_projects', filters.sub_project_id) : 'All sub-projects', filters.pic_ids?.length ? filters.pic_ids.map(id => label('users', id)).join(', ') : 'All PICs'].join(' / ');
        $('mrContext').textContent = `${state.snapshot ? `Stored snapshot #${state.snapshot} (immutable)` : 'Live calculation'} | ${periodText(report.period)} | Cutoff ${report.period?.cutoff || 'N/A'} (${report.period?.timezone || 'UTC'}) | ${filterText}`;
        const quality = report.quality?.status || 'unavailable';
        $('mrQuality').replaceChildren(node('strong', `Data quality: ${human(quality)}${report.provisional ? ' | Provisional period' : ''}`), node('span', ' · N/A means no eligible denominator or unavailable history, never zero. Partial results are not a complete historical reconstruction.'));
        const cards = $('mrCards'); cards.replaceChildren();
        Object.entries(metrics).forEach(([key, label]) => {
            const metric = report.kpis[key]; if (!metric) return;
            const card = node('article', null, 'mr-card'); const top = node('div', null, 'mr-card-top');
            const met = metric.target_met; top.append(node('h2', label), node('span', met === true ? 'Target met' : met === false ? 'Below target' : 'Not assessed', `mr-pill ${met === true ? 'good' : met === false ? 'warn' : ''}`));
            const value = node('div', pct(metric.value), 'mr-card-value'); value.append(node('small', `${scalar(metric.numerator)} / ${scalar(metric.denominator)} eligible`));
            const info = node('div', null, 'mr-card-info'); const change = report.changes?.[key];
            info.append(node('span', `Target ${metric.target?.operator || ''} ${pct(metric.target?.value)}`), node('span', number(change) ? `${change > 0 ? '+' : ''}${change.toFixed(1)} pp vs previous` : 'Previous comparison: N/A'));
            const qualityLine = node('div', `Quality: ${human(metric.quality?.status || 'unavailable')}`, 'mr-card-quality');
            const reasons = (metric.quality?.reasons || []).map(reason => `${human(reason.code)}: ${reason.count ?? ''}`).join('; ');
            qualityLine.title = reasons; if (reasons) qualityLine.append(document.createTextNode(` · ${reasons}`));
            const definition = report.definitions?.[key]; if (definition) card.title = `${definition.numerator} / ${definition.denominator}. ${definition.targets}`;
            const links = node('div', null, 'mr-card-links');
            links.append(button('Actual details', () => metricDetails(key, 'numerator')), button('Eligible details', () => metricDetails(key, 'denominator')));
            card.append(top, value, info, qualityLine, links); cards.append(card);
        });
        $('mrFootnote').textContent = `Generated ${report.generated_at || 'N/A'} | Calculation ${report.calculation_version || 'N/A'} | ${state.snapshot ? 'Frozen snapshot facts. ' : ''}${report.presentation?.labels_basis === 'stored_snapshot_labels' ? 'Stored snapshot labels.' : 'Names are current lookup labels, not historical facts.'} ${state.snapshot ? 'IDs do not open current task records.' : 'Task links open current Board records.'}`;
        selectSection(state.section);
    }
    function panel(title, subtitle) { const el = node('section', null, 'mr-panel'); const head = node('div', null, 'mr-panel-heading'); const text = node('div'); text.append(node('h2', title)); if (subtitle) text.append(node('p', subtitle)); head.append(text); el.append(head); return el; }
    function svgElement(tag, attributes, text) {
        const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attributes || {}).forEach(([key, value]) => el.setAttribute(key, String(value)));
        if (text !== undefined) el.textContent = String(text); return el;
    }
    function svgChart(label, height) { const svg = svgElement('svg', { viewBox: `0 0 440 ${height}`, role: 'img', 'aria-label': label }); svg.append(svgElement('title', {}, label)); return svg; }
    function chartWrap(svg) { const wrap = node('div', null, 'mr-chart'); wrap.append(svg); return wrap; }
    function trendChart() {
        const box = panel('Previous / Current Comparison', 'Two period points only, not a daily trend. Values are percentages; pp changes appear on each KPI card.');
        const svg = svgChart('Previous and current reporting period KPI comparison, percent', 232);
        [0, 25, 50, 75, 100].forEach(value => { const y = 170 - value * 1.35; svg.append(svgElement('line', { x1: 40, y1: y, x2: 400, y2: y, class: 'mr-grid-line' }), svgElement('text', { x: 4, y: y + 4 }, `${value}%`)); });
        const legend = node('div', null, 'mr-legend'); let available = false;
        Object.entries(metrics).forEach(([key, label], index) => {
            const previous = state.report.previous_period?.kpis?.[key]?.value; const current = state.report.kpis[key]?.value;
            if (number(previous) && number(current)) { available = true; svg.append(svgElement('line', { x1: 95, y1: 170 - previous * 1.35, x2: 345, y2: 170 - current * 1.35, stroke: colors[index], 'stroke-width': 2 })); }
            [[95, previous, 'Previous'], [345, current, 'Current']].forEach(([x, value, period]) => { if (!number(value)) return; available = true; const circle = svgElement('circle', { cx: x, cy: 170 - value * 1.35, r: 4, fill: colors[index] }); circle.append(svgElement('title', {}, `${label} / ${period}: ${pct(value)}`)); svg.append(circle); });
            const item = node('span'); const swatch = node('i'); swatch.style.background = colors[index]; item.append(swatch, document.createTextNode(label)); legend.append(item);
        });
        svg.append(svgElement('text', { x: 95, y: 195, 'text-anchor': 'middle' }, 'Previous period'), svgElement('text', { x: 345, y: 195, 'text-anchor': 'middle' }, 'Current period'));
        if (available) box.append(chartWrap(svg), legend); else box.append(node('p', 'No comparable values are available for these periods.', 'mr-empty'));
        const values = node('div', null, 'mr-table-scroll'); const table = node('table', null, 'mr-table'); const head = node('thead'); const tr = node('tr'); ['KPI', 'Previous', 'Current'].forEach(label => tr.append(node('th', label))); head.append(tr); const body = node('tbody');
        Object.entries(metrics).forEach(([key, label]) => { const row = node('tr'); [label, pct(state.report.previous_period?.kpis?.[key]?.value), pct(state.report.kpis[key]?.value)].forEach(value => row.append(node('td', value))); body.append(row); });
        table.append(head, body); values.append(table); box.append(values); return box;
    }
    function distribution(title, rows) {
        const box = panel(title, 'Counts supplied by the reporting engine.');
        if (!Array.isArray(rows) || !rows.length) { box.append(node('p', 'No distribution data for this scope.', 'mr-empty')); return box; }
        const maximum = Math.max(1, ...rows.map(row => number(row.value) ? row.value : 0));
        const svg = svgChart(title, Math.max(130, rows.length * 35 + 25));
        rows.forEach((row, index) => { const y = index * 35 + 12; svg.append(svgElement('text', { x: 0, y: y + 11 }, row.label || human(row.key)), svgElement('rect', { x: 130, y, width: Math.max(0, (row.value || 0) / maximum * 255), height: 17, rx: 3, fill: colors[index % colors.length] }), svgElement('text', { x: 395, y: y + 12, class: 'mr-chart-value' }, scalar(row.value))); });
        box.append(chartWrap(svg)); return box;
    }
    function progressChart(rows) {
        const box = panel('Planned / Actual Progress', 'Backend-calculated project progress. Missing baselines remain N/A.');
        if (!Array.isArray(rows) || !rows.length) { box.append(node('p', 'No progress data for this scope.', 'mr-empty')); return box; }
        const svg = svgChart('Project planned and actual progress percentages', rows.length * 63 + 30);
        rows.forEach((row, index) => { const y = 18 + index * 63; svg.append(svgElement('text', { x: 0, y }, row.label || `Project #${row.id}`)); [[row.planned, '#64748b', 8, 'Planned'], [row.actual, '#3b82f6', 26, 'Actual']].forEach(([value, color, offset, name]) => { if (number(value)) svg.append(svgElement('rect', { x: 60, y: y + offset, width: Math.max(0, Math.min(100, value)) * 2.9, height: 12, rx: 2, fill: color })); svg.append(svgElement('text', { x: 0, y: y + offset + 10 }, name), svgElement('text', { x: 360, y: y + offset + 10 }, pct(value))); }); });
        box.append(chartWrap(svg)); return box;
    }
    function overview() {
        const target = $('mrSection'); target.replaceChildren(); const charts = state.report.charts || {};
        const summary = node('div', null, 'mr-summary'); [['task_target_count', 'Eligible tasks'], ['task_done_count', 'Completed tasks'], ['overdue_count', 'Open overdue'], ['completed_late_count', 'Completed late']].forEach(([key, title]) => { const item = node('div'); item.append(node('span', title), node('strong', scalar(state.report.summary?.[key]))); summary.append(item); }); target.append(summary);
        const counts = values => Object.entries(values || {}).map(([key, value]) => ({ label: human(key), value }));
        const grid = node('div', null, 'mr-chart-grid'); grid.append(trendChart(), distribution('Task Status Distribution', counts(charts.task_distribution?.counts)), distribution('Project Health Distribution', counts(charts.health_counts)), progressChart((charts.planned_actual || []).map(row => ({ ...row, label: label('projects', row.id) })))); target.append(grid);
        const actions = node('div', null, 'mr-section-actions'); actions.style.marginTop = '12px'; actions.append(button('Overdue follow-up', () => sectionDetails('overdue', 'Overdue follow-up')), button('Completed late', () => metricDetails('overdue_task', 'completed_late')), button('Project summary', () => selectSection('projects')), button('Sub-project summary', () => sectionDetails('subprojects', 'Sub-project summary'))); target.append(actions);
    }
    function selectSection(section, focus = false) {
        if (!state.report) return;
        state.section = section; state.detailRevision++; state.detailController?.abort();
        Array.from($('mrTabs').querySelectorAll('[role="tab"]')).forEach(tab => { const active = tab.dataset.section === section; tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1; if (active && focus) tab.focus(); });
        $('mrSection').setAttribute('aria-labelledby', `mrTab-${section}`);
        if (section === 'overview') overview(); else {
            const target = $('mrSection'); const box = panel($(`mrTab-${section}`).textContent, 'Historical facts at the selected cutoff. Details are paginated on the server.'); target.replaceChildren(box);
            if (section === 'projects') { const actions = node('div', null, 'mr-section-actions'); actions.append(button('Sub-project summary', () => sectionDetails('subprojects', 'Sub-project summary'))); box.append(actions); }
            if (section === 'tasks') { const actions = node('div', null, 'mr-section-actions'); actions.append(button('Overdue follow-up', () => sectionDetails('overdue', 'Overdue follow-up'))); box.append(actions); }
            const rows = node('div'); box.append(rows); loadDetails({ section }, rows, 1);
        }
    }
    function label(kind, id) {
        if (id === null || id === undefined) return 'Unassigned';
        const maps = state.report?.presentation?.labels || {};
        const map = maps[kind]; const found = Array.isArray(map) ? map.find(row => String(row.id) === String(id)) : map?.[id];
        return (typeof found === 'string' ? found : found?.name) || `${human(kind).replace(/s$/, '')} #${id}`;
    }
    function rowValue(row, key) {
        if (key === 'name') return row.name || row.title || row.label || row.code || `${human(row.entity_type || row.type || 'Record')} #${row.id ?? row.pic_id ?? ''}`;
        if (key === 'project') return row.project_name || label('projects', row.project_id);
        if (key === 'subproject') return row.sub_project_name || (row.sub_project_id ? label('sub_projects', row.sub_project_id) : 'General');
        if (key === 'pic') return row.pic_name || row.owner_name || row.assignee_name || label('users', row.assignee_id ?? row.owner_id ?? row.tester_id ?? row.pic_id);
        if (key === 'health') return human(row.health?.effective || row.health_status || 'not_assessed');
        if (key === 'planned' || key === 'actual') return pct(row.progress?.[key] ?? row[key]);
        if (key === 'status') return human(row.status || row.lifecycle_status || 'unknown');
        return scalar(row[key]);
    }
    function renderTable(target, response, selection, page) {
        target.replaceChildren();
        const rows = response.data;
        if (!Array.isArray(rows) || !rows.length) { empty(target, 'No eligible records for this period and filter scope.'); return; }
        const section = selection.section || (selection.metric === 'project_on_track' ? 'projects' : selection.metric === 'milestone_on_time' ? 'milestones' : selection.metric === 'uat_completion' ? 'uat' : 'tasks');
        const columns = section === 'pics' ? [['name', 'PIC'], ['task_count', 'Tasks'], ['done_task_count', 'Done'], ['overdue_task_count', 'Overdue'], ['milestone_count', 'Milestones'], ['uat_count', 'UAT / Trial']] : section === 'subprojects' ? [['name', 'Sub-project'], ['project', 'Project'], ['task_count', 'Tasks'], ['milestone_count', 'Milestones'], ['uat_count', 'UAT / Trial'], ['planned', 'Planned'], ['actual', 'Actual']] : section === 'projects' ? [['name', 'Project'], ['pic', 'Owner'], ['status', 'Lifecycle'], ['health', 'Health'], ['planned', 'Planned'], ['actual', 'Actual']] : [['name', 'Record'], ['project', 'Project'], ['subproject', 'Sub-project'], ['pic', 'PIC'], ['status', 'Status'], ['due_date', 'Deadline'], ['completed_at', 'Completed / Accepted']];
        const scroll = node('div', null, 'mr-table-scroll'); scroll.tabIndex = 0; scroll.setAttribute('aria-label', 'Scrollable report table'); const table = node('table', null, 'mr-table'); const caption = node('caption', `${human(section)} report details`); caption.className = 'sr-only'; const head = node('thead'); const tr = node('tr'); columns.forEach(([, title]) => { const th = node('th', title); th.scope = 'col'; tr.append(th); }); head.append(tr); const body = node('tbody');
        rows.forEach(row => { const tr = node('tr'); columns.forEach(([key]) => { const td = node('td'); const names = { tasks: 'tasks', overdue: 'tasks', projects: 'projects', subprojects: 'sub_projects', pics: 'users', milestones: 'milestones', uat: 'uat_sessions' }; const value = key === 'name' ? label(names[section], row.id) : rowValue(row, key); const id = row.task_id || row.id;
            if (key === 'name' && ['tasks', 'overdue'].includes(section) && !state.snapshot && Number.isInteger(Number(id)) && Number(id) > 0) { const link = button(value, () => { if (typeof window.openDetail === 'function') { if (!$('mrModal').hidden) closeModal(); window.openDetail(Number(id)); } else status('Current task details are unavailable in this view.', true); }); link.setAttribute('aria-label', `Open current task: ${value}`); td.append(link); }
            else td.textContent = value; tr.append(td); }); body.append(tr); });
        table.append(caption, head, body); scroll.append(table); target.append(scroll);
        const current = Number(response.current_page) || page; const last = Number(response.last_page) || 1;
        const footer = node('div', null, 'mr-pagination'); footer.append(node('span', `Page ${current} of ${last} | ${scalar(response.total)} records`)); const controls = node('div'); const previous = button('Previous', () => loadDetails(selection, target, current - 1)); previous.disabled = current <= 1; const next = button('Next', () => loadDetails(selection, target, current + 1)); next.disabled = current >= last; controls.append(previous, next); footer.append(controls); target.append(footer);
    }
    async function loadDetails(selection, target, page) {
        const revision = ++state.detailRevision; state.detailController?.abort(); const controller = new AbortController(); state.detailController = controller;
        empty(target, 'Loading report details...'); target.setAttribute('aria-busy', 'true');
        try { const data = await request(`${api}/details`, { ...activeInput(), ...selection, page, per_page: 20 }, controller.signal); if (revision === state.detailRevision && state.report) { if (data.presentation?.labels) state.report.presentation = { ...state.report.presentation, ...data.presentation }; renderTable(target, data, selection, page); } }
        catch (error) { if (error.name !== 'AbortError' && revision === state.detailRevision) empty(target, `Unable to load details: ${error.message}`); }
        finally { if (revision === state.detailRevision) target.setAttribute('aria-busy', 'false'); }
    }
    function openModal(title) {
        state.focus = document.activeElement; $('mrModalTitle').textContent = title; $('mrModalContext').textContent = state.snapshot ? `Stored snapshot #${state.snapshot}. Immutable facts; ${state.report?.presentation?.labels_basis === 'stored_snapshot_labels' ? 'stored snapshot labels' : 'names are current lookup labels, not historical facts'}. Record IDs do not link to current Board data.` : 'Live report drilldown. Names are current lookup labels; task links open current data.';
        $('mrModalBody').replaceChildren(); $('mrModal').hidden = false; $('mrFilters').inert = true; $('mrContent').inert = true; $('mrModalClose').focus();
    }
    function closeModal() { state.detailRevision++; state.detailController?.abort(); $('mrModal').hidden = true; $('mrFilters').inert = false; $('mrContent').inert = false; if (state.focus?.isConnected) state.focus.focus(); }
    function metricDetails(metric, bucket) { openModal(`${metrics[metric]} / ${bucket === 'numerator' ? 'Actual' : bucket === 'completed_late' ? 'Completed late (not open overdue)' : 'Eligible population'}`); loadDetails({ metric, bucket }, $('mrModalBody'), 1); }
    function sectionDetails(section, title) { openModal(title); loadDetails({ section }, $('mrModalBody'), 1); }
    async function snapshots(page = 1) {
        openModal('Saved snapshots'); const target = $('mrModalBody'); empty(target, 'Loading saved snapshots...');
        const revision = ++state.detailRevision; state.detailController?.abort(); const controller = new AbortController(); state.detailController = controller;
        try { const data = await request(`${api}/meta?page=${page}`, undefined, controller.signal); if (revision !== state.detailRevision) return; const meta = data.meta || data; const list = meta.snapshots || {}; const rows = list.data || []; target.replaceChildren();
            if (!rows.length) { empty(target, 'No saved snapshots yet. Save a live report to preserve its facts and filter scope.'); return; }
            rows.forEach(snapshot => { const row = node('div', null, 'mr-snapshot-row'); const text = node('div'); text.append(node('strong', `Snapshot #${snapshot.id}`), node('span', `${snapshot.period_start || snapshot.period?.start_date || ''} to ${snapshot.period_end || snapshot.period?.end_date || ''} | ${snapshot.generated_at || ''}`, 'mr-muted')); row.append(text, button('Read snapshot', () => { closeModal(); loadReport(null, snapshot.id); })); target.append(row); });
            const pager = node('div', null, 'mr-pagination'); pager.append(node('span', `Page ${list.current_page} of ${list.last_page} | ${list.total} snapshots`)); const previous = button('Previous', () => snapshots(page - 1)); previous.disabled = page <= 1; const next = button('Next', () => snapshots(page + 1)); next.disabled = page >= list.last_page; pager.append(previous, next); target.append(pager);
        } catch (error) { if (error.name !== 'AbortError' && revision === state.detailRevision) empty(target, error.message); }
    }
    async function saveSnapshot() {
        if (!state.report || state.snapshot) return;
        const revision = state.revision; $('mrSave').disabled = true; status('Saving immutable snapshot...');
        try { const data = await request(`${api}/snapshots`, { ...state.input, period: 'custom', start_date: state.report.period.start_date, end_date: state.report.period.end_date, cutoff: state.report.period.cutoff }); if (revision !== state.revision) return; const id = data.snapshot?.id; if (!id) throw new Error('Snapshot saved without a readable identifier.'); await loadReport(null, id); }
        catch (error) { if (revision === state.revision) { status(error.message, true); $('mrSave').disabled = false; } }
    }
    function exportReport() {
        if (!state.report) return;
        const form = node('form'); form.method = 'POST'; form.action = `${api}/export`; form.hidden = true;
        const values = { ...activeInput(), _token: document.querySelector('meta[name="csrf-token"]')?.content || '' };
        Object.entries(values).forEach(([key, value]) => { if (value === null || value === undefined) return; (Array.isArray(value) ? value : [value]).forEach(item => { const input = node('input'); input.type = 'hidden'; input.name = Array.isArray(value) ? `${key}[]` : key; input.value = String(item); form.append(input); }); });
        document.body.append(form); form.submit(); form.remove();
    }
    async function init() {
        root = $('managementReportsView'); if (!root) return; root.hidden = false;
        if (state.initialized) return; state.initialized = true;
        $('mrFilters').addEventListener('submit', event => { event.preventDefault(); loadReport(inputValues()); });
        $('mrFilters').addEventListener('change', event => { if (state.snapshot) return; invalidate(); if (event.target.id === 'mrProject') { $('mrSubproject').value = ''; fillSubprojects(); } lockFilters(false); status('Filters changed. Apply filters to calculate a new report.'); });
        $('mrTabs').addEventListener('click', event => { const tab = event.target.closest('[data-section]'); if (tab) selectSection(tab.dataset.section); });
        $('mrTabs').addEventListener('keydown', event => { if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return; const tabs = Array.from($('mrTabs').querySelectorAll('[role="tab"]')); const index = tabs.indexOf(document.activeElement); if (index < 0) return; event.preventDefault(); const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length; selectSection(tabs[next].dataset.section, true); });
        $('mrModalClose').addEventListener('click', closeModal); $('mrModal').addEventListener('click', event => { if (event.target === $('mrModal')) closeModal(); });
        $('mrModal').addEventListener('keydown', event => { if (event.key === 'Escape') { event.preventDefault(); closeModal(); } if (event.key === 'Tab') { const elements = Array.from($('mrModal').querySelectorAll('button:not(:disabled), [tabindex="0"], a[href], input:not(:disabled), select:not(:disabled)')); const first = elements[0]; const last = elements[elements.length - 1]; if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); } else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); } } });
        $('mrSnapshots').addEventListener('click', () => snapshots()); $('mrSave').addEventListener('click', saveSnapshot); $('mrExport').addEventListener('click', exportReport); $('mrLive').addEventListener('click', () => {
            const input = state.liveInput || { period: 'mtd', project_id: null, sub_project_id: null, pic_ids: [] }; state.snapshot = null;
            $('mrPeriod').value = input.period; $('mrProject').value = input.project_id || ''; fillSubprojects(); $('mrSubproject').value = input.sub_project_id || ''; $('mrStart').value = input.start_date || ''; $('mrEnd').value = input.end_date || '';
            Array.from($('mrPics').options).forEach(option => { option.selected = (input.pic_ids || []).map(String).includes(option.value); }); lockFilters(false); loadReport(input);
        });
        status('Loading report filters...');
        try { await loadMeta(); await loadReport(inputValues()); } catch (error) { status(error.message, true); const retry = button('Retry loading filters', async () => { retry.disabled = true; try { await loadMeta(); await loadReport(inputValues()); } catch (failure) { status(failure.message, true); retry.disabled = false; $('mrStatus').append(retry); } }); $('mrStatus').append(retry); }
    }
    function leaveReports() {
        if (!$('managementReportsView')) return;
        document.body.classList.remove('report-mode'); $('managementReportsView').hidden = true; $('navReportsBtn')?.removeAttribute('aria-current');
        if (!$('mrModal').hidden) closeModal();
    }
    function showReports(updateUrl = true) {
        if (!$('managementReportsView')) return;
        if (typeof window.hideChatWorkspace === 'function') window.hideChatWorkspace(false);
        document.body.classList.remove('dashboard-mode', 'chat-mode'); document.body.classList.add('report-mode');
        if ($('itflowBoardToolbar')) $('itflowBoardToolbar').hidden = true;
        if ($('itflowBoardContent')) $('itflowBoardContent').hidden = true;
        $('navDashboardBtn')?.removeAttribute('aria-current'); $('navChatBtn')?.removeAttribute('aria-current'); $('navReportsBtn')?.setAttribute('aria-current', 'page');
        if ($('activeScopeTitle')) $('activeScopeTitle').textContent = 'Management Reports';
        if (updateUrl && !window.location.pathname.startsWith(prefix + '/management-reports')) window.history.pushState({ reports: true }, '', prefix + '/management-reports');
        init();
    }
    function navigation() {
        if (!$('managementReportsView')) return;
        ['setWorkspaceView', 'showChatWorkspace', 'selectSidebarScope'].forEach(name => { const original = window[name]; if (typeof original !== 'function') return; window[name] = function (...args) { const wasReports = document.body.classList.contains('report-mode'); leaveReports(); if (wasReports && name === 'selectSidebarScope' && typeof window.setWorkspaceView === 'function') window.setWorkspaceView(false); return original.apply(this, args); }; });
        $('navReportsBtn')?.addEventListener('click', event => { event.preventDefault(); showReports(); });
        $('navAllBoardsBtn')?.addEventListener('click', () => { if (document.body.classList.contains('report-mode')) { leaveReports(); if (typeof window.setWorkspaceView === 'function') window.setWorkspaceView(false); } });
        window.addEventListener('popstate', () => { if (window.location.pathname.startsWith(prefix + '/management-reports')) showReports(false); else leaveReports(); });
        if (window.location.pathname.startsWith(prefix + '/management-reports')) showReports(false);
    }
    window.initManagementReports = showReports;
    window.showManagementReports = showReports;
    if (typeof module !== 'undefined' && module.exports) module.exports = { pct, human, scalar };
    if (typeof document !== 'undefined') { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', navigation, { once: true }); else navigation(); }
})();
