<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600;700&display=swap">
<style>
/* ===== TOKEN TEMA (light default, dark lewat data-theme="dark") ===== */
#atlDashboard,#dashboardListDialog{
  --bg:#f1f4f9; --panel:#ffffff; --bar:#f8fafc; --line:#e3e8ef; --line2:#eef1f6; --row:#f9fbfd; --hover:#eef2ff;
  --txt:#1e293b; --strong:#0f172a; --muted:#64748b;
  --accent:#4f46e5; --on-accent:#fff; --warn:#b7791f;
  --up:#059669; --down:#dc2626; --blue:#0284c7; --cyan:#0891b2; --violet:#7c3aed;
  --shadow:0 1px 2px rgba(15,23,42,.05),0 8px 24px -14px rgba(15,23,42,.18);
}
#atlDashboard[data-theme="dark"],#dashboardListDialog[data-theme="dark"]{
  --bg:#0b1220; --panel:#111827; --bar:#151d2e; --line:#243049; --line2:#1a2438; --row:#0f1626; --hover:#1b2140;
  --txt:#e2e8f0; --strong:#f8fafc; --muted:#8392a8;
  --accent:#818cf8; --on-accent:#0b1220; --warn:#d9a441;
  --up:#34d399; --down:#f87171; --blue:#38bdf8; --cyan:#22d3ee; --violet:#a78bfa;
  --shadow:0 1px 2px rgba(0,0,0,.4),0 10px 30px -16px rgba(0,0,0,.6);
}
#atlDashboard{background:var(--bg);color:var(--txt);padding:0 0 40px;font-family:'IBM Plex Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;transition:background .25s,color .25s}
#atlDashboard *{box-sizing:border-box}

/* header */
#atlDashboard .dashboard-header{display:flex;justify-content:space-between;align-items:stretch;background:var(--panel);border-bottom:2px solid var(--accent);min-height:54px;box-shadow:var(--shadow)}
#atlDashboard .dashboard-header>div:first-child{display:flex;align-items:center;gap:14px;padding:0 16px 0 0;flex-wrap:wrap}
#atlDashboard .eyebrow{margin:0;align-self:stretch;display:flex;align-items:center;background:var(--accent);color:var(--on-accent);font-weight:700;font-size:13px;letter-spacing:.14em;padding:0 18px}
#atlDashboard h1{margin:0;font-size:15px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--strong)}
#atlDashboard h1::after{content:" <GO>";color:var(--accent)}
#atlDashboard #dashboardRange{margin:0;color:var(--accent);font-size:12px;font-weight:600}
#atlDashboard .dashboard-live{display:flex;align-items:center;gap:10px;padding:0 16px;color:var(--muted);font-size:11px;letter-spacing:.1em;text-transform:uppercase;border-left:1px solid var(--line)}
#atlDashboard .dashboard-live::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--up);box-shadow:0 0 0 0 var(--up);animation:pulse 2s infinite}
@keyframes pulse{70%{box-shadow:0 0 0 7px transparent}100%{box-shadow:0 0 0 0 transparent}}
#atlDashboard #termClock{color:var(--strong);font-weight:600;padding-left:10px;border-left:1px solid var(--line)}

/* ticker */
#atlDashboard .ticker{overflow:hidden;background:var(--bar);border-bottom:1px solid var(--line);white-space:nowrap;height:32px;display:flex;align-items:center}
#atlDashboard .ticker-track{display:inline-flex;animation:tick 40s linear infinite}
#atlDashboard .ticker:hover .ticker-track{animation-play-state:paused}
@keyframes tick{to{transform:translateX(-50%)}}
#atlDashboard .tk{display:inline-flex;gap:8px;align-items:center;padding:0 26px;border-right:1px solid var(--line);font-size:11.5px;letter-spacing:.05em}
#atlDashboard .tk b{color:var(--muted);font-weight:600}
#atlDashboard .tk em{font-style:normal;color:var(--strong);font-weight:700}
#atlDashboard .tk .up{color:var(--up)}#atlDashboard .tk .down{color:var(--down)}

/* periode */
#atlDashboard .dashboard-periods{display:flex;background:var(--panel);border-bottom:1px solid var(--line);counter-reset:fk;overflow-x:auto}
#atlDashboard .dashboard-periods button{counter-increment:fk;border:0;border-right:1px solid var(--line);background:transparent;color:var(--txt);padding:10px 20px;font:600 11.5px 'IBM Plex Mono',monospace;letter-spacing:.08em;text-transform:uppercase;cursor:pointer;transition:.15s;white-space:nowrap}
#atlDashboard .dashboard-periods button::before{content:"F" counter(fk);color:var(--accent);margin-right:9px}
#atlDashboard .dashboard-periods button:hover{background:var(--bar)}
#atlDashboard .dashboard-periods button.active{background:var(--accent);color:var(--on-accent)}
#atlDashboard .dashboard-periods button.active::before{color:var(--on-accent)}

#atlDashboard #dashboardError{margin:12px 14px 0;background:color-mix(in srgb,var(--down) 10%,var(--panel));border:1px solid var(--down);color:var(--down);padding:10px 14px;border-radius:8px}
#atlDashboard .dashboard-history-note{margin:12px 14px 0;background:color-mix(in srgb,var(--warn) 10%,var(--panel));border:1px solid var(--warn);color:var(--txt);padding:10px 14px;border-radius:8px}
#atlDashboard .body{padding:14px}

/* KPI */
#atlDashboard .dashboard-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px;margin-bottom:12px}
#atlDashboard .dashboard-cards button{position:relative;overflow:hidden;text-align:left;border:1px solid var(--line);background:var(--panel);padding:14px 16px 14px;cursor:pointer;display:flex;flex-direction:column;gap:2px;font-family:inherit;color:inherit;transition:.18s;border-radius:12px;box-shadow:var(--shadow)}
#atlDashboard .dashboard-cards button::before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:var(--k)}
#atlDashboard .dashboard-cards button:hover{transform:translateY(-3px);border-color:var(--k)}
#atlDashboard .dashboard-cards button[data-list="new"]{--k:var(--blue)}
#atlDashboard .dashboard-cards button[data-list="done"]{--k:var(--up)}
#atlDashboard .dashboard-cards button[data-list="overdue"]{--k:var(--down)}
#atlDashboard .dashboard-cards button[data-list="critical"]{--k:var(--warn)}
#atlDashboard .dashboard-cards button span{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.1em}
#atlDashboard .dashboard-cards button span i{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:8px;color:var(--k);background:color-mix(in srgb,var(--k) 14%,transparent)}
#atlDashboard .dashboard-cards button span svg{width:14px;height:14px}
#atlDashboard .dashboard-cards button strong{font-size:38px;font-weight:700;line-height:1.15;color:var(--k);letter-spacing:-.02em;margin-top:4px}
#atlDashboard .dashboard-cards button small{font-size:10.5px;color:var(--muted)}
#atlDashboard .dashboard-cards .spark{margin:6px -16px -14px;height:52px;pointer-events:none}
#atlDashboard .dashboard-cards .spark:empty{display:none}

/* grid */
#atlDashboard .dashboard-charts{display:grid;grid-template-columns:repeat(12,1fr);gap:12px;margin-bottom:12px}
#atlDashboard .c-8{grid-column:span 8}#atlDashboard .c-7{grid-column:span 7}#atlDashboard .c-6{grid-column:span 6}#atlDashboard .c-5{grid-column:span 5}#atlDashboard .c-4{grid-column:span 4}
@media(max-width:1100px){#atlDashboard .dashboard-charts>section{grid-column:span 12}}
#atlDashboard .dashboard-panel{background:var(--panel);border:1px solid var(--line);min-width:0;padding:0;border-radius:12px;box-shadow:var(--shadow);overflow:hidden}
#atlDashboard .panel-heading{display:flex;align-items:center;justify-content:space-between;gap:10px;background:var(--bar);border-bottom:1px solid var(--line);padding:0 14px;min-height:38px}
#atlDashboard .panel-heading>div{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:7px 0}
#atlDashboard .dashboard-section-label{background:var(--accent);color:var(--on-accent);font-weight:700;font-size:10px;letter-spacing:.1em;padding:2px 7px;border-radius:4px}
#atlDashboard .dashboard-panel h2{margin:0;font-size:12px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--strong)}
#atlDashboard .panel-heading p{margin:0;font-size:10.5px;color:var(--muted)}
#atlDashboard .badge{font-size:11px;font-weight:700;color:#fff;background:var(--up);padding:3px 10px;border-radius:999px;white-space:nowrap}
#atlDashboard .dashboard-panel>div:not(.panel-heading):not(.table-scroll){padding:12px 10px 6px}
#atlDashboard .apexcharts-tooltip{background:var(--panel)!important;border:1px solid var(--line)!important;color:var(--txt)!important;box-shadow:0 12px 28px -8px rgba(0,0,0,.28)!important;border-radius:10px!important;overflow:hidden}
#atlDashboard .apexcharts-tooltip-title{background:var(--bar)!important;border-bottom:1px solid var(--line)!important;font-family:inherit!important;color:var(--strong)!important}
#atlDashboard .apexcharts-menu{background:var(--panel)!important;border-color:var(--line)!important}

/* tabel */
#atlDashboard .table-scroll{overflow-x:auto}
#atlDashboard table{width:100%;border-collapse:collapse;font-size:12px}
#atlDashboard thead th{background:var(--bar);text-align:left;padding:10px 14px;font-size:10.5px;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);font-weight:700;border-bottom:1px solid var(--line)}
#atlDashboard tbody td{padding:10px 14px;border-bottom:1px solid var(--line2);color:var(--txt)}
#atlDashboard tbody tr:nth-child(even) td{background:var(--row)}
#atlDashboard tbody tr[data-task-id]{cursor:pointer}
#atlDashboard tbody tr:hover td{background:var(--hover);color:var(--strong)}
#atlDashboard tbody td:first-child{color:var(--accent);font-weight:700}
#atlDashboard tbody td[colspan]{text-align:center;color:var(--muted);padding:26px}
#atlDashboard .tag{display:inline-block;margin-right:5px;padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;background:color-mix(in srgb,var(--down) 13%,transparent);color:var(--down)}
#atlDashboard .tag.critical{background:color-mix(in srgb,var(--warn) 16%,transparent);color:var(--warn)}

/* dialog */
#dashboardListDialog{border:1px solid var(--line);border-radius:14px;padding:0;width:min(900px,94vw);background:var(--panel);color:var(--txt);font-family:'IBM Plex Mono',ui-monospace,monospace;font-size:12px;box-shadow:0 30px 80px -20px rgba(0,0,0,.5);overflow:hidden}
#dashboardListDialog::backdrop{background:rgba(8,12,22,.6);backdrop-filter:blur(3px)}
#dashboardListDialog header{display:flex;justify-content:space-between;align-items:center;padding:0 0 0 16px;background:var(--bar);border-bottom:2px solid var(--accent);min-height:44px}
#dashboardListDialog h2{margin:0;font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:var(--strong)}
#dashboardListClose{align-self:stretch;width:46px;border:0;background:var(--accent);color:var(--on-accent);font-size:20px;font-weight:700;cursor:pointer}
#dashboardListClose:hover{background:var(--down);color:#fff}
#dashboardListCount{margin:0;padding:10px 16px 0;color:var(--accent);font-size:11px;font-weight:600}
#dashboardListDialog .table-scroll{padding:8px 0 12px;max-height:60vh;overflow:auto}
#dashboardListDialog table{width:100%;border-collapse:collapse}
#dashboardListDialog th{text-align:left;padding:9px 16px;font-size:10.5px;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);border-bottom:1px solid var(--line);background:var(--bar)}
#dashboardListDialog td{padding:9px 16px;border-bottom:1px solid var(--line2)}
#dashboardListDialog tbody tr:hover td{background:var(--hover);cursor:pointer}
#dashboardListDialog td:first-child{color:var(--accent);font-weight:700}
#dashboardListDialog .tag{display:inline-block;margin-right:5px;padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;background:color-mix(in srgb,var(--down) 13%,transparent);color:var(--down)}

#atlDashboard .statusbar{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:8px 16px;background:var(--panel);border-top:1px solid var(--line);color:var(--muted);font-size:10.5px;letter-spacing:.08em;text-transform:uppercase}
#atlDashboard .statusbar b{color:var(--accent);font-weight:700}
</style>

<main id="atlDashboard" data-theme="light" class="dashboard-main flex-1 min-h-0 overflow-y-auto kanban-scroll" aria-label="Dashboard ATL">
    <div class="dashboard-header">
        <div>
            <p class="eyebrow">ITFLOW</p>
            <h1>Dashboard</h1>
            <p id="dashboardRange" aria-live="polite">Memuat rentang...</p>
        </div>
        <span class="dashboard-live">Data seluruh project <span id="termClock">--:--:--</span></span>
    </div>

    <div class="ticker" aria-hidden="true"><div class="ticker-track" id="dashTicker"><span class="tk"><b>ITFLOW</b><em>MEMUAT DATA…</em></span></div></div>

    <nav id="dashboardPeriods" class="dashboard-periods" aria-label="Filter periode">
        <button type="button" data-period="today">Hari Ini</button>
        <button type="button" data-period="7d">7 Hari</button>
        <button type="button" data-period="mtd">MTD</button>
        <button type="button" data-period="ytd">YTD</button>
        <button type="button" data-period="all" class="active">Semua</button>
    </nav>

    <p id="dashboardError" role="alert" hidden></p>
    <p id="dashboardHistoryNote" class="dashboard-history-note" hidden></p>

    <div class="body">
    <section id="dashboardCards" class="dashboard-cards" aria-label="Ringkasan task">
        <button type="button" data-list="new">
            <span><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></i>Task Baru</span>
            <strong>...</strong><small>Tanggal dibuat dalam rentang</small><div class="spark" id="spNew"></div>
        </button>
        <button type="button" data-list="done">
            <span><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></i>Task Selesai</span>
            <strong>...</strong><small>Tanggal selesai dalam rentang</small><div class="spark" id="spDone"></div>
        </button>
        <button type="button" data-list="overdue">
            <span><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></i>Overdue</span>
            <strong>...</strong><small>Target terlewat, masih terbuka</small><div class="spark" id="spOverdue"></div>
        </button>
        <button type="button" data-list="critical">
            <span><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2 20h20L12 3zM12 10v4M12 17.5v.01"/></svg></i>Critical Terbuka</span>
            <strong>...</strong><small>Critical dibuat dalam rentang, belum Done</small><div class="spark" id="spCritical"></div>
        </button>
    </section>

    {{-- elemen lama dipertahankan (tersembunyi) agar JS lama tidak error --}}
    <div id="dashboardLine" hidden></div>
    <div id="dashboardWorkload" hidden></div>

    <div class="dashboard-charts">
        <section class="dashboard-panel c-8">
            <div class="panel-heading"><div><span class="dashboard-section-label">01</span><h2>Arus Task</h2><p>Task baru vs selesai per tanggal</p></div><span class="badge" id="kpiCompletion">CMPL --</span></div>
            <div id="chartFlow"></div>
        </section>
        <section class="dashboard-panel c-4">
            <div class="panel-heading"><div><span class="dashboard-section-label">02</span><h2>Completion Rate</h2><p>Selesai / baru</p></div></div>
            <div id="chartGauge"></div>
        </section>

        <section class="dashboard-panel c-7">
            <div class="panel-heading"><div><span class="dashboard-section-label">03</span><h2>Beban per PIC</h2><p>Klik bar untuk daftar task</p></div></div>
            <div id="chartWorkload"></div>
        </section>
        <section class="dashboard-panel c-5">
            <div class="panel-heading"><div><span class="dashboard-section-label">04</span><h2>Status Task</h2><p>Proporsi tiap status</p></div></div>
            <div id="chartStatus"></div>
        </section>

        <section class="dashboard-panel c-6">
            <div class="panel-heading"><div><span class="dashboard-section-label">05</span><h2>Backlog Kumulatif</h2><p>Sisa task terbuka</p></div></div>
            <div id="chartBacklog"></div>
        </section>
        <section class="dashboard-panel c-6">
            <div class="panel-heading"><div><span class="dashboard-section-label">06</span><h2>Komposisi Tindak Lanjut</h2><p>Overdue / Critical / keduanya</p></div></div>
            <div id="chartPriority"></div>
        </section>

        <section class="dashboard-panel c-6">
            <div class="panel-heading"><div><span class="dashboard-section-label">07</span><h2>Tindak Lanjut per Project</h2><p>Overdue &amp; critical</p></div></div>
            <div id="chartProject"></div>
        </section>
        <section class="dashboard-panel c-6">
            <div class="panel-heading"><div><span class="dashboard-section-label">08</span><h2>Heatmap Task Selesai</h2><p>Hari vs minggu, 12 minggu terakhir</p></div></div>
            <div id="chartHeat"></div>
        </section>
    </div>

    <section class="dashboard-panel dashboard-followup">
        <div class="panel-heading"><div><span class="dashboard-section-label">09</span><h2>Perlu Ditindaklanjuti</h2><p>Overdue atau Critical Terbuka</p></div></div>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Kode</th><th>Judul</th><th>PIC</th><th>Project</th><th>Target</th><th>Label</th></tr></thead>
                <tbody id="dashboardFollowup"><tr><td colspan="6">Memuat...</td></tr></tbody>
            </table>
        </div>
    </section>
    </div>

    <div class="statusbar"><span><b>ITFLOW</b> · SELURUH PROJECT</span><span id="termStamp">UPDATE --:--:--</span></div>
</main>

<dialog id="dashboardListDialog" data-theme="light" aria-labelledby="dashboardListTitle">
    <header><h2 id="dashboardListTitle">Daftar Task</h2><button type="button" id="dashboardListClose" aria-label="Tutup">×</button></header>
    <p id="dashboardListCount"></p>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Kode</th><th>Judul</th><th>PIC</th><th>Project</th><th>Target</th></tr></thead>
            <tbody id="dashboardListBody"></tbody>
        </table>
    </div>
</dialog>

<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js"></script>
<script>
/*
 * Dipanggil dari dashboard.js (buildChartData) setelah data API diterima.
 * Tema light/dark terdeteksi otomatis dari: class "dark" / "light" di <html> atau <body>,
 * atribut data-theme / data-bs-theme, atau pengaturan sistem (prefers-color-scheme).
 * Saat tema berubah, semua grafik digambar ulang otomatis.
 */
(function(){
  const USE_DEMO = false;
  const FONT = "'IBM Plex Mono',ui-monospace,Menlo,Consolas,monospace";
  const PAL = {
    light:{accent:'#4f46e5',warn:'#b7791f',txt:'#1e293b',strong:'#0f172a',muted:'#64748b',grid:'#e8edf3',line:'#e3e8ef',track:'#eef2f7',panel:'#ffffff',
      up:'#059669',down:'#dc2626',blue:'#0284c7',cyan:'#0891b2',violet:'#7c3aed',gray:'#94a3b8',
      heat:['#eef2f7','#bae6fd','#38bdf8','#0369a1']},
    dark:{accent:'#818cf8',warn:'#d9a441',txt:'#e2e8f0',strong:'#f8fafc',muted:'#8392a8',grid:'#1f2a3f',line:'#243049',track:'#1a2438',panel:'#111827',
      up:'#34d399',down:'#f87171',blue:'#38bdf8',cyan:'#22d3ee',violet:'#a78bfa',gray:'#64748b',
      heat:['#182033','#0c4a6e','#0284c7','#7dd3fc']}
  };
  const mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  let theme = 'light', last = null;
  const inst = {};

  function detect(){
    const h=document.documentElement, b=document.body||h;
    const v=[h.dataset.theme,h.dataset.bsTheme,b.dataset.theme,b.dataset.bsTheme].filter(Boolean).join(' ').toLowerCase();
    if(h.classList.contains('dark')||b.classList.contains('dark')||/dark/.test(v)) return 'dark';
    if(h.classList.contains('light')||b.classList.contains('light')||/light/.test(v)) return 'light';
    return mq && mq.matches ? 'dark' : 'light';
  }
  function applyTheme(){
    const t = detect();
    document.getElementById('atlDashboard')?.setAttribute('data-theme',t);
    document.getElementById('dashboardListDialog')?.setAttribute('data-theme',t);
    if(t!==theme){ theme=t; if(last) window.renderDashboardCharts(last); }
    theme=t;
  }
  applyTheme();
  new MutationObserver(applyTheme).observe(document.documentElement,{attributes:true,attributeFilter:['class','data-theme','data-bs-theme']});
  if(document.body) new MutationObserver(applyTheme).observe(document.body,{attributes:true,attributeFilter:['class','data-theme','data-bs-theme']});
  if(mq) (mq.addEventListener?mq.addEventListener('change',applyTheme):mq.addListener(applyTheme));

  const merge=(a,b)=>{const o={...a};for(const k in b){o[k]=(b[k]&&typeof b[k]==='object'&&!Array.isArray(b[k]))?merge(a[k]||{},b[k]):b[k];}return o;};
  function baseOpts(C){return {
    chart:{fontFamily:FONT,background:'transparent',toolbar:{show:false},zoom:{enabled:false},animations:{enabled:true,easing:'easeinout',speed:700},foreColor:C.muted},
    theme:{mode:theme},
    grid:{borderColor:C.grid,strokeDashArray:3,padding:{left:6,right:8}},
    legend:{fontFamily:FONT,fontSize:'11px',labels:{colors:C.txt},markers:{width:9,height:9,radius:9},itemMargin:{horizontal:10}},
    dataLabels:{enabled:false},
    noData:{text:'Belum ada data pada periode ini',style:{color:C.muted,fontSize:'12px',fontFamily:FONT}},
    tooltip:{theme:theme}
  };}
  function draw(id,opt,C){
    const el=document.getElementById(id); if(!el||!window.ApexCharts) return;
    if(inst[id]) inst[id].destroy();
    inst[id]=new ApexCharts(el,merge(baseOpts(C),opt)); inst[id].render();
  }
  const sum=a=>(a||[]).reduce((x,y)=>x+y,0);
  const pad=n=>String(n).padStart(2,'0');
  function clock(){const d=new Date();const e=document.getElementById('termClock');if(e)e.textContent=pad(d.getHours())+':'+pad(d.getMinutes())+':'+pad(d.getSeconds())+' WIB';}
  setInterval(clock,1000);clock();

  function ticker(pct,picCount){
    const q=k=>(document.querySelector(`#dashboardCards [data-list="${k}"] strong`)||{}).textContent||'-';
    const items=[['TASK BARU',q('new'),'▲','up'],['SELESAI',q('done'),'▲','up'],['OVERDUE',q('overdue'),'▼','down'],['CRITICAL',q('critical'),'▼','down'],['COMPLETION',pct+'%',pct>=50?'▲':'▼',pct>=50?'up':'down'],['PIC AKTIF',picCount,'●','up']];
    const html=items.map(i=>`<span class="tk"><b>${i[0]}</b><em>${i[1]}</em><span class="${i[3]}">${i[2]}</span></span>`).join('');
    const el=document.getElementById('dashTicker'); if(el) el.innerHTML=html+html+html+html;
    const st=document.getElementById('termStamp'); if(st){const d=new Date();st.textContent='UPDATE '+pad(d.getHours())+':'+pad(d.getMinutes())+':'+pad(d.getSeconds());}
  }

  window.renderDashboardCharts = function(d){
    last = d;
    const C = PAL[theme];
    const f = d.flow||{labels:[],created:[],done:[]};
    const sp = d.spark||{};
    const tail=a=>(a||[]).slice(-14);
    const axisLbl={style:{colors:C.muted,fontSize:'10.5px',fontFamily:FONT}};
    const catLbl={style:{colors:C.strong,fontSize:'11px',fontFamily:FONT,fontWeight:600}};
    const yLbl={labels:{...axisLbl,formatter:v=>Math.round(v)}};
    const axisLine={color:C.line};

    // sparkline KPI
    const spark=(id,data,color)=>{ if(!data||!data.length) return;
      draw(id,{chart:{type:'area',height:52,sparkline:{enabled:true}},series:[{name:'',data}],
        stroke:{curve:'smooth',width:2.4},colors:[color],
        fill:{type:'gradient',gradient:{shadeIntensity:1,opacityFrom:.38,opacityTo:0,stops:[0,100]}},
        tooltip:{enabled:false},grid:{padding:{left:0,right:0,top:6,bottom:0}}},C); };
    spark('spNew',sp.new||tail(f.created),C.blue);
    spark('spDone',sp.done||tail(f.done),C.up);
    spark('spOverdue',sp.overdue||[],C.down);
    spark('spCritical',sp.critical||[],C.warn);

    const pct = sum(f.created)? Math.min(100,Math.round(sum(f.done)/sum(f.created)*100)) : 0;
    const badge=document.getElementById('kpiCompletion'); if(badge){badge.textContent='CMPL '+pct+'%';badge.style.background=pct>=50?C.up:C.down;}
    ticker(pct,(d.workload||[]).length);

    // 01 Arus task
    draw('chartFlow',{
      chart:{type:'area',height:310},
      series:[{name:'Task Baru',data:f.created},{name:'Task Selesai',data:f.done}],
      colors:[C.blue,C.up],
      stroke:{curve:'smooth',width:3},
      fill:{type:'gradient',gradient:{shadeIntensity:1,opacityFrom:.38,opacityTo:.02,stops:[0,95,100]}},
      xaxis:{categories:f.labels,tickAmount:8,axisBorder:axisLine,axisTicks:{show:false},labels:{...axisLbl,rotate:0}},
      yaxis:yLbl,legend:{position:'top',horizontalAlign:'right'},
      markers:{size:0,strokeColors:C.panel,strokeWidth:3,hover:{size:7}},
      tooltip:{shared:true,intersect:false}
    },C);

    // 02 Gauge
    draw('chartGauge',{
      chart:{type:'radialBar',height:310},
      series:[pct],labels:['COMPLETION'],
      plotOptions:{radialBar:{startAngle:-135,endAngle:135,hollow:{size:'64%',background:'transparent'},
        track:{background:C.track,strokeWidth:'100%'},
        dataLabels:{name:{offsetY:28,color:C.muted,fontSize:'11px',fontWeight:600,fontFamily:FONT},
                    value:{offsetY:-14,fontSize:'38px',fontWeight:700,color:C.strong,fontFamily:FONT,formatter:v=>v+'%'}}}},
      fill:{type:'gradient',gradient:{shade:'dark',type:'horizontal',gradientToColors:[C.cyan],stops:[0,100]}},
      colors:[C.up],stroke:{lineCap:'round'}
    },C);

    // 03 Beban per PIC
    const w=d.workload||[];
    draw('chartWorkload',{
      chart:{type:'bar',stacked:true,height:Math.max(290,w.length*46+80),
        events:{dataPointSelection:(e,c,cfg)=>{const r=w[cfg.dataPointIndex];if(r&&typeof openTaskList==='function')openTaskList({picId:r.pic_id,title:r.name});}}},
      series:[{name:'To Do',data:w.map(x=>x.todo)},{name:'In Progress',data:w.map(x=>x.progress)},{name:'Resolved',data:w.map(x=>x.resolved)}],
      colors:[C.gray,C.blue,C.up],
      plotOptions:{bar:{horizontal:true,barHeight:'58%',borderRadius:6,borderRadiusApplication:'end',borderRadiusWhenStacked:'last'}},
      xaxis:{categories:w.map(x=>x.name),axisBorder:axisLine,axisTicks:{show:false},labels:axisLbl},
      yaxis:{labels:catLbl},
      legend:{position:'top',horizontalAlign:'right'},
      stroke:{width:2,colors:[C.panel]},tooltip:{shared:true,intersect:false}
    },C);

    // 04 Status donut
    const st=d.status||{};
    draw('chartStatus',{
      chart:{type:'donut',height:310},
      series:Object.values(st),labels:Object.keys(st),
      colors:[C.gray,C.blue,C.up,C.warn,C.down],
      stroke:{width:4,colors:[C.panel]},
      plotOptions:{pie:{expandOnClick:false,donut:{size:'74%',labels:{show:true,
        name:{color:C.muted,fontSize:'11px',fontFamily:FONT},value:{fontSize:'30px',fontWeight:700,color:C.strong,fontFamily:FONT},
        total:{show:true,label:'TOTAL TASK',color:C.muted,fontSize:'11px',fontFamily:FONT,formatter:w=>w.globals.seriesTotals.reduce((a,b)=>a+b,0)}}}}},
      legend:{position:'bottom'}
    },C);

    // 05 Backlog
    let run=0; const backlog=(f.created||[]).map((v,i)=>run+=v-((f.done||[])[i]||0));
    draw('chartBacklog',{
      chart:{type:'area',height:290},
      series:[{name:'Backlog',data:backlog}],colors:[C.violet],
      stroke:{curve:'smooth',width:3},
      fill:{type:'gradient',gradient:{shadeIntensity:1,opacityFrom:.4,opacityTo:.02,stops:[0,95,100]}},
      xaxis:{categories:f.labels,tickAmount:7,axisBorder:axisLine,axisTicks:{show:false},labels:{...axisLbl,rotate:0}},
      yaxis:yLbl,markers:{size:0,strokeColors:C.panel,strokeWidth:3,hover:{size:7}},legend:{show:false}
    },C);

    // 06 Komposisi tindak lanjut
    const pr=d.priority||{}; const prTotal=sum(Object.values(pr));
    const prCol={'Overdue':C.down,'Critical':C.warn,'Overdue + Critical':C.violet};
    draw('chartPriority',{
      chart:{type:'radialBar',height:310},
      series:Object.values(pr).map(v=>prTotal?Math.round(v/prTotal*100):0),labels:Object.keys(pr),
      colors:Object.keys(pr).map(k=>prCol[k]||C.warn),
      plotOptions:{radialBar:{hollow:{size:'30%',background:'transparent'},track:{background:C.track,margin:6},
        dataLabels:{name:{fontSize:'12px',color:C.muted,fontFamily:FONT},value:{fontSize:'24px',fontWeight:700,color:C.strong,fontFamily:FONT,formatter:v=>v+'%'},
          total:{show:true,label:'TOTAL',color:C.muted,fontFamily:FONT,formatter:()=>prTotal}}}},
      stroke:{lineCap:'round'},
      legend:{show:true,position:'bottom',formatter:(n,o)=>n+' · '+Object.values(pr)[o.seriesIndex]}
    },C);

    // 07 Project
    const pj=(d.projects||[]).slice().sort((a,b)=>b.count-a.count).slice(0,7);
    draw('chartProject',{
      chart:{type:'bar',height:Math.max(270,pj.length*42+60)},
      series:[{name:'Task',data:pj.map(x=>x.count)}],
      plotOptions:{bar:{horizontal:true,barHeight:'56%',borderRadius:7,borderRadiusApplication:'end',distributed:true}},
      colors:[C.accent,C.blue,C.violet,C.cyan,C.up,C.warn,C.gray],
      dataLabels:{enabled:true,textAnchor:'start',offsetX:6,style:{fontWeight:700,fontSize:'11px',colors:[C.strong]}},
      xaxis:{categories:pj.map(x=>x.name),axisBorder:axisLine,axisTicks:{show:false},labels:axisLbl},
      yaxis:{labels:catLbl},
      legend:{show:false},grid:{yaxis:{lines:{show:false}}}
    },C);

    // 08 Heatmap
    draw('chartHeat',{
      chart:{type:'heatmap',height:290},
      series:d.heatmap||[],
      plotOptions:{heatmap:{radius:5,enableShades:false,colorScale:{ranges:[
        {from:0,to:0,color:C.heat[0],name:'0'},{from:1,to:2,color:C.heat[1],name:'1–2'},
        {from:3,to:5,color:C.heat[2],name:'3–5'},{from:6,to:9999,color:C.heat[3],name:'6+'}]}}},
      stroke:{width:3,colors:[C.panel]},
      xaxis:{labels:{...axisLbl,rotate:0},axisBorder:{show:false},axisTicks:{show:false}},
      yaxis:{labels:{style:{colors:C.txt,fontSize:'10.5px',fontFamily:FONT}}},
      legend:{position:'bottom'},grid:{padding:{left:0,right:0}}
    },C);
  };

  function demo(){
    const labels=[],created=[],done=[];
    for(let i=1;i<=30;i++){labels.push(i+' Des');created.push(Math.round(4+Math.random()*9+Math.sin(i/4)*3));done.push(Math.round(3+Math.random()*9+Math.cos(i/5)*3));}
    const days=['Min','Sab','Jum','Kam','Rab','Sel','Sen'], heat=days.map(n=>({name:n,data:Array.from({length:12},(_,i)=>({x:'W'+(i+1),y:Math.floor(Math.random()*9)}))}));
    window.renderDashboardCharts({
      flow:{labels,created,done},
      status:{'To Do':18,'In Progress':14,'Resolved':42},
      workload:[{name:'Andi',todo:6,progress:4,resolved:12},{name:'Budi',todo:3,progress:5,resolved:9},{name:'Citra',todo:5,progress:2,resolved:14},{name:'Dewi',todo:2,progress:3,resolved:7}],
      priority:{'Overdue':6,'Critical':4,'Overdue + Critical':3},
      projects:[{name:'ITFlow Core',count:9},{name:'Portal HR',count:6},{name:'Mobile App',count:5},{name:'Infra',count:3}],
      heatmap:heat,
      spark:{overdue:[2,3,3,4,6,5,7,6,8,7,6,6],critical:[1,2,2,3,3,4,3,5,4,5,5,5]}
    });
  }
  window.addEventListener('load',()=>{ applyTheme(); if(USE_DEMO) demo(); });
})();
</script>