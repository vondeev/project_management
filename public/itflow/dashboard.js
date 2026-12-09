const api = (itflowData.workspace === 'finance' ? '/finance' : '') + '/dashboard/api';
const periods = {today:'Hari Ini', '7d':'7 Hari', mtd:'MTD', ytd:'YTD', all:'Semua'};
const labels = {new:'Task Baru', done:'Task Selesai', overdue:'Overdue', critical:'Critical Terbuka'};
let activePeriod = 'all';
let requestVersion = 0;

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[char]));
}
function taskRows(items, followUp = false) {
    if (!items.length) return `<tr><td colspan="${followUp ? 6 : 5}">Tidak ada task pada rentang ini.</td></tr>`;
    return items.map(task => `<tr data-task-id="${task.id}" tabindex="0" title="Buka detail ${escapeHtml(task.code)}"><td>${escapeHtml(task.code)}</td><td>${escapeHtml(task.title)}</td><td>${escapeHtml(task.pic)}</td><td>${escapeHtml(task.project)}</td><td>${escapeHtml(task.due_date || '-')}</td>${followUp ? `<td>${task.overdue ? '<span class="tag">Overdue</span>' : ''}${task.critical ? '<span class="tag critical">Critical</span>' : ''}</td>` : ''}</tr>`).join('');
}
function enableTaskLinks(container) {
    container.querySelectorAll('[data-task-id]').forEach(row => {
        const open = () => { location.href = `${itflowData.workspace === 'finance' ? '/finance' : ''}/board?task=${encodeURIComponent(row.dataset.taskId)}`; };
        row.addEventListener('click', open);
        row.addEventListener('keydown', event => { if (event.key === 'Enter') open(); });
    });
}
function buildHeatmap(series) {
    const days = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    const pad = n => String(n).padStart(2, '0');
    const weeks = new Map();
    series.forEach(point => {
        const date = new Date(point.date);
        if (isNaN(date)) return;
        const dow = (date.getDay() + 6) % 7;
        const start = new Date(date); start.setDate(date.getDate() - dow);
        const key = `${start.getFullYear()}-${pad(start.getMonth() + 1)}-${pad(start.getDate())}`;
        if (!weeks.has(key)) weeks.set(key, Array(7).fill(0));
        weeks.get(key)[dow] += Number(point.done) || 0;
    });
    const keys = [...weeks.keys()].sort().slice(-12);
    if (!keys.length) return [];
    return days.map((name, i) => ({name, data: keys.map(key => ({x: `${key.slice(8)}/${key.slice(5, 7)}`, y: weeks.get(key)[i]}))})).reverse();
}
function buildChartData(data) {
    const series = data.series || [];
    const workload = (data.workload || []).map(row => ({pic_id: row.pic_id, name: row.pic, todo: row.todo, progress: row.in_progress, resolved: row.done}));
    const sum = key => workload.reduce((total, row) => total + row[key], 0);
    const followUp = data.follow_up || [];
    const projects = {};
    followUp.forEach(task => { projects[task.project || '-'] = (projects[task.project || '-'] || 0) + 1; });
    return {
        flow: {labels: series.map(point => point.label), created: series.map(point => point.new), done: series.map(point => point.done)},
        workload,
        status: {'To Do': sum('todo'), 'In Progress': sum('progress'), 'Resolved': sum('resolved')},
        priority: {
            'Overdue': followUp.filter(task => task.overdue && !task.critical).length,
            'Critical': followUp.filter(task => task.critical && !task.overdue).length,
            'Overdue + Critical': followUp.filter(task => task.overdue && task.critical).length
        },
        projects: Object.entries(projects).map(([name, count]) => ({name, count})),
        heatmap: buildHeatmap(series)
    };
}
async function loadDashboard() {
    const version = ++requestVersion;
    const error = document.getElementById('dashboardError'); error.hidden = true;
    document.querySelectorAll('#dashboardCards strong').forEach(count => count.textContent = '...');
    try {
        const response = await fetch(`${api}?period=${activePeriod}`, {headers:{Accept:'application/json'}});
        if (!response.ok) throw new Error('Dashboard tidak dapat dimuat. Silakan coba lagi.');
        const data = await response.json();
        if (version !== requestVersion) return;
        document.getElementById('dashboardRange').textContent = data.range;
        const historyNote = document.getElementById('dashboardHistoryNote');
        historyNote.hidden = !data.historical_done_without_date;
        historyNote.textContent = data.historical_done_without_date ? `${data.historical_done_without_date} task Done historis belum memiliki tanggal selesai. Task tersebut tidak masuk hitungan Task Selesai atau grafik Arus Task; tidak ada tanggal selesai yang ditebak.` : '';
        document.querySelectorAll('#dashboardCards button').forEach(card => card.querySelector('strong').textContent = data.counts[card.dataset.list]);
        if (window.renderDashboardCharts) window.renderDashboardCharts(buildChartData(data));
        const followUp = document.getElementById('dashboardFollowup'); followUp.innerHTML = taskRows(data.follow_up, true); enableTaskLinks(followUp);
    } catch (cause) { if (version === requestVersion) { error.textContent = cause.message; error.hidden = false; } }
}
document.querySelectorAll('#dashboardPeriods button').forEach(button => button.addEventListener('click', () => {
    activePeriod = button.dataset.period;
    document.querySelectorAll('#dashboardPeriods button').forEach(item => item.classList.toggle('active', item === button));
    loadDashboard();
}));


async function openTaskList({key, picId, title}) {
    const period = activePeriod;
    const dialog = document.getElementById('dashboardListDialog');
    document.getElementById('dashboardListTitle').textContent = title || labels[key];
    document.getElementById('dashboardListCount').textContent = `${periods[period]} · Memuat...`;
    document.getElementById('dashboardListBody').innerHTML = '';
    dialog.showModal();
    try {
        const response = await fetch(`${api}?period=${period}&${picId ? `workload=1&pic=${encodeURIComponent(picId)}` : `list=${key}`}`, {headers:{Accept:'application/json'}});
        if (!response.ok) throw new Error('Daftar tidak dapat dimuat.');
        const data = await response.json();
        if (!dialog.open) return;
        document.getElementById('dashboardListCount').textContent = `${periods[period]} · ${data.count} task`;
        const body = document.getElementById('dashboardListBody'); body.innerHTML = taskRows(data.tasks); enableTaskLinks(body);
    } catch (cause) { document.getElementById('dashboardListCount').textContent = cause.message; }
}
document.querySelectorAll('#dashboardCards button').forEach(button => button.addEventListener('click', () => openTaskList({key: button.dataset.list})));
document.getElementById('dashboardListClose').addEventListener('click', () => document.getElementById('dashboardListDialog').close());
