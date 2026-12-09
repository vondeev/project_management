@php
    $reportsMode = request()->is('management-reports*', 'finance/management-reports*');
    $reference = file_get_contents(base_path('docs/references/itflow-prototype.html'));
    $workspace = substr($reference, strpos($reference, '<!-- ==================== MAIN APP WORKSPACE'), strpos($reference, '<!-- ==================== JAVASCRIPT LOGIC') - strpos($reference, '<!-- ==================== MAIN APP WORKSPACE'));
    $workspaceKey = request()->attributes->get('itflow_workspace', 'it');
    if ($workspaceKey === 'finance') {
        $workspace = str_replace(['IT Internal', 'Semua Board IT', 'INTERNAL IT', 'IT SNSac', 'IT Umum', 'IT General'],
            ['Finance Internal', 'Semua Board Finance', 'INTERNAL FINANCE', 'Finance SNSac', 'Finance Umum', 'Finance Umum'], $workspace);
    }
    $prototypeScript = substr($reference, strpos($reference, '// Role-based PIC visibility helper:'), strpos($reference, '    </script>', strpos($reference, '// Role-based PIC visibility helper:')) - strpos($reference, '// Role-based PIC visibility helper:'));
    $prototypeScript = preg_replace('/        function quickFillAccount\(nip, pass\).*?        function applyAuthenticatedUserUI\(user\)/s', '        function applyAuthenticatedUserUI(user)', $prototypeScript);
    $prototypeScript = str_replace('Math.max(Date.now(), new Date(2026, 10, 21, 23, 59).getTime())', 'Date.now()', $prototypeScript);
    $prototypeScript = str_replace("selectedTimeFilter === '1d' && diffDays > 1.5", "selectedTimeFilter === '1d' && diffDays > 1", $prototypeScript);
    // Urutan terbaru di atas: parser tanggal harus mengenali bulan Indonesia & Inggris (Des/Dec, Okt/Oct, Mei/May, Agu/Aug),
    // dan huruf besar/kecil/nama panjang. Bulan tak dikenal sebelumnya dianggap Januari -> task terbaru jatuh ke dasar kolom.
    $prototypeScript = str_replace('monthMap[match[2]]', 'monthMap[(match[2].charAt(0).toUpperCase() + match[2].slice(1, 3).toLowerCase())]', $prototypeScript);
    $prototypeScript = str_replace('Des: 11', 'Des: 11, Dec: 11, Oct: 9, May: 4, Aug: 7, Agt: 7', $prototypeScript);
    $prototypeScript = str_replace("user.role === 'atl'", "(user.role === 'atl' || user.role === 'manager_it' || user.role === 'developer')", $prototypeScript);
    $prototypeScript = str_replace("rolePillText.textContent = 'Area Team Leader (ATL)'", "rolePillText.textContent = user.role === 'developer' ? 'Developer' : user.role === 'manager_it' ? 'Manager IT' : 'Area Team Leader (ATL)'", $prototypeScript);
    $prototypeScript = str_replace('return [user.id, ...(user.subordinateIds || [])];', 'return itflowData.canReadAllTasks ? teamMembers.map(m => m.id) : [user.id, ...(user.subordinateIds || [])];', $prototypeScript);
    $prototypeScript = str_replace('const allowedMembers = getAllowedMembers();', 'const allowedMembers = getAllowedMembers().filter(m => itflowData.assignableIds.includes(m.id));', $prototypeScript);
    $prototypeScript = str_replace("if (!(currentRole == 'atl' || currentRole == 'manager_it' || currentRole == 'tl')) {", "if (!itflowData.canExport) {", $prototypeScript);
    $prototypeScript = str_replace("btnExportExcel.classList.add('hidden');", "btnExportExcel.classList.toggle('hidden', !itflowData.canExport);", $prototypeScript);
    $prototypeScript = str_replace("btnExportExcel.classList.remove('inline-flex');", "btnExportExcel.classList.toggle('inline-flex', itflowData.canExport);", $prototypeScript);
    $prototypeScript = preg_replace('/        function exportRecapToExcel\(periodKey = .*?        \/\/ Initialize icons on page load/s', "        function exportRecapToExcel(periodKey, boardScope) { confirmExportExcel(); }\n\n        // Initialize icons on page load", $prototypeScript);
    $prototypeStyle = substr($reference, strpos($reference, '<style>'), strpos($reference, '</style>') + 8 - strpos($reference, '<style>'));
    if ($user->canManageItflow()) {
        $workspace = str_replace('            <!-- Compact 2-Row Filter Toolbar', view('itflow.management-reports')->render() . view('itflow.dashboard')->render() . '            <!-- Compact 2-Row Filter Toolbar', $workspace);
        $workspace = str_replace('                <div class="pt-2 pb-1 px-2">', '<a id="navReportsBtn" href="'.($workspaceKey === 'finance' ? '/finance/management-reports' : '/management-reports').'" class="sns-dashboard-link sns-reports-nav" style="display:flex;align-items:center;gap:10px;width:100%;padding:10px 12px;margin-bottom:6px;border-radius:12px;font-size:12px;font-weight:700;text-decoration:none"><i data-lucide="chart-no-axes-combined" class="w-4 h-4"></i><span>Management Reports</span></a>' . "\n" . '                <div class="pt-2 pb-1 px-2">', $workspace);
    }
    $workspace = preg_replace('/\s*<button onclick="toggleMobileSidebar\(\)"[^>]*>\s*<i data-lucide="menu"[^>]*><\/i>\s*<\/button>/', '', $workspace);
    $workspace = str_replace('<div class="shrink-0 bg-white/80 dark:bg-slate-900/80 border-b', '<div id="itflowBoardToolbar" class="shrink-0 bg-white/80 dark:bg-slate-900/80 border-b', $workspace);
    $workspace = str_replace('<main class="flex-1 min-h-0 p-4 sm:p-5 overflow-hidden">', '<main id="itflowBoardContent" class="flex-1 min-h-0 p-4 sm:p-5 overflow-hidden">', $workspace);
    if ($user->workspaces() !== [] && count($user->workspaces()) > 1) {
        $switch = '<form method="post" action="'.route('workspace.switch').'" class="px-3 py-2">'.csrf_field()
            .'<label class="text-xs font-semibold" for="workspaceSwitcher">Workspace</label>'
            .'<select id="workspaceSwitcher" name="workspace" onchange="this.form.submit()" class="w-full mt-1 rounded-lg border p-2 bg-white dark:bg-slate-900">';
        foreach ($user->workspaces() as $option) {
            $switch .= '<option value="'.$option.'"'.($option === $workspaceKey ? ' selected' : '').'>'
                .($option === 'finance' ? 'Finance Internal' : 'IT Internal').'</option>';
        }
        $switch .= '</select></form>';
        $workspace = str_replace('                <div class="pt-2 pb-1 px-2">', $switch.'                <div class="pt-2 pb-1 px-2">', $workspace);
    }
    $exportFilters = <<<'HTML'
<div id="exportCustomWrap" class="sns-exp-customwrap">
    <button type="button" id="exportCustomPeriod" onclick="selectExportPeriod('custom')" data-exp-period="custom" class="exp-period-btn sns-exp-custom" aria-pressed="false">
        <span class="sns-exp-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18M8 14h3M13 14h3M8 18h3"/></svg></span>
        <span class="sns-exp-txt"><span class="sns-exp-t">Custom tanggal</span><span class="sns-exp-s">Pilih tanggal awal dan akhir sendiri</span></span>
        <span class="sns-exp-chev" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></span>
    </button>
    <div id="exportCustomDates" class="sns-exp-dates" hidden>
        <label class="sns-exp-field"><span class="sns-exp-lbl">Dari tanggal</span><input id="exportStartDate" type="date" onchange="updateExportPreviewCount()"></label>
        <label class="sns-exp-field"><span class="sns-exp-lbl">Sampai tanggal</span><input id="exportEndDate" type="date" onchange="updateExportPreviewCount()"></label>
    </div>
</div>
<div id="exportFiltersWrap" class="sns-exp-filters">
    <label class="sns-exp-field"><span class="sns-exp-lbl">PIC</span><select id="exportPicScope" onchange="updateExportPreviewCount()"><option value="">Semua PIC</option></select></label>
    <p id="exportFilterError" class="sns-exp-error" role="alert" hidden></p>
</div>
HTML;
    $workspace = str_replace('                <!-- Live Preview Count Box -->', $exportFilters . "\n" . '                <!-- Live Preview Count Box -->', $workspace);
    $workspace = str_replace(
        '        </aside>\n\n        <!-- ==================== RIGHT MAIN CONTENT AREA ==================== -->',
        '        </aside>\n\n        <!-- ==================== RIGHT MAIN CONTENT AREA ==================== -->',
        $workspace
    );
    if ($workspaceKey === 'finance') {
        $workspace = str_replace(['Semua Board IT', 'IT Internal', 'IT SNSac', 'Internal IT', 'INTERNAL IT'],
            ['Semua Board Finance', 'Finance Internal', 'Finance SNSac', 'Internal Finance', 'INTERNAL FINANCE'], $workspace);
        $prototypeScript = str_replace(['Semua Board IT', 'IT Staff'], ['Semua Board Finance', 'Finance Staff'], $prototypeScript);
    }
@endphp
<!DOCTYPE html>
<html lang="id" class="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $workspaceKey === 'finance' ? 'Finance Internal' : 'IT Internal' }} — SNSac Kanban & Task Tracker</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>



    <link
        href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('itflow/board.css') }}">
    @if ($user->canManageItflow())
        <link rel="stylesheet" href="{{ asset('itflow/dashboard.css') }}">
        <link rel="stylesheet"
            href="{{ asset('itflow/management-reports.css') }}?v={{ @filemtime(public_path('itflow/management-reports.css')) ?: 1 }}">
    @endif
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>tailwind.config = { darkMode: 'class', theme: { extend: { fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'], mono: ['JetBrains Mono', 'monospace'] }, colors: { brand: { 50: '#eff6ff', 100: '#dbeafe', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8', 900: '#1e3a8a', 950: '#172554' } } } } };</script>
    {!! $prototypeStyle !!}

    {{-- ================================================================
    IT SNSac VISUAL THEME — Refined, Balanced & Full Dark Mode Support
    ================================================================= --}}
    <style>
        /* ═══════════════════════════════════════════════════════════════
           THEME TOKENS (LIGHT & DARK)
        ═══════════════════════════════════════════════════════════════ */
        :root {
            --sns-sidebar-bg: #ffffff;
            --sns-sidebar-brand: #ffffff;
            --sns-sidebar-border: #e2e8f0;
            --sns-sidebar-text: #334155;
            --sns-sidebar-text-active: #ffffff;
            --sns-sidebar-hover: #f1f5f9;
            --sns-sidebar-active: #2563eb;

            --sns-main-bg: #f8fafc;
            --sns-header-bg: #ffffff;
            --sns-header-border: #e2e8f0;
            --sns-toolbar-bg: #ffffff;
            --sns-toolbar-border: #e2e8f0;

            --sns-col-bg: #f1f5f9;
            --sns-col-border: #e2e8f0;
            --sns-col-header-border: #e2e8f0;
            --sns-col-title: #334155;

            --sns-card-bg: #ffffff;
            --sns-card-border: #e2e8f0;
            --sns-card-border-hover: #cbd5e1;
            --sns-card-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
            --sns-card-shadow-hover: 0 6px 16px -2px rgba(15, 23, 42, 0.08), 0 2px 4px -1px rgba(15, 23, 42, 0.04);

            --sns-input-bg: #f8fafc;
            --sns-input-border: #e2e8f0;
            --sns-input-focus-border: #3b82f6;

            --sns-modal-bg: #ffffff;
            --sns-modal-border: #e2e8f0;
            --sns-modal-header-bg: #f8fafc;
            --sns-backdrop: rgba(15, 23, 42, 0.45);
        }

        html.dark {
            --sns-sidebar-bg: #080d1a;
            --sns-sidebar-brand: #050811;
            --sns-sidebar-border: rgba(255, 255, 255, 0.04);
            --sns-sidebar-text: #64748b;
            --sns-sidebar-text-active: #f1f5f9;
            --sns-sidebar-hover: rgba(255, 255, 255, 0.04);
            --sns-sidebar-active: #1d4ed8;

            --sns-main-bg: #090d16;
            --sns-header-bg: #0f172a;
            --sns-header-border: #1e293b;
            --sns-toolbar-bg: #0f172a;
            --sns-toolbar-border: #1e293b;

            --sns-col-bg: #0f172a;
            --sns-col-border: #1e293b;
            --sns-col-header-border: #1e293b;
            --sns-col-title: #94a3b8;

            --sns-card-bg: #182234;
            --sns-card-border: #223049;
            --sns-card-border-hover: #3b82f6;
            --sns-card-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            --sns-card-shadow-hover: 0 8px 20px -3px rgba(0, 0, 0, 0.45);

            --sns-input-bg: #090d16;
            --sns-input-border: #1e293b;
            --sns-input-focus-border: #60a5fa;

            --sns-modal-bg: #0f172a;
            --sns-modal-border: #1e293b;
            --sns-modal-header-bg: #141f36;
            --sns-backdrop: rgba(0, 0, 0, 0.7);
        }

        /* Sidebar: keep selection and disclosure as separate controls. */
        #appSidebar {
            background-color: var(--sns-sidebar-bg) !important;
            border-right: 1px solid var(--sns-sidebar-border) !important;
            box-shadow: 2px 0 12px rgba(15, 23, 42, 0.03) !important;
        }

        html.dark #appSidebar {
            box-shadow: 4px 0 20px rgba(0, 0, 0, 0.12) !important;
        }

        #appSidebar .h-14 {
            background-color: var(--sns-sidebar-brand) !important;
            border-bottom: 1px solid var(--sns-sidebar-border) !important;
        }

        #appSidebar .font-bold.text-base,
        #appSidebar .font-bold.text-base * {
            color: #0f172a !important;
            letter-spacing: -0.015em !important;
        }

        #appSidebar .font-bold.text-base .text-brand-600 {
            color: #2563eb !important;
        }

        html.dark #appSidebar .font-bold.text-base,
        html.dark #appSidebar .font-bold.text-base * {
            color: #ffffff !important;
        }

        html.dark #appSidebar .font-bold.text-base .text-brand-600 {
            color: #60a5fa !important;
        }

        #appSidebar .block.text-\[10px\],
        #appSidebar [class*="text-\[10px\]"][class*="uppercase"] {
            color: #64748b !important;
            letter-spacing: 0.08em !important;
        }

        html.dark #appSidebar .block.text-\[10px\],
        html.dark #appSidebar [class*="text-\[10px\]"][class*="uppercase"] {
            color: rgba(148, 163, 184, 0.6) !important;
        }

        /* + Project button */
        #appSidebar button[onclick="openNewBoardModal()"] {
            background-color: #eef2ff !important;
            border: 1px solid #c7d2fe !important;
            color: #3730a3 !important;
            border-radius: 10px !important;
            transition: all 0.15s ease !important;
        }

        #appSidebar button[onclick="openNewBoardModal()"]:hover {
            background-color: #e0e7ff !important;
            color: #312e81 !important;
            border-color: #a5b4fc !important;
        }

        html.dark #appSidebar button[onclick="openNewBoardModal()"] {
            background-color: rgba(255, 255, 255, 0.05) !important;
            border-color: rgba(255, 255, 255, 0.08) !important;
            color: rgba(226, 232, 240, 0.85) !important;
        }

        html.dark #appSidebar button[onclick="openNewBoardModal()"]:hover {
            background-color: rgba(255, 255, 255, 0.1) !important;
            color: #ffffff !important;
            border-color: rgba(255, 255, 255, 0.15) !important;
        }

        /* Nav "Semua Board IT" */
        #navAllBoardsBtn {
            background-color: transparent !important;
            color: var(--sns-sidebar-text) !important;
            border-radius: 10px !important;
            transition: all 0.15s ease !important;
        }

        #navAllBoardsBtn:hover {
            background-color: var(--sns-sidebar-hover) !important;
            color: #0f172a !important;
        }

        #navAllBoardsBtn.active-scope {
            background-color: var(--sns-sidebar-active) !important;
            color: #ffffff !important;
            box-shadow: 0 2px 10px rgba(37, 99, 235, 0.35) !important;
        }

        #navAllBoardsBtn[class*="bg-brand-600"] {
            background-color: var(--sns-sidebar-active) !important;
            color: #ffffff !important;
        }

        #navAllBoardsBtn[class*="bg-brand-600"]:hover {
            background-color: #1d4ed8 !important;
            color: #ffffff !important;
        }

        html.dark #navAllBoardsBtn {
            background-color: rgba(255, 255, 255, 0.04) !important;
            color: rgba(226, 232, 240, 0.85) !important;
        }

        html.dark #navAllBoardsBtn:hover {
            color: #ffffff !important;
        }

        html.dark #navAllBoardsBtn[class*="bg-brand-600"] {
            background-color: var(--sns-sidebar-active) !important;
            color: #ffffff !important;
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"],
        #sidebarProjectTree button[onclick^="toggleBoardDropdown"] {
            border-radius: 9px !important;
            transition: all 0.15s ease !important;
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"] {
            color: var(--sns-sidebar-text) !important;
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"]:hover {
            background-color: var(--sns-sidebar-hover) !important;
            color: #0f172a !important;
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            background-color: var(--sns-sidebar-active) !important;
            color: #ffffff !important;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.3) !important;
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]:hover {
            background-color: #1d4ed8 !important;
            color: #ffffff !important;
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-50"] {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
            box-shadow: none !important;
        }

        #sidebarProjectTree button[onclick^="selectSidebarScope"][class*="bg-emerald-600"] {
            background-color: #059669 !important;
            color: #ffffff !important;
        }

        #sidebarProjectTree button[onclick^="selectSidebarScope"][class*="bg-emerald-600"]:hover {
            background-color: #047857 !important;
            color: #ffffff !important;
        }

        #sidebarProjectTree button[onclick^="toggleBoardDropdown"] {
            color: inherit !important;
        }

        #sidebarProjectTree button[onclick^="toggleBoardDropdown"]:hover {
            background-color: rgba(37, 99, 235, 0.12) !important;
        }

        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"] {
            color: rgba(203, 213, 225, 0.75) !important;
        }

        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"]:hover {
            color: #ffffff !important;
        }

        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            color: #ffffff !important;
        }

        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-50"] {
            background-color: rgba(37, 99, 235, 0.16) !important;
            color: #93c5fd !important;
        }

        html.dark #sidebarProjectTree button[onclick^="selectSidebarScope"][class*="bg-emerald-600"] {
            color: #ffffff !important;
        }

        #sidebarProjectTree .sns-subproject-row {
            display: flex;
            align-items: center;
            gap: 2px;
        }

        #sidebarProjectTree .sns-subproject-row>button:first-child {
            flex: 1;
            min-width: 0;
        }

        #sidebarProjectTree .sns-sidebar-delete {
            display: inline-grid;
            place-items: center;
            flex: 0 0 auto;
            width: 22px;
            height: 22px;
            padding: 0;
            border-radius: 6px;
            color: #94a3b8 !important;
            background: transparent !important;
            font-size: 16px;
            line-height: 1;
        }

        #sidebarProjectTree .sns-sidebar-delete:hover,
        #sidebarProjectTree .sns-sidebar-delete:focus-visible {
            color: #be123c !important;
            background: #fff1f2 !important;
        }

        html.dark #sidebarProjectTree .sns-sidebar-delete:hover,
        html.dark #sidebarProjectTree .sns-sidebar-delete:focus-visible {
            color: #fda4af !important;
            background: #4c0519 !important;
        }

        #appSidebar ::-webkit-scrollbar {
            width: 3px;
        }

        #appSidebar ::-webkit-scrollbar-track {
            background: transparent;
        }

        #appSidebar ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 99px;
        }

        html.dark #appSidebar ::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.12);
        }

        #appSidebar {
            transition: width .2s ease, min-width .2s ease, transform .2s ease;
        }

        .sidebar-collapse-button {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            flex: 0 0 auto;
            width: 32px;
            height: 32px;
            margin: 0;
            padding: 0;
            border: 1px solid var(--sns-sidebar-border);
            border-radius: 9px;
            background: var(--sns-sidebar-hover);
            color: var(--sns-sidebar-text);
            cursor: pointer;
        }

        .sidebar-collapse-button:hover {
            color: var(--sns-sidebar-active);
        }

        body.sidebar-collapsed #appSidebar {
            width: 0 !important;
            min-width: 0 !important;
            border-right: 0 !important;
            overflow: visible !important;
        }

        body.sidebar-collapsed #appSidebar>* {
            visibility: hidden;
        }

        body.sidebar-collapsed #appSidebar .sns-side-foot {
            visibility: visible;
            position: fixed;
            left: 0;
            bottom: 18px;
            z-index: 60;
            width: 38px;
            height: 42px;
            margin: 0;
            padding: 0;
            border-radius: 0 10px 10px 0;
            box-shadow: 0 5px 18px rgba(15, 23, 42, .2);
        }

        body.sidebar-collapsed #appSidebar .sns-side-foot> :not(#sidebarToggleBtn) {
            display: none;
        }

        body.sidebar-collapsed #sidebarToggleBtn {
            position: absolute;
            inset: 0;
            width: 38px;
            height: 42px;
            border: 0;
            background: transparent;
        }

        @media (max-width: 767px) {
            body.sidebar-collapsed #appSidebar {
                display: flex !important;
            }

            body:not(.sidebar-collapsed) #appSidebar {
                display: flex !important;
                position: fixed;
                inset: 0 auto 0 0;
                z-index: 40;
                width: min(18rem, 85vw) !important;
                min-width: 0 !important;
                height: 100dvh;
                box-shadow: 4px 0 20px rgba(15, 23, 42, .25);
            }
        }

        /* ═══════════════════════════════════════════════════════════════
           MAIN WRAPPER & TOP NAVBAR
        ═══════════════════════════════════════════════════════════════ */
        body,
        #mainAppContainer,
        .flex-1.flex.flex-col.min-w-0 {
            background-color: var(--sns-main-bg) !important;
        }

        header.h-14 {
            background-color: var(--sns-header-bg) !important;
            border-bottom: 1px solid var(--sns-header-border) !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03) !important;
        }

        /* ═══════════════════════════════════════════════════════════════
           FILTER TOOLBAR
        ═══════════════════════════════════════════════════════════════ */
        .shrink-0.bg-white\/80,
        div[class*="bg-white/80"][class*="border-b"],
        div[class*="dark:bg-slate-900/80"][class*="border-b"] {
            background-color: var(--sns-toolbar-bg) !important;
            border-bottom: 1px solid var(--sns-toolbar-border) !important;
        }

        #searchInput {
            background-color: var(--sns-input-bg) !important;
            border-color: var(--sns-input-border) !important;
            border-radius: 10px !important;
            transition: all 0.15s ease !important;
        }

        #searchInput:focus {
            border-color: var(--sns-input-focus-border) !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12) !important;
        }

        /* Filter pill pill containers */
        div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] {
            background-color: var(--sns-col-bg) !important;
            border-color: var(--sns-col-border) !important;
        }

        /* ═══════════════════════════════════════════════════════════════
           KANBAN COLUMNS (CLEAN, SOPHISTICATED, NOT CLOWNISH)
        ═══════════════════════════════════════════════════════════════ */
        main .grid>div[class*="rounded-2xl"] {
            background-color: var(--sns-col-bg) !important;
            border: 1px solid var(--sns-col-border) !important;
            border-radius: 16px !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03) !important;
        }

        main .grid>div[class*="rounded-2xl"]>div:first-child {
            background-color: transparent !important;
            border-bottom: 1px solid var(--sns-col-header-border) !important;
        }

        main .grid>div[class*="rounded-2xl"] h2 {
            color: var(--sns-col-title) !important;
            font-size: 0.75rem !important;
            font-weight: 700 !important;
            letter-spacing: 0.05em !important;
        }

        /* Status indicators - Subtle & professional */
        /* To Do */
        div:has(> div > #col-todo) span.w-2\.5 {
            background-color: #94a3b8 !important;
            box-shadow: none !important;
        }

        #count-todo {
            background-color: rgba(148, 163, 184, 0.18) !important;
            color: inherit !important;
            font-weight: 700 !important;
        }

        /* In Progress */
        div:has(> div > #col-in_progress) span.w-2\.5 {
            background-color: #3b82f6 !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2) !important;
        }

        #count-in_progress {
            background-color: rgba(59, 130, 246, 0.15) !important;
            color: #3b82f6 !important;
            font-weight: 700 !important;
        }

        /* Done */
        div:has(> div > #col-done) span.w-2\.5 {
            background-color: #10b981 !important;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2) !important;
        }

        [id^="count-done"] {
            background-color: rgba(16, 185, 129, 0.15) !important;
            color: #10b981 !important;
            font-weight: 700 !important;
        }

        /* ═══════════════════════════════════════════════════════════════
           TASK CARDS (CLEAN ELEVATED SURFACE)
        ═══════════════════════════════════════════════════════════════ */
        .kanban-task-card,
        [class*="kanban-task-card"] {
            background-color: var(--sns-card-bg) !important;
            border: 1px solid var(--sns-card-border) !important;
            border-radius: 12px !important;
            box-shadow: var(--sns-card-shadow) !important;
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease !important;
            cursor: pointer !important;
        }

        .kanban-task-card:hover {
            border-color: var(--sns-card-border-hover) !important;
            box-shadow: var(--sns-card-shadow-hover) !important;
            transform: translateY(-2px) !important;
        }

        .kanban-task-card:active {
            transform: translateY(0) scale(0.99) !important;
        }

        /* Done tasks slightly dimmed to reduce visual clutter */
        #col-done .kanban-task-card {
            opacity: 0.85;
        }

        #col-done .kanban-task-card:hover {
            opacity: 1;
        }

        /* Sortable ghost / drag */
        .sortable-ghost .kanban-task-card {
            opacity: 0.35 !important;
            border: 2px dashed #3b82f6 !important;
            box-shadow: none !important;
        }

        .sortable-drag .kanban-task-card {
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.22) !important;
            transform: rotate(1.5deg) scale(1.02) !important;
            border-color: #3b82f6 !important;
        }

        /* ═══════════════════════════════════════════════════════════════
           MODAL DIALOGS
        ═══════════════════════════════════════════════════════════════ */
        [class*="fixed"][class*="inset-0"][class*="bg-black"] {
            background-color: var(--sns-backdrop) !important;
            backdrop-filter: blur(4px) !important;
        }

        [class*="bg-white"][class*="rounded-2xl"][class*="shadow-2xl"],
        html.dark [class*="bg-slate-900"][class*="rounded-2xl"][class*="shadow-2xl"] {
            background-color: var(--sns-modal-bg) !important;
            border: 1px solid var(--sns-modal-border) !important;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.35) !important;
            border-radius: 18px !important;
        }

        [class*="bg-white"][class*="rounded-2xl"]>div:first-child[class*="border-b"],
        html.dark [class*="bg-slate-900"][class*="rounded-2xl"]>div:first-child[class*="border-b"] {
            background-color: var(--sns-modal-header-bg) !important;
            border-bottom: 1px solid var(--sns-modal-border) !important;
        }

        /* ═══════════════════════════════════════════════════════════════
           SCROLLBARS
        ═══════════════════════════════════════════════════════════════ */
        .kanban-column::-webkit-scrollbar,
        .kanban-scroll::-webkit-scrollbar {
            width: 5px;
            height: 5px;
        }

        .kanban-column::-webkit-scrollbar-track,
        .kanban-scroll::-webkit-scrollbar-track {
            background: transparent;
        }

        .kanban-column::-webkit-scrollbar-thumb,
        .kanban-scroll::-webkit-scrollbar-thumb {
            background-color: rgba(148, 163, 184, 0.25);
            border-radius: 99px;
        }

        .kanban-column::-webkit-scrollbar-thumb:hover,
        .kanban-scroll::-webkit-scrollbar-thumb:hover {
            background-color: rgba(148, 163, 184, 0.45);
        }

        /* Focus outline */
        :focus-visible {
            outline: 2px solid #3b82f6 !important;
            outline-offset: 2px !important;
        }
    </style>

    {{-- SNS FLUENT LAYER — glass/mica, reveal highlight, aurora, motion. --}}
    <script>
        document.documentElement.classList.add('sns-boot');
        setTimeout(function () { document.documentElement.classList.remove('sns-boot'); }, 1800);
    </script>
    <style id="sns-fluent">
        /* ═══ 1. TOKEN: permukaan kaca (acrylic) ═══ */
        :root {
            --sns-ease: cubic-bezier(.2, .8, .2, 1);
            --sns-spring: cubic-bezier(.34, 1.56, .64, 1);
            --sns-header-bg: rgba(255, 255, 255, .72);
            --sns-toolbar-bg: rgba(255, 255, 255, .6);
            --sns-col-bg: rgba(241, 245, 249, .62);
            --sns-col-border: rgba(203, 213, 225, .75);
            --sns-card-shadow: 0 1px 2px rgba(15, 23, 42, .05), 0 2px 6px -2px rgba(15, 23, 42, .06), inset 0 1px 0 rgba(255, 255, 255, .95);
            --sns-card-shadow-hover: 0 18px 32px -14px rgba(37, 99, 235, .38), 0 4px 10px -4px rgba(15, 23, 42, .1), inset 0 1px 0 rgba(255, 255, 255, .95);
            --sns-spot: rgba(59, 130, 246, .16);
        }

        html.dark {
            --sns-header-bg: rgba(15, 23, 42, .68);
            --sns-toolbar-bg: rgba(15, 23, 42, .55);
            --sns-col-bg: rgba(15, 23, 42, .58);
            --sns-col-border: rgba(51, 65, 85, .6);
            --sns-card-shadow: 0 1px 3px rgba(0, 0, 0, .35), inset 0 1px 0 rgba(255, 255, 255, .05);
            --sns-card-shadow-hover: 0 18px 34px -12px rgba(0, 0, 0, .65), 0 0 0 1px rgba(96, 165, 250, .35), 0 0 28px -6px rgba(59, 130, 246, .35), inset 0 1px 0 rgba(255, 255, 255, .07);
            --sns-spot: rgba(96, 165, 250, .2);
        }

        /* ═══ 2. LATAR: aurora bergerak + grid titik yang "menyala" di dekat kursor ═══ */
        #mainAppContainer,
        .flex-1.flex.flex-col.min-w-0 {
            background-color: transparent !important;
        }

        html {
            scroll-behavior: smooth;
        }

        body::before {
            content: "";
            position: fixed;
            inset: -25%;
            z-index: -2;
            pointer-events: none;
            background:
                radial-gradient(40% 36% at 18% 24%, rgba(59, 130, 246, .17), transparent 70%),
                radial-gradient(34% 34% at 82% 18%, rgba(139, 92, 246, .13), transparent 70%),
                radial-gradient(40% 40% at 64% 86%, rgba(6, 182, 212, .12), transparent 70%);
            animation: sns-aurora 30s ease-in-out infinite alternate;
            will-change: transform;
        }

        html.dark body::before {
            background:
                radial-gradient(40% 36% at 18% 24%, rgba(37, 99, 235, .26), transparent 70%),
                radial-gradient(34% 34% at 82% 18%, rgba(124, 58, 237, .2), transparent 70%),
                radial-gradient(40% 40% at 64% 86%, rgba(8, 145, 178, .16), transparent 70%);
        }

        @keyframes sns-aurora {
            to {
                transform: translate3d(4%, 3%, 0) rotate(6deg) scale(1.08);
            }
        }

        body::after {
            /* aura mengikuti kursor */
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background: radial-gradient(560px circle at var(--px, 72%) var(--py, 8%), rgba(59, 130, 246, .09), transparent 65%);
        }

        html::before {
            /* grid titik, hanya terlihat di sekitar kursor */
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background-image: radial-gradient(circle, rgba(71, 85, 105, .35) 1px, transparent 1.6px);
            background-size: 24px 24px;
            -webkit-mask-image: radial-gradient(380px circle at var(--px, 72%) var(--py, 8%), #000, transparent 70%);
            mask-image: radial-gradient(380px circle at var(--px, 72%) var(--py, 8%), #000, transparent 70%);
            opacity: .55;
        }

        html.dark::before {
            background-image: radial-gradient(circle, rgba(148, 163, 184, .4) 1px, transparent 1.6px);
        }

        /* ═══ 3. HEADER & TOOLBAR: kaca + garis cahaya bergerak ═══ */
        header.h-14 {
            backdrop-filter: blur(16px) saturate(1.5);
            -webkit-backdrop-filter: blur(16px) saturate(1.5);
        }

        header.h-14:not(.sticky):not(.fixed):not(.absolute):not(.relative) {
            position: relative;
        }

        header.h-14::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: -1px;
            height: 2px;
            background: linear-gradient(90deg, transparent, #3b82f6, #8b5cf6, #06b6d4, transparent);
            background-size: 220% 100%;
            opacity: .75;
            pointer-events: none;
            animation: sns-flow 7s linear infinite;
        }

        @keyframes sns-flow {
            from {
                background-position: 120% 0;
            }

            to {
                background-position: -120% 0;
            }
        }

        div[class*="bg-white/80"][class*="border-b"],
        div[class*="dark:bg-slate-900/80"][class*="border-b"] {
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }

        #searchInput {
            transition: border-color .2s, box-shadow .25s, background-color .2s, scale .25s var(--sns-ease) !important;
        }

        #searchInput:focus {
            scale: 1.015;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, .16), 0 10px 24px -12px rgba(59, 130, 246, .5) !important;
        }

        div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] {
            backdrop-filter: blur(8px);
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, .05);
        }

        div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] button {
            transition: all .2s var(--sns-ease);
        }

        /* Tombol: efek tekan + kilau lewat saat hover */
        header button,
        main button {
            transition: scale .14s var(--sns-ease), background-color .2s, box-shadow .25s, border-color .2s, color .2s;
        }

        header button:active,
        main button:active {
            scale: .96;
        }

        header button[class*="bg-brand-"],
        main button[class*="bg-brand-"] {
            background-image: linear-gradient(115deg, transparent 35%, rgba(255, 255, 255, .38) 50%, transparent 65%);
            background-size: 260% 100%;
            background-position: 130% 0;
            background-repeat: no-repeat;
            transition: background-position .75s var(--sns-ease), scale .14s var(--sns-ease), box-shadow .25s;
        }

        header button[class*="bg-brand-"]:hover,
        main button[class*="bg-brand-"]:hover {
            background-position: -30% 0;
            box-shadow: 0 10px 22px -8px rgba(37, 99, 235, .6);
        }

        /* ═══ 4. SIDEBAR: gradien, logo hidup, item aktif menyala, reveal highlight ═══ */
        #appSidebar {
            background-image: linear-gradient(180deg, rgba(59, 130, 246, .07), transparent 260px);
        }

        html.dark #appSidebar {
            background-image: linear-gradient(180deg, rgba(59, 130, 246, .12), transparent 280px);
        }

        #appSidebar .h-14 img {
            transition: rotate .45s var(--sns-spring), scale .45s var(--sns-spring);
            filter: drop-shadow(0 3px 6px rgba(37, 99, 235, .28));
        }

        #appSidebar .h-14:hover img {
            rotate: -8deg;
            scale: 1.1;
        }

        @supports (background-clip: text) or (-webkit-background-clip: text) {
            #appSidebar .font-bold.text-base {
                background: linear-gradient(90deg, #0f172a, #2563eb 70%);
                -webkit-background-clip: text;
                background-clip: text;
                -webkit-text-fill-color: transparent;
            }

            html.dark #appSidebar .font-bold.text-base {
                background-image: linear-gradient(90deg, #fff, #93c5fd 75%);
            }
        }

        #navAllBoardsBtn.active-scope,
        #navAllBoardsBtn[class*="bg-brand-600"],
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            background-image: linear-gradient(135deg, #3b82f6, #2563eb 55%, #4f46e5) !important;
            box-shadow: 0 8px 18px -6px rgba(37, 99, 235, .6), inset 0 1px 0 rgba(255, 255, 255, .28) !important;
        }

        /* Reveal highlight (Fluent): lingkaran cahaya mengikuti kursor di item */
        #navAllBoardsBtn:not(.active-scope):not([class*="bg-brand-600"]):hover,
        #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):hover,
        #appSidebar button[onclick="openNewBoardModal()"]:hover {
            background-image: radial-gradient(130px circle at var(--mx, 50%) var(--my, 50%), var(--sns-spot), transparent 75%) !important;
        }

        #navAllBoardsBtn svg:first-child {
            transition: transform .25s var(--sns-spring);
        }

        #navAllBoardsBtn:hover svg:first-child {
            transform: translateX(2px) scale(1.12) rotate(-4deg);
        }

        #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):hover {
            transform: translateX(3px);
        }

        #appSidebar button[onclick="openNewBoardModal()"]:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 14px -6px rgba(79, 70, 229, .45) !important;
        }

        /* ═══ 5. KOLOM: kaca, aksen status bercahaya, highlight saat drag ═══ */
        main .grid>div[class*="rounded-2xl"] {
            --col-accent: #94a3b8;
            position: relative;
            backdrop-filter: blur(14px) saturate(1.35);
            -webkit-backdrop-filter: blur(14px) saturate(1.35);
            transition: border-color .25s, box-shadow .3s, background-color .25s !important;
        }

        main .grid>div[class*="rounded-2xl"]:hover {
            box-shadow: 0 14px 34px -18px rgba(15, 23, 42, .3) !important;
        }

        div:has(> div > #col-in_progress) {
            --col-accent: #3b82f6 !important;
        }

        div:has(> div > #col-done) {
            --col-accent: #10b981 !important;
        }

        main .grid>div[class*="rounded-2xl"]::before {
            content: "";
            position: absolute;
            top: -1px;
            left: 14px;
            right: 14px;
            height: 3px;
            border-radius: 0 0 4px 4px;
            background: linear-gradient(90deg, transparent, var(--col-accent), transparent);
            box-shadow: 0 3px 16px var(--col-accent);
            opacity: .9;
            pointer-events: none;
            background: linear-gradient(90deg, transparent, var(--col-accent), transparent) !important;
        }

        /* kolom tujuan menyala saat kartu diseret ke atasnya */
        main .grid>div[class*="rounded-2xl"]:has(.sortable-ghost) {
            border-color: color-mix(in srgb, var(--col-accent) 65%, transparent) !important;
            background-color: color-mix(in srgb, var(--col-accent) 8%, var(--sns-col-bg)) !important;
            box-shadow: 0 0 0 4px color-mix(in srgb, var(--col-accent) 14%, transparent), 0 24px 44px -22px var(--col-accent) !important;
        }

        main .grid>div[class*="rounded-2xl"] h2 {
            transition: letter-spacing .3s var(--sns-ease);
        }

        main .grid>div[class*="rounded-2xl"]:hover h2 {
            letter-spacing: .08em !important;
        }

        div:has(> div > #col-in_progress) span.w-2\.5,
        div:has(> div > #col-todo) span.w-2\.5,
        div:has(> div > #col-done) span.w-2\.5 {
            position: relative;
        }

        div:has(> div > #col-in_progress) span.w-2\.5::after {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: inherit;
            background: #3b82f6;
            animation: sns-ping 2.4s ease-out infinite;
            pointer-events: none;
        }

        @keyframes sns-ping {
            0% {
                transform: scale(1);
                opacity: .6;
            }

            70%,
            100% {
                transform: scale(3);
                opacity: 0;
            }
        }

        [id^="count-"] {
            font-variant-numeric: tabular-nums;
            display: inline-block;
        }

        [id^="count-"].sns-bump {
            animation: sns-bump .45s var(--sns-spring);
        }

        @keyframes sns-bump {
            0% {
                transform: scale(1);
            }

            40% {
                transform: scale(1.35);
            }

            100% {
                transform: scale(1);
            }
        }

        /* ═══ 6. KARTU TUGAS: reveal, aksen, kedalaman, tint status ═══ */
        .kanban-task-card {
            position: relative;
            transition: transform .25s var(--sns-ease), box-shadow .3s, border-color .2s !important;
        }

        .kanban-task-card:hover {
            transform: translateY(-4px) !important;
        }

        .kanban-task-card:active {
            transform: translateY(-1px) scale(.985) !important;
        }

        .kanban-task-card::before {
            content: "";
            position: absolute;
            left: -1px;
            top: 12px;
            bottom: 12px;
            width: 4px;
            border-radius: 0 4px 4px 0;
            background: linear-gradient(180deg, #60a5fa, #6366f1);
            box-shadow: 0 0 12px rgba(96, 165, 250, .7);
            opacity: 0;
            transform: scaleY(.2);
            transition: transform .3s var(--sns-spring), opacity .2s;
            pointer-events: none;
        }

        .kanban-task-card:hover::before {
            opacity: 1;
            transform: scaleY(1);
        }

        .kanban-task-card::after {
            /* reveal highlight */
            content: "";
            position: absolute;
            inset: 0;
            border-radius: inherit;
            pointer-events: none;
            background: radial-gradient(190px circle at var(--mx, 50%) var(--my, 50%), var(--sns-spot), transparent 72%);
            opacity: 0;
            transition: opacity .3s;
        }

        .kanban-task-card:hover::after {
            opacity: 1;
        }

        #col-in_progress .kanban-task-card {
            background-image: linear-gradient(135deg, rgba(59, 130, 246, .06), transparent 45%);
        }

        #col-done .kanban-task-card {
            background-image: linear-gradient(135deg, rgba(16, 185, 129, .08), transparent 45%);
        }

        .sortable-chosen .kanban-task-card {
            box-shadow: 0 0 0 2px rgba(59, 130, 246, .5) !important;
        }

        .sortable-drag .kanban-task-card {
            box-shadow: 0 28px 50px -12px rgba(0, 0, 0, .35), 0 0 36px -4px rgba(59, 130, 246, .55) !important;
        }

        .sortable-ghost .kanban-task-card {
            animation: sns-ghost 1.2s ease-in-out infinite alternate;
        }

        .sortable-ghost .kanban-task-card::before,
        .sortable-ghost .kanban-task-card::after,
        .sortable-drag .kanban-task-card::before {
            opacity: 0 !important;
        }

        @keyframes sns-ghost {
            to {
                border-color: rgba(99, 102, 241, .9);
            }
        }

        @keyframes sns-rise {
            from {
                opacity: 0;
                translate: 0 14px;
                scale: .97;
                filter: blur(4px);
            }
        }

        .kanban-task-card.sns-in {
            animation: sns-rise .5s var(--sns-ease) backwards;
            animation-delay: calc(var(--i, 0) * 45ms);
        }

        /* ═══ 7. MODAL: kaca + pop dengan pegas ═══ */
        @keyframes sns-fade {
            from {
                opacity: 0;
            }
        }

        @keyframes sns-pop {
            from {
                opacity: 0;
                translate: 0 18px;
                scale: .94;
            }
        }

        [class*="fixed"][class*="inset-0"][class*="bg-black"] {
            backdrop-filter: blur(8px) saturate(1.2) !important;
            animation: sns-fade .2s ease backwards;
        }

        [class*="bg-white"][class*="rounded-2xl"][class*="shadow-2xl"],
        html.dark [class*="bg-slate-900"][class*="rounded-2xl"][class*="shadow-2xl"] {
            animation: sns-pop .38s var(--sns-spring) backwards;
            background-image: linear-gradient(180deg, rgba(59, 130, 246, .07), transparent 140px);
        }

        dialog.board-modal[open] {
            animation: sns-pop .34s var(--sns-spring) backwards;
        }

        dialog.board-modal[open]::backdrop {
            backdrop-filter: blur(8px);
            animation: sns-fade .2s ease backwards;
        }

        [data-modal-close] {
            transition: rotate .3s var(--sns-spring), background-color .2s;
        }

        [data-modal-close]:hover {
            rotate: 90deg;
        }

        :is(input, select, textarea) {
            transition: border-color .2s, box-shadow .25s, background-color .2s;
        }

        :is(input, select, textarea):focus {
            box-shadow: 0 0 0 4px rgba(59, 130, 246, .15);
        }

        /* ═══ 8. ANIMASI MASUK HALAMAN (sekali saat dibuka) ═══ */
        @keyframes sns-slide-x {
            from {
                opacity: 0;
                translate: -16px 0;
            }
        }

        @keyframes sns-drop {
            from {
                opacity: 0;
                translate: 0 -12px;
            }
        }

        .sns-boot #appSidebar {
            animation: sns-slide-x .6s var(--sns-ease) backwards;
        }

        .sns-boot header.h-14 {
            animation: sns-drop .6s var(--sns-ease) .08s backwards;
        }

        .sns-boot main .grid>div[class*="rounded-2xl"] {
            animation: sns-rise .7s var(--sns-ease) backwards;
        }

        .sns-boot main .grid>div:nth-child(1) {
            animation-delay: .15s;
        }

        .sns-boot main .grid>div:nth-child(2) {
            animation-delay: .26s;
        }

        .sns-boot main .grid>div:nth-child(3) {
            animation-delay: .37s;
        }

        .sns-boot main .grid>div:nth-child(4) {
            animation-delay: .48s;
        }

        .sns-boot .kanban-task-card.sns-in {
            animation-delay: calc(.4s + var(--i, 0) * 45ms);
        }

        /* Animate only the theme control, not every card and sidebar node. */
        header button[onclick="toggleDarkMode()"] {
            position: relative;
        }

        header button[onclick="toggleDarkMode()"].sns-theme-switch svg {
            animation: sns-theme-icon .32s ease-out;
        }

        header button[onclick="toggleDarkMode()"].sns-theme-switch::after {
            content: '';
            position: absolute;
            inset: -7px;
            border: 2px solid #60a5fa;
            border-radius: 50%;
            pointer-events: none;
            animation: sns-theme-ring .36s ease-out both;
        }

        @keyframes sns-theme-icon {
            50% {
                transform: rotate(35deg) scale(1.25);
            }
        }

        @keyframes sns-theme-ring {
            from {
                opacity: .8;
                transform: scale(.55);
            }

            to {
                opacity: 0;
                transform: scale(1.4);
            }
        }

        @media (prefers-reduced-motion: reduce) {

            header button[onclick="toggleDarkMode()"].sns-theme-switch svg,
            header button[onclick="toggleDarkMode()"].sns-theme-switch::after {
                animation: none !important;
            }

            *,
            *::before,
            *::after {
                animation: none !important;
            }

            .kanban-task-card,
            header button,
            main button {
                transition: none !important;
            }

            html {
                scroll-behavior: auto;
            }
        }
    </style>

    {{-- ================================================================
    SNS CHROME — penyempurnaan sidebar & navbar (menimpa Fluent layer di atasnya)
    ================================================================= --}}
    <style id="sns-chrome">
        /* ═══ NAVBAR ═══ */
        #appSidebar .h-14,
        header.h-14 {
            height: 64px !important;
        }

        /* sejajar & lebih lega */
        header.h-14 {
            padding-inline: 1.25rem;
            box-shadow: 0 1px 0 var(--sns-header-border), 0 14px 34px -22px rgba(37, 99, 235, .5) !important;
            transition: box-shadow .3s ease;
        }

        html.sns-scrolled header.h-14 {
            box-shadow: 0 1px 0 var(--sns-header-border), 0 18px 36px -16px rgba(15, 23, 42, .3) !important;
        }

        header.h-14::before {
            /* kilau halus lewat tiap beberapa detik */
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(105deg, transparent 40%, rgba(96, 165, 250, .16) 50%, transparent 60%);
            background-size: 300% 100%;
            background-position: 150% 0;
            animation: sns-sheen 10s ease-in-out infinite;
        }

        @keyframes sns-sheen {

            0%,
            62% {
                background-position: 150% 0;
            }

            100% {
                background-position: -50% 0;
            }
        }

        @supports (background-clip: text) or (-webkit-background-clip: text) {
            header.h-14 :is(h1, h2) {
                font-weight: 800;
                letter-spacing: -.015em;
                background: linear-gradient(90deg, #0f172a, #1d4ed8 80%);
                -webkit-background-clip: text;
                background-clip: text;
                -webkit-text-fill-color: transparent;
            }

            html.dark header.h-14 :is(h1, h2) {
                background-image: linear-gradient(90deg, #fff, #93c5fd 85%);
            }
        }

        /* Tombol aksi: kaca bulat yang menyala saat di-hover */
        header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]) {
            border-radius: 12px;
        }

        header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):hover {
            background-color: rgba(59, 130, 246, .1);
            box-shadow: 0 0 0 1px rgba(59, 130, 246, .24), 0 10px 20px -12px rgba(37, 99, 235, .65);
            translate: 0 -1px;
        }

        header.h-14 button svg {
            transition: scale .25s var(--sns-spring), rotate .35s var(--sns-spring);
        }

        header.h-14 button:hover svg {
            scale: 1.14;
        }

        header.h-14 button[onclick*="heme"]:hover svg,
        header.h-14 button[onclick*="ark"]:hover svg {
            rotate: 28deg;
        }

        /* Avatar / inisial user: cincin gradasi */
        header.h-14 [class*="rounded-full"][class*="w-8"]:not(button),
        header.h-14 [class*="rounded-full"][class*="w-9"]:not(button) {
            box-shadow: 0 0 0 2px var(--sns-header-bg), 0 0 0 4px rgba(99, 102, 241, .4), 0 6px 14px -4px rgba(79, 70, 229, .5);
            transition: scale .25s var(--sns-spring), box-shadow .25s;
        }

        header.h-14 [class*="rounded-full"][class*="w-8"]:not(button):hover,
        header.h-14 [class*="rounded-full"][class*="w-9"]:not(button):hover {
            scale: 1.08;
        }

        /* ═══ SIDEBAR ═══ */
        #appSidebar {
            /* tepi kanan bergradasi */
            border-image: linear-gradient(180deg, transparent, rgba(59, 130, 246, .55) 28%, rgba(139, 92, 246, .45) 72%, transparent) 1 !important;
        }

        #appSidebar .h-14 div:has(> img) {
            animation: sns-breathe 4.5s ease-in-out infinite;
        }

        @keyframes sns-breathe {

            0%,
            100% {
                filter: drop-shadow(0 0 3px rgba(59, 130, 246, .25));
            }

            50% {
                filter: drop-shadow(0 0 12px rgba(59, 130, 246, .6));
            }
        }

        /* Label seksi dengan garis pemisah memudar */
        #appSidebar .block.text-\[10px\],
        #appSidebar [class*="text-\[10px\]"][class*="uppercase"] {
            display: flex !important;
            align-items: center;
            gap: .6rem;
            font-weight: 800 !important;
        }

        #appSidebar .block.text-\[10px\]::after,
        #appSidebar [class*="text-\[10px\]"][class*="uppercase"]::after {
            content: "";
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, rgba(148, 163, 184, .4), transparent);
        }

        /* Item: lebih lega, tebal, dan punya bar penanda saat aktif */
        #navAllBoardsBtn,
        #sidebarProjectTree [onclick^="selectSidebarScope"] {
            position: relative;
            font-weight: 600;
            min-height: 38px;
        }

        #navAllBoardsBtn {
            border-radius: 12px !important;
        }

        #navAllBoardsBtn.active-scope::before,
        #navAllBoardsBtn[class*="bg-brand-600"]::before,
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]::before,
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-emerald-600"]::before {
            content: "";
            position: absolute;
            left: 5px;
            top: 50%;
            width: 3px;
            height: 52%;
            border-radius: 3px;
            translate: 0 -50%;
            background: rgba(255, 255, 255, .95);
            box-shadow: 0 0 10px rgba(255, 255, 255, .85);
            animation: sns-bar .45s var(--sns-spring) backwards;
        }

        @keyframes sns-bar {
            from {
                scale: 1 0;
                opacity: 0;
            }
        }

        #navAllBoardsBtn:active,
        #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):active {
            background-image: radial-gradient(220px circle at var(--mx, 50%) var(--my, 50%), rgba(59, 130, 246, .32), transparent 70%) !important;
        }

        /* Garis pemandu pohon sub-project */
        #sidebarProjectTree .sns-subproject-row {
            position: relative;
        }

        #sidebarProjectTree .sns-subproject-row::before {
            content: "";
            position: absolute;
            left: -7px;
            top: 0;
            bottom: 0;
            border-left: 1px dashed rgba(148, 163, 184, .4);
        }

        #sidebarProjectTree .sns-subproject-row::after {
            content: "";
            position: absolute;
            left: -7px;
            top: 50%;
            width: 6px;
            border-top: 1px dashed rgba(148, 163, 184, .4);
        }

        /* Area scroll memudar di ujung atas/bawah */
        #appSidebar .overflow-y-auto {
            -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 10px, #000 calc(100% - 18px), transparent 100%);
            mask-image: linear-gradient(to bottom, transparent 0, #000 10px, #000 calc(100% - 18px), transparent 100%);
        }

        /* Kartu status di dasar sidebar (jam WIB live) */
        .sns-side-foot {
            display: flex;
            align-items: center;
            gap: .7rem;
            margin: .5rem .75rem .85rem;
            padding: .65rem .85rem;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(59, 130, 246, .1), rgba(139, 92, 246, .08));
            border: 1px solid rgba(99, 102, 241, .2);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .5);
            font-size: 11.5px;
            line-height: 1.3;
            color: #64748b;
            animation: sns-rise .6s var(--sns-ease) .7s backwards;
        }

        .sns-side-foot b {
            display: block;
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
            letter-spacing: -.01em;
        }

        html.dark .sns-side-foot {
            color: #94a3b8;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .06);
        }

        html.dark .sns-side-foot b {
            color: #f1f5f9;
        }

        .sns-dot {
            flex: none;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #10b981;
            animation: sns-live 2.2s ease-out infinite;
        }

        @keyframes sns-live {
            0% {
                box-shadow: 0 0 0 0 rgba(16, 185, 129, .55);
            }

            70%,
            100% {
                box-shadow: 0 0 0 9px rgba(16, 185, 129, 0);
            }
        }
    </style>

    {{-- SNS FIX — perbaikan hasil screenshot: ikon item aktif tak terlihat, bar terlalu tebal, glow terlalu besar, logo
    gelap di dark mode --}}
    <style id="sns-fix">
        /* 1) Ikon "Semua Board IT": dulu hampir menyatu dengan latar biru → paksa putih penuh + beri tile kaca */
        #navAllBoardsBtn svg:first-child {
            box-sizing: content-box;
            padding: 4px;
            border-radius: 8px;
            background: rgba(59, 130, 246, .1);
            transition: transform .25s var(--sns-spring), background-color .2s;
        }

        html.dark #navAllBoardsBtn svg:first-child {
            background: rgba(148, 163, 184, .12);
        }

        #navAllBoardsBtn.active-scope svg,
        #navAllBoardsBtn[class*="bg-brand-600"] svg,
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] svg,
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-emerald-600"] svg {
            color: #fff !important;
            opacity: 1 !important;
        }

        #navAllBoardsBtn.active-scope svg:first-child,
        #navAllBoardsBtn[class*="bg-brand-600"] svg:first-child {
            background: rgba(255, 255, 255, .2) !important;
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .18);
        }

        /* 2) Bar penanda aktif: lebih pendek & tipis, tidak menempel ke ikon */
        #navAllBoardsBtn.active-scope::before,
        #navAllBoardsBtn[class*="bg-brand-600"]::before,
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]::before,
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-emerald-600"]::before {
            left: 4px;
            height: 36%;
            width: 3px;
            box-shadow: 0 0 6px rgba(255, 255, 255, .6);
        }

        /* 3) Glow item aktif dikecilkan (sebelumnya melebar dan tampak kotor) */
        #navAllBoardsBtn.active-scope,
        #navAllBoardsBtn[class*="bg-brand-600"],
        #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            box-shadow: 0 6px 12px -8px rgba(37, 99, 235, .65), inset 0 1px 0 rgba(255, 255, 255, .22) !important;
        }

        /* 4) Logo: tile kaca di belakang + terangkan warna biru gelapnya di dark mode */
        #appSidebar .h-14 div:has(> img) {
            position: relative;
            isolation: isolate;
        }

        #appSidebar .h-14 div:has(> img)::before {
            content: "";
            position: absolute;
            inset: -5px;
            z-index: -1;
            border-radius: 14px;
            background: linear-gradient(135deg, #fff, #eef4ff);
            box-shadow: inset 0 0 0 1px rgba(59, 130, 246, .2), 0 6px 14px -8px rgba(37, 99, 235, .5);
        }

        html.dark #appSidebar .h-14 div:has(> img)::before {
            background: linear-gradient(135deg, rgba(255, 255, 255, .1), rgba(255, 255, 255, .03));
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .12), 0 8px 18px -10px rgba(59, 130, 246, .7);
        }

        html.dark #appSidebar .h-14 img {
            filter: brightness(1.55) saturate(1.2) drop-shadow(0 0 8px rgba(96, 165, 250, .5));
        }

        /* 5) Subjudul "INTERNAL IT": kontras lebih baik */
        html.dark #appSidebar .h-14 [class*="uppercase"] {
            color: #9fb0cf !important;
            letter-spacing: .12em;
            font-weight: 700;
        }

        /* 6) Tombol + Project: ikon ikut hidup saat di-hover */
        #appSidebar button[onclick="openNewBoardModal()"] svg {
            transition: scale .25s var(--sns-spring), rotate .3s var(--sns-spring);
        }

        #appSidebar button[onclick="openNewBoardModal()"]:hover svg {
            scale: 1.15;
            rotate: -6deg;
        }
    </style>

    {{-- SNS SOFT — melembutkan kontras sidebar di dark mode (item aktif jadi kaca berwarna, brand menyatu dengan
    sidebar) --}}
    <style id="sns-soft">
        /* Sidebar sedikit lebih terang & brand tidak lagi band hitam */
        html.dark #appSidebar {
            background-color: #0c1426 !important;
        }

        html.dark #appSidebar .h-14 {
            background-color: transparent !important;
            border-bottom: 1px solid rgba(148, 163, 184, .1) !important;
        }

        html.dark #appSidebar .h-14 img {
            filter: brightness(1.25) saturate(1.1) drop-shadow(0 0 6px rgba(96, 165, 250, .35));
        }

        html.dark #appSidebar .h-14 div:has(> img)::before {
            background: rgba(148, 163, 184, .08);
            box-shadow: inset 0 0 0 1px rgba(148, 163, 184, .14);
        }

        /* Item aktif: kaca biru lembut + garis tipis, bukan blok biru solid */
        html.dark #navAllBoardsBtn.active-scope,
        html.dark #navAllBoardsBtn[class*="bg-brand-600"],
        html.dark #navAllBoardsBtn[class*="bg-brand-600"]:hover,
        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"],
        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]:hover {
            background-color: rgba(59, 130, 246, .12) !important;
            background-image: linear-gradient(135deg, rgba(59, 130, 246, .26), rgba(99, 102, 241, .12)) !important;
            box-shadow: inset 0 0 0 1px rgba(96, 165, 250, .28) !important;
            color: #dbeafe !important;
        }

        html.dark #navAllBoardsBtn[class*="bg-brand-600"]:hover,
        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]:hover {
            background-color: rgba(59, 130, 246, .18) !important;
        }

        html.dark #navAllBoardsBtn.active-scope svg,
        html.dark #navAllBoardsBtn[class*="bg-brand-600"] svg,
        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] svg {
            color: #93c5fd !important;
        }

        html.dark #navAllBoardsBtn.active-scope svg:first-child,
        html.dark #navAllBoardsBtn[class*="bg-brand-600"] svg:first-child {
            background: rgba(96, 165, 250, .16) !important;
            box-shadow: none;
        }

        html.dark #navAllBoardsBtn.active-scope::before,
        html.dark #navAllBoardsBtn[class*="bg-brand-600"]::before,
        html.dark #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]::before {
            background: #60a5fa;
            box-shadow: 0 0 8px rgba(96, 165, 250, .6);
        }

        /* Tombol + Project: teks & garis tidak terlalu terang */
        html.dark #appSidebar button[onclick="openNewBoardModal()"] {
            color: #c4cfe3 !important;
            border-color: rgba(148, 163, 184, .18) !important;
            background-color: rgba(255, 255, 255, .035) !important;
        }

        html.dark #appSidebar button[onclick="openNewBoardModal()"]:hover {
            color: #fff !important;
            border-color: rgba(96, 165, 250, .4) !important;
        }
    </style>

    {{-- SNS LIGHT — tema terang senada login; mode gelap tidak tersentuh. --}}
    <style id="sns-light">
        /* ═══ 1. TOKEN: lapisan jelas → latar < kolom < kartu ═══ */
        html:not(.dark) {
            --sns-sidebar-bg: #c6defe;
            --sns-sidebar-border: #b4c3ea;
            --sns-sidebar-text: #3a4a7a;
            --sns-sidebar-hover: rgba(255, 255, 255, .72);
            --sns-sidebar-active: #3d55c9;

            --sns-main-bg: #dbe9ff;
            --sns-header-bg: rgba(255, 255, 255, .94);
            --sns-header-border: #c9d5f2;
            --sns-toolbar-bg: rgba(255, 255, 255, .84);
            --sns-toolbar-border: #c9d5f2;

            --sns-col-bg: rgba(184, 207, 248, .96);
            --sns-col-border: #8fb0ec;
            --sns-col-header-border: #8fb0ec;
            --sns-col-title: #1f3277;

            --sns-card-bg: #ffffff;
            --sns-card-border: #b0c6f0;
            --sns-card-border-hover: #7f93dc;
            --sns-card-shadow: 0 1px 2px rgba(22, 37, 92, .10), 0 6px 12px -6px rgba(50, 90, 160, .25), inset 0 1px 0 #fff;
            --sns-card-shadow-hover: 0 18px 32px -14px rgba(61, 85, 201, .45), 0 4px 10px -4px rgba(22, 37, 92, .14), inset 0 1px 0 #fff;
            --sns-spot: rgba(61, 85, 201, .12);

            --sns-input-bg: #f1f5ff;
            --sns-input-border: #c9d5f2;
            --sns-input-focus-border: #3d55c9;

            --sns-modal-bg: #ffffff;
            --sns-modal-border: #b4c3ea;
            --sns-modal-header-bg: #eef4ff;
            --sns-backdrop: rgba(22, 37, 92, .5);
        }

        /* ═══ 2. LATAR HALAMAN: gradien + blob seperti login ═══ */
        html:not(.dark) body {
            background-image: linear-gradient(135deg, #d6e7ff 0%, #eef5ff 45%, #cfe6ff 100%);
            background-attachment: fixed;
        }

        html:not(.dark) body::before {
            background:
                radial-gradient(40% 36% at 14% 18%, rgba(110, 155, 232, .5), transparent 70%),
                radial-gradient(34% 34% at 88% 12%, rgba(90, 150, 230, .4), transparent 70%),
                radial-gradient(40% 40% at 66% 90%, rgba(120, 200, 245, .55), transparent 70%);
        }

        html:not(.dark)::before {
            background-image: radial-gradient(circle, rgba(61, 85, 201, .3) 1px, transparent 1.6px);
        }

        /* ═══ 3. SIDEBAR: panel biru muda seperti sisi kiri login ═══ */
        html:not(.dark) #appSidebar {
            background-color: #c6defe !important;
            background-image: linear-gradient(160deg, #c6defe 0%, #b6d4fd 50%, #aee3fd 100%) !important;
            box-shadow: 4px 0 18px -8px rgba(50, 90, 160, .3) !important;
        }

        html:not(.dark) #appSidebar .h-14 {
            background-color: rgba(255, 255, 255, .35) !important;
            border-bottom: 1px solid rgba(61, 85, 201, .18) !important;
        }

        @supports (background-clip: text) or (-webkit-background-clip: text) {
            html:not(.dark) #appSidebar .font-bold.text-base {
                background-image: linear-gradient(90deg, #16255c, #3d55c9 80%);
            }

            html:not(.dark) header.h-14 :is(h1, h2) {
                background-image: linear-gradient(90deg, #16255c, #3d55c9 85%);
            }
        }

        html:not(.dark) #appSidebar .block.text-\[10px\],
        html:not(.dark) #appSidebar [class*="text-\[10px\]"][class*="uppercase"] {
            color: #4a5a8c !important;
        }

        /* item biasa */
        html:not(.dark) #navAllBoardsBtn:hover,
        html:not(.dark) #sidebarProjectTree [onclick^="selectSidebarScope"]:hover {
            color: #16255c !important;
        }

        html:not(.dark) #navAllBoardsBtn svg:first-child {
            background: rgba(255, 255, 255, .7);
        }

        /* item aktif: biru aksen login */
        html:not(.dark) #navAllBoardsBtn.active-scope,
        html:not(.dark) #navAllBoardsBtn[class*="bg-brand-600"],
        html:not(.dark) #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            background-color: #3d55c9 !important;
            background-image: linear-gradient(180deg, #4a63d6, #3d55c9) !important;
            box-shadow: 0 6px 14px -8px rgba(61, 85, 201, .75), inset 0 1px 0 rgba(255, 255, 255, .22) !important;
            color: #fff !important;
        }

        html:not(.dark) #navAllBoardsBtn[class*="bg-brand-600"]:hover,
        html:not(.dark) #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"]:hover {
            background-color: #2f44ad !important;
        }

        html:not(.dark) #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-50"] {
            background-color: rgba(255, 255, 255, .85) !important;
            color: #2f44ad !important;
        }

        /* tombol + Project: pil putih transparan seperti chip role di login */
        html:not(.dark) #appSidebar button[onclick="openNewBoardModal()"] {
            background-color: rgba(255, 255, 255, .78) !important;
            border: 1px solid rgba(61, 85, 201, .28) !important;
            color: #1f3277 !important;
        }

        html:not(.dark) #appSidebar button[onclick="openNewBoardModal()"]:hover {
            background-color: #fff !important;
            border-color: #3d55c9 !important;
            color: #16255c !important;
        }

        html:not(.dark) #appSidebar ::-webkit-scrollbar-thumb {
            background: rgba(61, 85, 201, .3);
        }

        html:not(.dark) .sns-side-foot {
            background: rgba(255, 255, 255, .72);
            border-color: rgba(61, 85, 201, .2);
            color: #5d6c99;
        }

        html:not(.dark) .sns-side-foot b {
            color: #16255c;
        }

        /* ═══ 4. HEADER & TOOLBAR: putih tegas, garis biru-abu jelas ═══ */
        html:not(.dark) header.h-14 {
            box-shadow: 0 1px 0 #c9d5f2, 0 14px 30px -22px rgba(50, 90, 160, .55) !important;
        }

        html:not(.dark) header.h-14:not([class*="bg-brand-"]):not([class*="bg-emerald-"]) {
            background-color: var(--sns-header-bg) !important;
        }

        html:not(.dark) header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):hover {
            background-color: rgba(61, 85, 201, .1);
            box-shadow: 0 0 0 1px rgba(61, 85, 201, .28), 0 10px 20px -12px rgba(61, 85, 201, .6);
        }

        html:not(.dark) #searchInput {
            border-width: 2px !important;
        }

        /* ═══ 5. KOLOM: biru pucat solid, kontras terhadap latar & kartu ═══ */
        html:not(.dark) main .grid>div[class*="rounded-2xl"] {
            --col-accent: #5f7fd8;
            box-shadow: 0 12px 28px -16px rgba(40, 80, 170, .55), 0 1px 3px rgba(40, 80, 170, .16) !important;
        }

        html:not(.dark) main .grid>div[class*="rounded-2xl"]:hover {
            box-shadow: 0 16px 34px -18px rgba(50, 90, 160, .55), 0 1px 3px rgba(50, 90, 160, .14) !important;
        }

        html:not(.dark) div:has(> div > #col-todo) span.w-2\.5 {
            background-color: #5f7fd8 !important;
        }

        html:not(.dark) #col-done .kanban-task-card {
            opacity: .94;
        }

        /* ═══ 6. MODAL ═══ */
        html:not(.dark) [class*="bg-white"][class*="rounded-2xl"][class*="shadow-2xl"] {
            box-shadow: 0 30px 70px rgba(50, 90, 160, .35), 0 2px 8px rgba(50, 90, 160, .12) !important;
        }

        /* ═══ 7. TEKS, GARIS & PERMUKAAN UTILITY (slate → palet navy login) ═══ */
        html:not(.dark) .text-slate-400 {
            color: #7886b3;
        }

        html:not(.dark) .text-slate-500 {
            color: #5d6c99;
        }

        html:not(.dark) .text-slate-600 {
            color: #3a4a7a;
        }

        html:not(.dark) .text-slate-700 {
            color: #1f3277;
        }

        html:not(.dark) .text-slate-800,
        html:not(.dark) .text-slate-900 {
            color: #16255c;
        }

        html:not(.dark) .text-brand-600,
        html:not(.dark) .text-brand-700 {
            color: #3d55c9;
        }

        html:not(.dark) .bg-slate-50 {
            background-color: #eef4ff;
        }

        html:not(.dark) .bg-slate-100,
        html:not(.dark) .hover\:bg-slate-100:hover {
            background-color: #e1eafc;
        }

        html:not(.dark) .hover\:bg-slate-50:hover {
            background-color: #e9f0ff;
        }

        html:not(.dark) .bg-brand-50 {
            background-color: #e6ecff;
        }

        html:not(.dark) [class*="border-slate-100"]:not([class*="border-l-"]) {
            border-color: #dbe5fa;
        }

        html:not(.dark) [class*="border-slate-200"]:not([class*="border-l-"]) {
            border-color: #c9d5f2;
        }

        html:not(.dark) [class*="border-slate-300"]:not([class*="border-l-"]) {
            border-color: #b4c3ea;
        }

        /* tombol utama = aksen login */
        html:not(.dark) :is(header, main) button.bg-brand-600 {
            background-color: #3d55c9;
        }

        html:not(.dark) :is(header, main) button.bg-brand-600:hover {
            background-color: #2f44ad;
        }

        /* ═══ 8. FORM: gaya field login ═══ */
        html:not(.dark) :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
            background-color: #f1f5ff;
            border-color: #c9d5f2;
            color: #16255c;
        }

        html:not(.dark) :is(input, select, textarea)::placeholder {
            color: #8795c0;
        }

        html:not(.dark) :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):hover {
            border-color: #aebcea;
        }

        html:not(.dark) :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):focus {
            background-color: #fff;
            border-color: #3d55c9;
            box-shadow: 0 0 0 4px rgba(61, 85, 201, .16);
        }

        html:not(.dark) :focus-visible {
            outline-color: #3d55c9 !important;
        }

        html:not(.dark) .kanban-column::-webkit-scrollbar-thumb,
        html:not(.dark) .kanban-scroll::-webkit-scrollbar-thumb {
            background-color: rgba(61, 85, 201, .28);
        }
    </style>

    {{-- ================================================================
    SNS TOOLBAR — susunan filter dikunci (grid) supaya tidak geser saat
    ganti filter Semua / Maint-Support / Development. Berlaku di light & dark
    (hanya tata letak, tanpa warna). Hapus blok ini untuk kembali ke awal.
    ================================================================= --}}
    <style id="sns-avatar-pro">
        /* ═══ AVATAR & PROFIL PIC — cincin gradasi, nama rapi, hover halus (light & dark) ═══ */
        #avatarFilterGroup {
            gap: 8px;
            align-items: center;
        }

        #avatarFilterGroup>* {
            position: relative;
            border-radius: 9999px !important;
            font-weight: 700;
            letter-spacing: .02em;
            box-shadow: 0 0 0 2px var(--sns-toolbar-bg), 0 0 0 3.5px color-mix(in srgb, var(--sns-ring, #6366f1) 45%, transparent), 0 6px 12px -6px var(--sns-ring, #4f46e5);
            transition: transform .22s cubic-bezier(.34, 1.56, .64, 1), box-shadow .22s, filter .22s;
        }

        #avatarFilterGroup>*:hover {
            transform: translateY(-2px) scale(1.1);
            filter: saturate(1.15);
            z-index: 2;
        }

        #avatarFilterGroup>[class*="ring"],
        #avatarFilterGroup>.active,
        #avatarFilterGroup>[aria-pressed="true"] {
            box-shadow: 0 0 0 2px var(--sns-toolbar-bg), 0 0 0 4px #3b82f6, 0 8px 16px -6px rgba(37, 99, 235, .7);
        }

        /* avatar kecil di kartu task */
        .kanban-task-card [class*="rounded-full"][class*="w-"][class*="h-"] {
            box-shadow: 0 0 0 1.5px var(--sns-card-bg), 0 0 0 3px rgba(99, 102, 241, .3);
            font-weight: 700;
        }

        /* nama panggilan: huruf kapital rapi, tidak terpotong */
        [data-pic-name],
        .kanban-task-card [class*="truncate"] {
            text-transform: uppercase;
            letter-spacing: .03em;
        }
    </style>
    <style id="sns-toolbar">
        /* ═══ TOOLBAR 2 BARIS (layar ≥1280px) — posisi dikunci, tidak geser antar mode ═══
           Baris 1: pencarian | waktu + urutan ........ kategori | Rekap Excel (ATL)
           Baris 2: Level ............................ Create Task | avatar | My Tasks
           Progres + Critical dipindah ke header (di sebelah judul board).            */
        @media (min-width: 1280px) {
            div:has(> div > #searchInput) {
                flex-wrap: nowrap;
                justify-content: flex-start;
                align-items: center;
                gap: .75rem;
            }

            div:has(> #searchInput) {
                flex: 0 1 256px;
                min-width: 150px;
            }

            div:has(> #btnSortOrder) {
                flex: none;
                flex-wrap: nowrap;
            }

            div:has(> .cat-filter-btn) {
                flex: none;
                margin-left: auto;
            }

            #btnExportExcel {
                flex: none;
            }

            div:has(> #priorityFilterContainer) {
                flex-wrap: nowrap;
                justify-content: flex-start;
                align-items: center;
                gap: .75rem;
            }

            #priorityFilterContainer {
                flex: none;
            }

            div:has(> #avatarFilterGroup) {
                flex: none;
                margin-left: auto;
            }
        }

        /* Progres di header */
        header.h-14 #boardProgressSummary {
            flex: none;
            margin-left: .25rem;
        }

        /* ── Avatar PIC: tidak bertumpuk, inisial terbaca penuh ── */
        #avatarFilterGroup {
            gap: 5px;
            flex-wrap: wrap;
        }

        #avatarFilterGroup>* {
            margin-left: 0 !important;
        }
    </style>
    <style id="sns-light-tune">
        /* ═══ TUNING LIGHT: teks lebih solid, latar & permukaan sedikit diredam ═══
           Hanya mode light (html:not(.dark)). Hapus blok ini untuk kembali ke versi sebelumnya. */
        html:not(.dark) {
            --sns-main-bg: #d3e3fa;
            --sns-header-bg: rgba(244, 248, 255, .95);
            --sns-toolbar-bg: rgba(238, 244, 254, .9);
            --sns-card-bg: #fafcff;
            --sns-modal-bg: #f8faff;
            --sns-input-bg: #eaf1fe;
            --sns-col-title: #16255c;
            --sns-sidebar-text: #2c3c72;
        }

        html:not(.dark) body {
            background-image: linear-gradient(135deg, #d0e2fa 0%, #e2edfc 45%, #c8def8 100%);
        }

        /* teks: lebih pekat + sedikit lebih tebal */
        html:not(.dark) .text-slate-400 {
            color: #5b6b9e;
        }

        html:not(.dark) .text-slate-500 {
            color: #46568a;
        }

        html:not(.dark) .text-slate-600 {
            color: #2c3c72;
        }

        html:not(.dark) .text-slate-700 {
            color: #182869;
        }

        html:not(.dark) .text-slate-800,
        html:not(.dark) .text-slate-900 {
            color: #0e1a4a;
        }

        html:not(.dark) .font-normal {
            font-weight: 500;
        }

        html:not(.dark) .font-medium {
            font-weight: 600;
        }

        html:not(.dark) :is(input, select, textarea)::placeholder {
            color: #6e7da8;
        }

        html:not(.dark) :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
            background-color: #eaf1fe;
            color: #0e1a4a;
        }

        html:not(.dark) :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):focus {
            background-color: #f7faff;
        }

        html:not(.dark) #appSidebar .block.text-\[10px\],
        html:not(.dark) #appSidebar [class*="text-\[10px\]"][class*="uppercase"] {
            color: #3a4a7a !important;
        }

        html:not(.dark) .sns-side-foot {
            color: #46568a;
        }
    </style>

    <style id="sns-um-light">
        /* ═══ MANAJEMEN USER — form mode light (gaya login). Mode gelap tidak tersentuh. ═══ */
        html:not(.dark) dialog.user-management-modal {
            background: #f8faff !important;
            color: #16255c !important;
            border: 1px solid #b4c3ea !important;
            border-radius: 20px !important;
            box-shadow: 0 30px 70px rgba(50, 90, 160, .35), 0 2px 8px rgba(50, 90, 160, .12) !important;
            padding: 0 !important;
            overflow: hidden;
        }

        html:not(.dark) dialog.user-management-modal::backdrop {
            background: rgba(22, 37, 92, .5);
        }

        /* header */
        html:not(.dark) dialog.user-management-modal>header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 20px;
            background: linear-gradient(160deg, #d6e9ff 0%, #c9e2ff 55%, #c0ecff 100%);
            border-bottom: 1px solid #b4c3ea;
        }

        html:not(.dark) dialog.user-management-modal>header h2 {
            margin: 0;
            font-size: 17px;
            font-weight: 800;
            color: #16255c;
        }

        html:not(.dark) dialog.user-management-modal>header small {
            color: #3a4a7a;
            font-weight: 600;
        }

        html:not(.dark) dialog.user-management-modal [data-user-close] {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            border: 1px solid rgba(61, 85, 201, .28);
            background: rgba(255, 255, 255, .75);
            color: #1f3277;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            transition: background .15s, border-color .15s;
        }

        html:not(.dark) dialog.user-management-modal [data-user-close]:hover {
            background: #fff;
            border-color: #3d55c9;
        }

        html:not(.dark) dialog.user-management-modal .user-management-body {
            padding: 18px 20px;
        }

        /* daftar user */
        html:not(.dark) dialog.user-management-modal #userManagementList {
            max-height: 240px;
            overflow: auto;
            padding: 6px;
            border: 1px solid #c9d5f2;
            border-radius: 14px;
            background: #fff;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList>* {
            padding: 10px 12px;
            border: 1px solid #dbe5fa;
            border-radius: 10px;
            background: #f1f6ff;
            color: #16255c;
            transition: background .15s, border-color .15s;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList>*+* {
            margin-top: 6px;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList>*:hover {
            background: #e6eeff;
            border-color: #b4c3ea;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList> :is(.active, .selected, [aria-current], [aria-selected="true"]) {
            background: #e0e8ff;
            border-color: #3d55c9;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList :is(strong, b) {
            color: #16255c;
            font-weight: 800;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList :is(small, span, p) {
            color: #3a4a7a;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList button {
            padding: 4px 10px;
            border: 1px solid #b4c3ea;
            border-radius: 8px;
            background: #fff;
            color: #1f3277;
            font-weight: 700;
            cursor: pointer;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList button:hover {
            border-color: #3d55c9;
            background: #f1f5ff;
        }

        html:not(.dark) dialog.user-management-modal #userManagementList button:is([class*="delete"], [class*="danger"], [class*="remove"], [data-user-delete]) {
            color: #be123c;
            border-color: #fecdd3;
            background: #fff1f2;
        }

        /* form */
        html:not(.dark) dialog.user-management-modal .user-management-form {
            display: grid;
            gap: 12px;
            margin-top: 16px;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form label {
            display: grid;
            gap: 6px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: .02em;
            color: #2c3c72;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form :is(input, select):not([type="radio"]):not([type="checkbox"]) {
            width: 100%;
            box-sizing: border-box;
            height: 42px;
            padding: 0 12px;
            border: 2px solid #c9d5f2;
            border-radius: 12px;
            background-color: #eaf1fe;
            color: #0e1a4a;
            font: 600 14px/1 inherit;
            outline: none;
            transition: border-color .15s, box-shadow .15s, background-color .15s;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form :is(input, select):not([type="radio"]):not([type="checkbox"]):hover {
            border-color: #aebcea;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form :is(input, select):not([type="radio"]):not([type="checkbox"]):focus {
            background-color: #f7faff;
            border-color: #3d55c9;
            box-shadow: 0 0 0 4px rgba(61, 85, 201, .16);
        }

        html:not(.dark) dialog.user-management-modal .user-management-form input::placeholder {
            color: #6e7da8;
            font-weight: 500;
        }

        /* penempatan staff */
        html:not(.dark) dialog.user-management-modal .user-assignment-field {
            margin: 0;
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid #c9d5f2;
            border-radius: 14px;
            background: #eef4ff;
        }

        html:not(.dark) dialog.user-management-modal .user-assignment-field legend {
            padding: 0 8px;
            font-size: 12px;
            font-weight: 800;
            color: #2f44ad;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form label.user-radio {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 6px;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0;
            color: #2c3c72;
            cursor: pointer;
        }

        html:not(.dark) dialog.user-management-modal :is(input[type="radio"], input[type="checkbox"]) {
            width: 16px;
            height: 16px;
            accent-color: #3d55c9;
        }

        html:not(.dark) dialog.user-management-modal .tl-checkbox-list:not(:empty) {
            margin-top: 8px;
            max-height: 150px;
            overflow: auto;
            padding: 8px 10px;
            border: 1px dashed #b4c3ea;
            border-radius: 12px;
            background: #f7faff;
        }

        html:not(.dark) dialog.user-management-modal .tl-checkbox-list label {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 0;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0;
            color: #1f3277;
            cursor: pointer;
        }

        /* error */
        html:not(.dark) dialog.user-management-modal .user-form-error:not(:empty) {
            padding: 8px 12px;
            border: 1px solid #fecdd3;
            border-radius: 10px;
            background: #fff1f2;
            color: #be123c;
            font-size: 13px;
            font-weight: 700;
        }

        /* tombol bawah */
        html:not(.dark) dialog.user-management-modal .user-management-form footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 6px;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form footer button {
            padding: 10px 18px;
            border: 1px solid #b4c3ea;
            border-radius: 12px;
            background: #fff;
            color: #1f3277;
            font-weight: 700;
            cursor: pointer;
            transition: border-color .15s, background .15s, transform .12s;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form footer button:hover {
            border-color: #3d55c9;
            background: #f1f5ff;
        }

        html:not(.dark) dialog.user-management-modal .user-management-form footer button:active {
            transform: translateY(1px);
        }

        html:not(.dark) dialog.user-management-modal .user-management-form footer .user-save-button {
            border: 0;
            background: linear-gradient(180deg, #4a63d6, #3d55c9);
            color: #fff;
            box-shadow: 0 8px 18px -8px rgba(61, 85, 201, .75), inset 0 1px 0 rgba(255, 255, 255, .22);
        }

        html:not(.dark) dialog.user-management-modal .user-management-form footer .user-save-button:hover {
            background: #2f44ad;
        }
    </style>
    <style id="sns-sidebar-chat-links">
        /* ═══ Link sidebar Dashboard & Chat: hover halus, state aktif per halaman, badge belum dibaca ═══ */
        #appSidebar .sns-dashboard-link {
            position: relative;
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 10px 12px;
            margin-bottom: 6px;
            border-radius: 12px;
            color: var(--sns-sidebar-text);
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            background: transparent;
            transition: background .2s ease, color .2s ease, transform .2s ease, box-shadow .2s ease;
        }

        #appSidebar .sns-dashboard-link>svg,
        #appSidebar .sns-dashboard-link>i {
            flex-shrink: 0;
            transition: transform .25s cubic-bezier(.34, 1.56, .64, 1);
        }

        #appSidebar .sns-dashboard-link:hover,
        #appSidebar .sns-dashboard-link:focus-visible {
            background: var(--sns-sidebar-hover);
            color: var(--sns-sidebar-active);
            transform: translateX(3px);
            outline: none;
        }

        #appSidebar .sns-dashboard-link:hover>svg,
        #appSidebar .sns-dashboard-link:hover>i {
            transform: scale(1.18) rotate(-6deg);
        }

        #appSidebar .sns-dashboard-link:active {
            transform: translateX(3px) scale(.98);
        }

        #appSidebar .sns-dashboard-link:focus-visible {
            box-shadow: 0 0 0 2px var(--sns-sidebar-active);
        }

        /* Aktif: hanya link milik halaman yang sedang dibuka (sebelumnya Dashboard & Chat ikut menyala bersamaan) */
        body.dashboard-mode #appSidebar .sns-dashboard-nav,
        body.chat-mode #appSidebar #navChatBtn {
            background: linear-gradient(135deg, var(--sns-sidebar-active), #4f46e5) !important;
            color: #fff !important;
            box-shadow: 0 8px 18px -8px rgba(37, 99, 235, .7);
            transform: none;
        }

        body.dashboard-mode #appSidebar #navChatBtn:not(:hover),
        body.chat-mode #appSidebar .sns-dashboard-nav:not(:hover) {
            background: transparent;
            color: var(--sns-sidebar-text);
            box-shadow: none;
        }

        body.chat-mode #navAllBoardsBtn {
            background: transparent !important;
            background-image: none !important;
            color: var(--sns-sidebar-text) !important;
            box-shadow: none !important;
        }

        body.chat-mode #navAllBoardsBtn svg {
            color: var(--sns-sidebar-text) !important;
        }

        /* Badge pesan belum dibaca */
        #chatUnreadBadge {
            margin-left: auto;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 999px;
            background: #ef4444;
            color: #fff;
            font-size: 10px;
            font-weight: 800;
            line-height: 20px;
            text-align: center;
            box-shadow: 0 0 0 2px var(--sns-sidebar-bg), 0 4px 10px -2px rgba(239, 68, 68, .6);
            animation: snsBadgePulse 2s ease-in-out infinite;
        }

        #chatUnreadBadge[hidden],
        #chatHeaderBadge[hidden] {
            display: none !important;
        }

        #chatHeaderBadge {
            min-width: 22px;
            height: 22px;
            padding: 0 7px;
            margin-right: 6px;
            border: 0;
            border-radius: 999px;
            background: #ef4444;
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 4px 10px -2px rgba(239, 68, 68, .55);
            animation: snsBadgePulse 2s ease-in-out infinite;
        }

        @keyframes snsBadgePulse {

            0%,
            100% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.08);
            }
        }

        @media (prefers-reduced-motion: reduce) {

            #chatUnreadBadge,
            #chatHeaderBadge {
                animation: none;
            }

            #appSidebar .sns-dashboard-link,
            #appSidebar .sns-dashboard-link>svg {
                transition: none;
            }
        }
    </style>

    <style id="sns-aurora">
        /* ═══════════════════════════════════════════════════════════════
   SNS AURORA SOFT — layer tema paling akhir.
   Pastel, kontras lembut, tanpa glow neon. Bentuk/layout lama
   tidak diubah. Hapus blok <style id="sns-aurora"> untuk revert.
   "html:is(.dark,:not(.dark)) body" = html:is(.dark,:not(.dark)) body  (agar menang dari blok
   lama yang memakai html:not(.dark) / html.dark)
═══════════════════════════════════════════════════════════════ */

        /* ── 1. TOKEN ─────────────────────────────────────────────── */
        :root {
            /* gradien tombol & item aktif: mid-tone lembut, teks putih tetap terbaca */
            --au-flow: linear-gradient(115deg, #2f9484 0%, #4f7fcb 42%, #7b68cf 74%, #a56bc4 100%);
            --au-ribbon: linear-gradient(90deg, transparent, #8ad8c3, #8cc9ec, #ab9ae8, #ecaedd, transparent);

            --au-ink: #2a2f4a;
            --au-todo: #a99be8;
            --au-prog: #7cc4e8;
            --au-done: #7fd1b5;
        }

        html:not(.dark) {
            --sns-sidebar-text: #46507a;
            --sns-sidebar-hover: rgba(255, 255, 255, .72);
            --sns-sidebar-active: #6d67d0;
            --sns-main-bg: transparent;
            --sns-header-bg: rgba(250, 250, 255, .72);
            --sns-header-border: rgba(150, 150, 210, .22);
            --sns-toolbar-bg: rgba(250, 250, 255, .55);
            --sns-toolbar-border: rgba(150, 150, 210, .2);
            --sns-col-bg: rgba(255, 255, 255, .5);
            --sns-col-border: rgba(255, 255, 255, .85);
            --sns-col-title: #34396a;

            --sns-card-bg: #fdfdff;
            --sns-card-border: #e1e4f3;
            --sns-card-border-hover: #a7a0e6;
            --sns-card-shadow: 0 1px 2px rgba(70, 70, 140, .07), 0 8px 16px -10px rgba(90, 80, 170, .22), inset 0 1px 0 #fff;
            --sns-card-shadow-hover: 0 16px 28px -14px rgba(110, 100, 200, .38), 0 3px 8px -4px rgba(70, 70, 140, .12), inset 0 1px 0 #fff;
            --sns-spot: rgba(140, 125, 225, .12);

            --sns-input-bg: #f4f5fc;
            --sns-input-border: #d4d8ec;
            --sns-input-focus-border: #7b8fe0;
            --sns-modal-bg: #ffffff;
            --sns-modal-border: #d4d8ec;
            --sns-modal-header-bg: #f3f4fc;
            --sns-backdrop: rgba(40, 40, 90, .45);
        }

        html.dark {
            --sns-sidebar-text: #9aa3c7;
            --sns-sidebar-hover: rgba(255, 255, 255, .06);
            --sns-sidebar-active: #6d67d0;
            --sns-main-bg: transparent;
            --sns-header-bg: rgba(14, 19, 40, .62);
            --sns-toolbar-bg: rgba(14, 19, 40, .48);
            --sns-col-bg: rgba(16, 22, 46, .55);
            --sns-col-border: rgba(255, 255, 255, .07);
            --sns-col-title: #b4bde0;

            --sns-card-bg: rgba(24, 32, 58, .86);
            --sns-card-border: rgba(255, 255, 255, .07);
            --sns-card-border-hover: rgba(167, 160, 230, .55);
            --sns-card-shadow: 0 1px 3px rgba(0, 0, 0, .35), inset 0 1px 0 rgba(255, 255, 255, .04);
            --sns-card-shadow-hover: 0 14px 28px -12px rgba(0, 0, 0, .6), 0 0 0 1px rgba(167, 160, 230, .3);
            --sns-spot: rgba(167, 160, 230, .14);

            --sns-input-focus-border: #a7a0e6;
        }

        /* ── 2. LATAR AURORA PASTEL ───────────────────────────────── */
        html:not(.dark) body {
            background-color: #eef0fa !important;
            background-image: none !important;
        }

        html.dark body {
            background-color: #0c1020 !important;
            background-image: none !important;
        }

    html.dark body header.h-14 :is(h1, h2) {
        color: #f4f6ff !important;
    }
}

html:is(.dark,:not(.dark)) body #itflowBoardToolbar,
html:is(.dark,:not(.dark)) body div[class*="bg-white/80"][class*="border-b"] {
    background-color: var(--sns-toolbar-bg) !important;
    border-bottom: 1px solid var(--sns-toolbar-border) !important;
}

html:not(.dark) body #searchInput {
    background-color: #fff !important;
    border: 1.5px solid #c3c9e4 !important;
    color: var(--au-ink) !important;
    font-weight: 600;
}

html.dark body #searchInput {
    background-color: #0f1630 !important;
    border: 1.5px solid #33406e !important;
    color: #f1f4ff !important;
    font-weight: 600;
}

html:not(.dark) body div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] {
    background: #e4e7f6 !important;
    border: 1px solid #cfd4ea !important;
}

html.dark body div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] {
    background: #141b38 !important;
    border: 1px solid #2a3358 !important;
}

html:not(.dark) body .time-filter-btn {
    color: #3e4568;
    font-weight: 600;
}

html:not(.dark) body .time-filter-btn[class~="bg-white"] {
    background: #fff !important;
    color: var(--au-ink) !important;
    font-weight: 700;
    box-shadow: 0 1px 3px rgba(30, 35, 90, .2), inset 0 0 0 1px #c3c9e4 !important;
}

html.dark body .time-filter-btn[class~="bg-white"] {
    background: #2a3466 !important;
    color: #fff !important;
    font-weight: 700;
    box-shadow: inset 0 0 0 1px #4a5694 !important;
}

/* ── 12.4 Sidebar: item tegas ──────────────────────────────── */
html:not(.dark) body #appSidebar {
    border-right: 1px solid #c3c9e4 !important;
}

html:is(.dark,:not(.dark)) body #navAllBoardsBtn,
html:is(.dark,:not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"] {
    font-weight: 700 !important;
    border: 1px solid transparent !important;
}

html:not(.dark) body #navAllBoardsBtn:hover,
html:not(.dark) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):hover {
    background-color: #fff !important;
    border-color: #cfd4ea !important;
}

html:not(.dark) body #appSidebar [class*="text-\[10px\]"][class*="uppercase"],
html:not(.dark) body #appSidebar .block.text-\[10px\] {
    color: #4c5580 !important;
    font-weight: 700 !important;
}

/* ── 12.5 Kolom: panel tint pekat + header berpita ─────────── */
html:not(.dark) body main .grid>div:has(> div > #col-todo) {
    background-color: rgba(222, 214, 250, .84) !important;
}

html:not(.dark) body main .grid>div:has(> div > #col-in_progress) {
    background-color: rgba(200, 230, 248, .84) !important;
}

html:not(.dark) body main .grid>div:has(> div > #col-done) {
    background-color: rgba(200, 238, 226, .86) !important;
}

html.dark body main .grid>div:has(> div > #col-todo) {
    background-color: rgba(125, 105, 205, .2) !important;
}

html.dark body main .grid>div:has(> div > #col-in_progress) {
    background-color: rgba(70, 150, 200, .2) !important;
}

html.dark body main .grid>div:has(> div > #col-done) {
    background-color: rgba(60, 170, 140, .2) !important;
}

html:not(.dark) body main .grid>div:has(> div > .kanban-column) {
    border: 1px solid color-mix(in srgb, var(--col-accent) 55%, #ffffff) !important;
}

html.dark body main .grid>div:has(> div > .kanban-column) {
    border: 1px solid color-mix(in srgb, var(--col-accent) 38%, #0c1020) !important;
}

html:is(.dark,:not(.dark)) body main .grid>div[class*="rounded-2xl"]>div:first-child {
    background: color-mix(in srgb, var(--col-accent) 24%, transparent) !important;
    border-bottom: 1px solid color-mix(in srgb, var(--col-accent) 50%, transparent) !important;
    padding-top: .7rem;
    padding-bottom: .7rem;
}

html:is(.dark,:not(.dark)) body main .grid>div[class*="rounded-2xl"] h2,
html:is(.dark,:not(.dark)) body main .grid>div[class*="rounded-2xl"]:hover h2 {
    text-transform: none !important;
    letter-spacing: 0 !important;
    font-size: 14px !important;
    font-weight: 700 !important;
    color: var(--au-ink) !important;
}

html.dark body main .grid>div[class*="rounded-2xl"] h2,
html.dark body main .grid>div[class*="rounded-2xl"]:hover h2 {
    color: #f1f4ff !important;
}

/* hitungan = pil solid, teks putih */
html:is(.dark,:not(.dark)) body #count-todo,
html:is(.dark,:not(.dark)) body #count-in_progress,
html:is(.dark,:not(.dark)) body [id^="count-done"] {
    color: #fff !important;
    font-weight: 700 !important;
    min-width: 24px;
    text-align: center;
}

html:is(.dark,:not(.dark)) body #count-todo {
    background: #6f5ed0 !important;
}

html:is(.dark,:not(.dark)) body #count-in_progress {
    background: #2282b3 !important;
}

html:is(.dark,:not(.dark)) body [id^="count-done"] {
    background: #238a68 !important;
}

/* tombol + kolom: kotak solid, terisi warna kolom saat hover */
html:not(.dark) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] {
    background: #fff !important;
    border: 1px solid color-mix(in srgb, var(--col-accent) 65%, #ffffff) !important;
    color: var(--au-ink) !important;
}

html.dark body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] {
    background: #222b52 !important;
    border: 1px solid color-mix(in srgb, var(--col-accent) 50%, #222b52) !important;
    color: #eef1ff !important;
}

html:is(.dark,:not(.dark)) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] {
    width: 30px;
    height: 30px;
    padding: 0 !important;
    display: inline-grid;
    place-items: center;
    border-radius: 10px !important;
    transition: background-color .15s, color .15s, transform .15s !important;
}

html:is(.dark,:not(.dark)) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"]:hover {
    background: var(--col-accent) !important;
    color: #fff !important;
    transform: translateY(-1px);
}

html:is(.dark,:not(.dark)) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] svg {
    color: inherit !important;
}

/* ── 12.6 Kartu: solid, border jelas, strip status di kiri ─── */
#col-todo {
    --stripe: #8b7be0;
}

#col-in_progress {
    --stripe: #3fa3da;
}

#col-done {
    --stripe: #3bb08b;
}

html:is(.dark,:not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) {
    border-radius: 14px !important;
    background-color: var(--sns-card-bg) !important;
}

html:is(.dark,:not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]) {
    border-width: 1px !important;
    border-color: var(--sns-card-border) !important;
    box-shadow: var(--sns-card-shadow);
}

html:is(.dark,:not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]):hover {
    border-color: var(--sns-card-border-hover) !important;
    box-shadow: var(--sns-card-shadow-hover) !important;
}

/* strip status permanen (blade: ::before, prototype: inset shadow) */
.kanban-task-card::before {
    opacity: 1 !important;
    transform: none !important;
    top: 0 !important;
    bottom: 0 !important;
    left: 0 !important;
    width: 5px !important;
    border-radius: 14px 0 0 14px !important;
    box-shadow: none !important;
    background: var(--stripe, #8b7be0) !important;
}

html:is(.dark,:not(.dark)) body .kanban-column>[data-id]:not(.kanban-task-card):not([class*="border-rose"]) {
    box-shadow: inset 5px 0 0 var(--stripe, #8b7be0), var(--sns-card-shadow) !important;
}

html:is(.dark,:not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) h3 {
    color: var(--au-ink) !important;
    font-weight: 700 !important;
    font-size: 13.5px !important;
    line-height: 1.4 !important;
}

html.dark body :is(.kanban-task-card, .kanban-column>[data-id]) h3 {
    color: #f4f6ff !important;
}

html:is(.dark,:not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) .font-mono {
    font-weight: 700;
}

html:not(.dark) body :is(.kanban-task-card, .kanban-column>[data-id]) [class*="border-t"] {
    border-color: #dde0f1 !important;
}

html.dark body :is(.kanban-task-card, .kanban-column>[data-id]) [class*="border-t"] {
    border-color: #2a3358 !important;
}

/* progres sub-task lebih tebal & jelas */
html:not(.dark) body .kanban-column .h-1\.5 {
    height: 6px;
    background-color: #e1e4f4;
}

html.dark body .kanban-column .h-1\.5 {
    height: 6px;
    background-color: #26305a;
}

/* ── 12.7 Modal & form: panel solid, pita aurora di atas ───── */
html:is(.dark,:not(.dark)) body dialog.board-modal[open],
html:is(.dark,:not(.dark)) body [class*="shadow-2xl"][class*="rounded-2xl"] {
    border: 1px solid var(--sns-modal-border) !important;
    border-radius: 16px !important;
    background: linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat, var(--sns-modal-bg) !important;
    box-shadow: 0 30px 70px -20px rgba(40, 40, 120, .5), 0 2px 8px rgba(0, 0, 0, .1) !important;
}

html:not(.dark) body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
    background-color: #fff;
    border: 1.5px solid #c3c9e4;
    border-radius: 10px;
}

html.dark body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
    border: 1.5px solid #33406e;
    border-radius: 10px;
}

html:not(.dark) body dialog.board-modal footer button:not(.primary) {
    background: #fff !important;
    border: 1.5px solid #c3c9e4 !important;
    color: var(--au-ink) !important;
    font-weight: 600;
}

html:not(.dark) body dialog.board-modal footer button:not(.primary):hover {
    background: #f1f2fb !important;
}

html.dark body dialog.board-modal footer button:not(.primary) {
    background: #1b2344 !important;
    border: 1.5px solid #323d6c !important;
    color: #eef1ff !important;
    font-weight: 600;
}

html.dark body dialog.board-modal footer button:not(.primary):hover {
    background: #26305a !important;
}

/* ── 12.8 Badge ────────────────────────────────────────────── */
html:is(.dark,:not(.dark)) body :is(#activeRolePill, #activeScopeBoardBadge) {
    font-weight: 700 !important;
}

/* Popup Board: one visual language for native dialogs and workspace overlays. */
html body :is(dialog.board-modal, #detailModal > div, #newBoardModal > div, #exportModal > div) {
    border: 1px solid var(--sns-modal-border) !important;
    border-radius: 18px !important;
    background: linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat, var(--sns-modal-bg) !important;
    color: var(--sns-sidebar-text);
    box-shadow: 0 28px 68px -20px rgba(22, 37, 92, .42), 0 2px 12px rgba(22, 37, 92, .12) !important;
}
html.dark body :is(dialog.board-modal, #detailModal > div, #newBoardModal > div, #exportModal > div) {
    color: #e2e8f0;
    box-shadow: 0 28px 72px -18px rgba(0, 0, 0, .75), 0 0 0 1px rgba(148, 163, 184, .06) !important;
}
html body dialog.board-modal > header,
html body :is(#detailModal, #newBoardModal, #exportModal) > div > div:first-child[class*="border-b"] {
    background-color: var(--sns-modal-header-bg) !important;
    border-bottom-color: var(--sns-modal-border) !important;
}
html body dialog.board-modal > header { padding: 18px 22px; }
html body dialog.board-modal > header h2 { margin: 0; font-size: 16px; font-weight: 800; letter-spacing: -.02em; }
html body dialog.board-modal > header button {
    display: grid; place-items: center; width: 32px; height: 32px; padding: 0;
    border: 1px solid var(--sns-modal-border); border-radius: 9px;
    background: var(--sns-modal-bg); color: inherit; font-size: 21px; line-height: 1;
    transition: background-color .15s ease, transform .15s ease;
}
html body dialog.board-modal > header button:hover { background: var(--sns-sidebar-hover); transform: rotate(90deg); }
html body .board-confirm .confirm-body { gap: 14px; padding: 22px; font-size: 13px; line-height: 1.6; }
html body .board-confirm .confirm-body p { margin: 0; }
html body .board-confirm .confirm-body strong { color: var(--sns-sidebar-active); overflow-wrap: anywhere; }
html body .board-confirm .confirm-impact { padding: 12px 14px; border: 1px solid rgba(225, 29, 72, .19); border-radius: 10px; }
html body .board-confirm .confirm-actions { padding: 15px 22px; background: var(--sns-modal-header-bg); border-top-color: var(--sns-modal-border); }
html body .board-confirm .confirm-actions button { min-height: 38px; padding: 8px 15px; font-size: 12px; cursor: pointer; }
html body .board-confirm .confirm-actions button:not(.danger):hover { background: var(--sns-sidebar-hover); border-color: var(--sns-input-focus-border); }
html body .board-confirm .confirm-actions .danger { background: linear-gradient(180deg, #e11d48, #be123c) !important; border-color: #be123c !important; color: #fff !important; }
html body .board-confirm .confirm-actions .danger:hover:not(:disabled) { background: #9f1239 !important; }
html body dialog.board-modal::backdrop { background: var(--sns-backdrop); backdrop-filter: blur(6px); }
html body :is(#detailModal, #newBoardModal, #exportModal) { backdrop-filter: blur(6px); }
html body :is(#detailModal:not(.hidden) > div, #newBoardModal:not(.hidden) > div, #exportModal:not(.hidden) > div) {
    animation: sns-popup-enter .2s cubic-bezier(.2, .8, .2, 1) both;
}
@keyframes sns-popup-enter { from { opacity: 0; transform: translateY(8px) scale(.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
@media (prefers-reduced-motion: reduce) {
    html body :is(#detailModal:not(.hidden) > div, #newBoardModal:not(.hidden) > div, #exportModal:not(.hidden) > div) { animation: none !important; }
    html body dialog.board-modal > header button { transition: none; }
}

/* SweetAlert results, scoped separately from the Board dialogs. */
.swal2-popup.sns-swal-popup {
    --sns-alert-accent: #3d55c9;
    box-sizing: border-box;
    width: min(380px, calc(100vw - 32px));
    padding: 26px 25px 30px;
    border: 1px solid var(--sns-modal-border);
    border-radius: 18px;
    background: linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat, var(--sns-modal-bg);
    color: #16255c;
    box-shadow: 0 28px 70px -24px rgba(22, 37, 92, .45), 0 4px 18px rgba(22, 37, 92, .12);
    font-family: 'Plus Jakarta Sans', sans-serif;
}
html.dark .swal2-popup.sns-swal-popup {
    color: #e2e8f0;
    box-shadow: 0 28px 70px -20px rgba(0, 0, 0, .7);
}
.sns-swal-popup.swal2-icon-success { --sns-alert-accent: #059669; }
.sns-swal-popup.swal2-icon-error { --sns-alert-accent: #e11d48; }
.sns-swal-popup.swal2-icon-warning { --sns-alert-accent: #d97706; }
.sns-swal-popup .swal2-icon { margin: 7px auto 15px; transform: scale(.82); }
.sns-swal-popup .swal2-icon:has(.sns-swal-symbol) {
    width: 68px; height: 68px; margin: 3px auto 17px; transform: none;
    border: 1px solid rgba(5, 150, 105, .2); background: #ecfdf5;
    color: #059669; box-shadow: 0 9px 22px rgba(5, 150, 105, .12);
    animation: sns-swal-icon-in .38s cubic-bezier(.2, .8, .2, 1.2) both;
}
.sns-swal-popup .sns-swal-icon-wrap { position: relative; display: grid; place-items: center; width: 68px; height: 68px; }
.sns-swal-popup .sns-swal-spinner {
    position: absolute; inset: -6px; width: 80px; height: 80px;
    fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round;
    opacity: .8; transform-origin: center; animation: sns-swal-spin 1s linear infinite !important;
}
.sns-swal-popup .swal2-icon:has(.sns-swal-trash) {
    border-color: rgba(225, 29, 72, .2); background: #fff1f2;
    color: #e11d48; box-shadow: 0 9px 22px rgba(225, 29, 72, .12);
}
html.dark .sns-swal-popup .swal2-icon:has(.sns-swal-symbol) { background: #052e29; color: #6ee7b7; }
html.dark .sns-swal-popup .swal2-icon:has(.sns-swal-trash) { background: #4c0519; color: #fda4af; }
.sns-swal-popup .sns-swal-symbol { width: 34px; height: 34px; stroke: currentColor; stroke-width: 2.1; stroke-linecap: round; stroke-linejoin: round; fill: none; }
.sns-swal-popup .sns-swal-symbol:not(.sns-swal-trash) path {
    stroke-dasharray: 18; stroke-dashoffset: 18; animation: sns-swal-check .4s ease-out .23s forwards;
}
.sns-swal-popup .sns-swal-trash { animation: sns-swal-trash-in .42s ease-out .15s both; }
html body .board-confirm .confirm-actions button.is-busy { display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
html body .board-confirm .confirm-actions button.is-busy::before {
    content: ''; width: 14px; height: 14px; flex: none;
    border: 2px solid rgba(255, 255, 255, .45); border-top-color: #fff;
    border-radius: 50%; animation: sns-swal-spin .7s linear infinite;
}
.sns-swal-popup .sns-swal-title { padding: 0; font-size: 19px; font-weight: 800; letter-spacing: -.03em; line-height: 1.3; color: inherit; }
.sns-swal-popup .sns-swal-message { margin: 9px 0 0; padding: 0; font-size: 13px; line-height: 1.6; color: #52628b; overflow-wrap: anywhere; }
html.dark .sns-swal-popup .sns-swal-message { color: #aebcda; }
.sns-swal-popup.swal2-show { animation: sns-swal-in .2s cubic-bezier(.2, .8, .2, 1) both; }
.sns-swal-popup.swal2-hide { animation: sns-swal-out .15s ease-in both; }
@keyframes sns-swal-in { from { opacity: 0; transform: translateY(10px) scale(.96); } to { opacity: 1; transform: translateY(0) scale(1); } }
@keyframes sns-swal-out { to { opacity: 0; transform: translateY(6px) scale(.98); } }
@keyframes sns-swal-spin { to { transform: rotate(360deg); } }
@keyframes sns-swal-icon-in { from { opacity: 0; transform: scale(.65); } to { opacity: 1; transform: scale(1); } }
@keyframes sns-swal-check { to { stroke-dashoffset: 0; } }
@keyframes sns-swal-trash-in { from { opacity: 0; transform: translateY(-6px) rotate(-12deg); } to { opacity: 1; transform: translateY(0) rotate(0); } }
@media (prefers-reduced-motion: reduce) {
    /* .sns-swal-spinner sengaja TIDAK dimatikan di sini: ring 3 detik ini tetap berputar. */
    .sns-swal-popup.swal2-show, .sns-swal-popup.swal2-hide { animation: none !important; }
    .sns-swal-popup .swal2-icon:has(.sns-swal-symbol),
    .sns-swal-popup .sns-swal-symbol,
    .sns-swal-popup .sns-swal-symbol path,
    html body .board-confirm .confirm-actions button.is-busy::before { animation: none !important; }
    .sns-swal-popup .sns-swal-symbol:not(.sns-swal-trash) path { stroke-dashoffset: 0; }
}


/* ═══════════════════════════════════════════════════════════════
   13. TOOLBAR AURORA — pita gradien lembut di area filter/search,
   grup filter berupa kaca putih agar menonjol, pilihan aktif = gradien.
═══════════════════════════════════════════════════════════════ */
html:is(.dark, :not(.dark)) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
    position: relative;
}

html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
    background-color: rgba(255, 255, 255, .6) !important;
    background-image: linear-gradient(100deg,
            rgba(138, 216, 195, .5) 0%,
            rgba(140, 201, 236, .44) 34%,
            rgba(171, 154, 232, .5) 68%,
            rgba(236, 174, 221, .44) 100%) !important;
}

html.dark body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
    background-color: rgba(12, 17, 36, .8) !important;
    background-image: linear-gradient(100deg,
            rgba(60, 170, 150, .28) 0%,
            rgba(70, 150, 210, .24) 34%,
            rgba(110, 90, 210, .3) 68%,
            rgba(190, 100, 190, .24) 100%) !important;
}

html:is(.dark, :not(.dark)) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"])::after {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: -1px;
    height: 2px;
    background: var(--au-ribbon);
    opacity: .8;
    pointer-events: none;
}

/* grup filter: kaca putih di atas gradien */
html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) :is(div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"], #boardProgressSummary) {
    background: rgba(255, 255, 255, .8) !important;
    border: 1px solid rgba(255, 255, 255, .95) !important;
    box-shadow: 0 1px 2px rgba(60, 60, 140, .1), 0 8px 16px -12px rgba(90, 80, 170, .4) !important;
}

html.dark body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) :is(div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"], #boardProgressSummary) {
    background: rgba(20, 27, 56, .72) !important;
    border: 1px solid rgba(255, 255, 255, .1) !important;
    box-shadow: 0 8px 16px -12px rgba(0, 0, 0, .6) !important;
}

/* pilihan aktif (waktu, kategori, level) = gradien aurora */
html:is(.dark, :not(.dark)) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) button[class~="bg-white"]:is(.time-filter-btn, .cat-filter-btn, [onclick^="setPriorityFilter"]) {
    background-color: transparent !important;
    background-image: var(--au-flow) !important;
    color: #fff !important;
    font-weight: 700 !important;
    box-shadow: 0 6px 14px -8px rgba(100, 90, 200, .65), inset 0 1px 0 rgba(255, 255, 255, .22) !important;
}

/* tombol putih lain di toolbar (My Tasks, urutan) */
html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) button[class~="bg-white"]:not(.time-filter-btn):not(.cat-filter-btn):not([onclick^="setPriorityFilter"]) {
    background: rgba(255, 255, 255, .85) !important;
    border-color: rgba(255, 255, 255, .95) !important;
    color: var(--au-ink) !important;
    box-shadow: 0 1px 2px rgba(60, 60, 140, .1), 0 8px 14px -10px rgba(90, 80, 170, .4) !important;
}

html.dark body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) button[class~="bg-white"]:not(.time-filter-btn):not(.cat-filter-btn):not([onclick^="setPriorityFilter"]) {
    background: rgba(20, 27, 56, .75) !important;
    border-color: rgba(255, 255, 255, .12) !important;
    color: #eef1ff !important;
}

        html.dark body::before {
            background:
                radial-gradient(44% 40% at 10% 12%, rgba(60, 170, 150, .3), transparent 72%),
                radial-gradient(42% 42% at 88% 8%, rgba(110, 90, 210, .4), transparent 72%),
                radial-gradient(46% 42% at 72% 94%, rgba(70, 150, 210, .28), transparent 72%),
                radial-gradient(38% 38% at 6% 90%, rgba(190, 100, 190, .24), transparent 72%) !important;
        }

        /* tirai aurora lembut */
        html::after {
            content: "";
            position: fixed;
            left: -25%;
            right: -25%;
            top: -16%;
            height: 64vh;
            z-index: -2;
            pointer-events: none;
            background: linear-gradient(100deg,
                    transparent 6%,
                    rgba(130, 220, 195, .7) 26%,
                    rgba(130, 205, 240, .6) 44%,
                    rgba(170, 150, 238, .65) 62%,
                    rgba(240, 170, 220, .5) 80%,
                    transparent 94%);
            filter: blur(72px);
            opacity: .55;
            transform: skewY(-7deg);
            animation: au-drift 30s ease-in-out infinite alternate;
            will-change: transform;
        }

        html.dark::after {
            opacity: .36;
        }

        @keyframes au-drift {
            from {
                transform: translate3d(-4%, 0, 0) skewY(-7deg);
            }

            to {
                transform: translate3d(5%, 6vh, 0) skewY(-3deg);
            }
        }

        html:is(.dark, :not(.dark)) body::after {
            background: radial-gradient(560px circle at var(--px, 72%) var(--py, 8%), rgba(150, 135, 230, .1), transparent 65%) !important;
        }

        /* ── 3. SIDEBAR: panel gradien aurora pastel ───────────────── */
        html:is(.dark, :not(.dark)) body #appSidebar {
            backdrop-filter: blur(16px) saturate(1.3);
            -webkit-backdrop-filter: blur(16px) saturate(1.3);
        }

        html:not(.dark) body #appSidebar {
            background-color: #dfe8f6 !important;
            background-image: linear-gradient(170deg, #d7ece8 0%, #dde5f7 46%, #eadff4 100%) !important;
            border-right: 1px solid rgba(150, 150, 210, .28) !important;
            box-shadow: 4px 0 22px -12px rgba(90, 80, 170, .3) !important;
        }

        html:not(.dark) body #appSidebar .h-14 {
            background-color: rgba(255, 255, 255, .38) !important;
            border-bottom: 1px solid rgba(150, 150, 210, .2) !important;
        }

        html.dark body #appSidebar {
            background-color: #10172b !important;
            background-image: linear-gradient(170deg, #0f1c28 0%, #131a34 50%, #1b1632 100%) !important;
            border-right: 1px solid rgba(255, 255, 255, .06) !important;
        }

        html.dark body #appSidebar .h-14 {
            background-color: rgba(255, 255, 255, .03) !important;
        }

        html:not(.dark) body #appSidebar [class*="text-\[10px\]"][class*="uppercase"],
        html:not(.dark) body #appSidebar .block.text-\[10px\] {
            color: #5d6690 !important;
        }

        /* item biasa */
        html:not(.dark) body #navAllBoardsBtn:hover,
        html:not(.dark) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):hover {
            background-color: rgba(255, 255, 255, .72) !important;
            color: var(--au-ink) !important;
        }

        /* item aktif: gradien aurora lembut */
        html:not(.dark) body:not(.dashboard-mode) #navAllBoardsBtn.active-scope,
        html:not(.dark) body:not(.dashboard-mode) #navAllBoardsBtn[class*="bg-brand-600"],
        html:not(.dark) body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"],
        html.dark body:not(.dashboard-mode) #navAllBoardsBtn.active-scope,
        html.dark body:not(.dashboard-mode) #navAllBoardsBtn[class*="bg-brand-600"],
        html.dark body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"],
        html:is(.dark, :not(.dark)) body.dashboard-mode:not(.reports-mode) .sns-dashboard-nav {
            background-color: transparent !important;
            background-image: var(--au-flow) !important;
            color: #fff !important;
            box-shadow: 0 8px 18px -10px rgba(100, 90, 200, .6), inset 0 1px 0 rgba(255, 255, 255, .2) !important;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree button[onclick^="selectSidebarScope"][class*="bg-emerald-600"] {
            background-color: transparent !important;
            background-image: linear-gradient(115deg, #2f9484, #3a8fae) !important;
            color: #fff !important;
            box-shadow: 0 8px 16px -10px rgba(40, 140, 150, .6) !important;
        }

        /* induk terpilih: tint lembut */
        html:not(.dark) body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-50"] {
            background-color: rgba(255, 255, 255, .85) !important;
            color: #4a46b0 !important;
        }

        html.dark body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-50"] {
            background-color: rgba(167, 160, 230, .16) !important;
            color: #cfcaf7 !important;
        }

        /* + Project: chip dengan border gradien aurora */
        html:not(.dark) body #appSidebar button[onclick="openNewBoardModal()"] {
            border: 1px solid transparent !important;
            background:
                linear-gradient(rgba(255, 255, 255, .92), rgba(255, 255, 255, .92)) padding-box,
                linear-gradient(115deg, #8ad8c3, #ab9ae8, #ecaedd) border-box !important;
            color: #3d3f86 !important;
        }

        html.dark body #appSidebar button[onclick="openNewBoardModal()"] {
            border: 1px solid transparent !important;
            background:
                linear-gradient(#141b36, #141b36) padding-box,
                linear-gradient(115deg, #5fbfa8, #8d80e0, #d68fc6) border-box !important;
            color: #dcd8fa !important;
        }

        html:is(.dark, :not(.dark)) body #appSidebar button[onclick="openNewBoardModal()"]:hover {
            filter: brightness(1.04);
        }

        /* ── 4. HEADER & TOOLBAR ──────────────────────────────────── */
        html:not(.dark) body header.h-14 {
            box-shadow: 0 1px 0 rgba(150, 150, 210, .2), 0 14px 28px -24px rgba(90, 80, 170, .4) !important;
        }

        header.h-14::after {
            background: var(--au-ribbon) !important;
            background-size: 220% 100% !important;
            opacity: .75;
        }

        header.h-14::before {
            background: linear-gradient(105deg, transparent 40%, rgba(150, 135, 230, .12) 50%, transparent 60%);
            background-size: 300% 100%;
            background-position: 150% 0;
        }

        @supports (background-clip: text) or (-webkit-background-clip: text) {
            html:not(.dark) body header.h-14 :is(h1, h2) {
                background-image: linear-gradient(90deg, #2a2f4a, #5a5fc7 85%) !important;
            }

            html.dark body header.h-14 :is(h1, h2) {
                background-image: linear-gradient(90deg, #ffffff, #c9c4f5 85%) !important;
            }
        }

        html:not(.dark) body header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):hover {
            background-color: rgba(130, 120, 215, .12);
            box-shadow: 0 0 0 1px rgba(130, 120, 215, .24);
        }

        html:is(.dark, :not(.dark)) body #itflowBoardToolbar,
        html:is(.dark, :not(.dark)) body div[class*="bg-white/80"][class*="border-b"] {
            background-color: var(--sns-toolbar-bg) !important;
            backdrop-filter: blur(14px) saturate(1.3);
            -webkit-backdrop-filter: blur(14px) saturate(1.3);
        }

        html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
            border-color: rgba(150, 150, 210, .22) !important;
        }

        html:not(.dark) body #searchInput {
            border-width: 1px !important;
        }

        /* ── 5. KOLOM: tint lembut per kolom ──────────────────────── */
        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"] {
            border-color: var(--sns-col-border) !important;
        }

        html:not(.dark) body main .grid>div[class*="rounded-2xl"] {
            box-shadow: 0 12px 28px -20px rgba(90, 80, 170, .4), 0 1px 2px rgba(70, 70, 140, .08) !important;
        }

        html:not(.dark) body main .grid>div:has(> div > #col-todo) {
            --col-accent: var(--au-todo);
            background-color: rgba(214, 205, 248, .55) !important;
        }

        html:not(.dark) body main .grid>div:has(> div > #col-in_progress) {
            --col-accent: var(--au-prog) !important;
            background-color: rgba(190, 224, 246, .55) !important;
        }

        html:not(.dark) body main .grid>div:has(> div > #col-done) {
            --col-accent: var(--au-done) !important;
            background-color: rgba(190, 234, 220, .58) !important;
        }

        html.dark body main .grid>div:has(> div > #col-todo) {
            --col-accent: var(--au-todo);
            background-color: rgba(125, 105, 205, .16) !important;
        }

        html.dark body main .grid>div:has(> div > #col-in_progress) {
            --col-accent: var(--au-prog) !important;
            background-color: rgba(70, 150, 200, .16) !important;
        }

        html.dark body main .grid>div:has(> div > #col-done) {
            --col-accent: var(--au-done) !important;
            background-color: rgba(60, 170, 140, .16) !important;
        }

        /* garis atas kolom: tanpa glow neon */
        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"]::before {
            box-shadow: 0 3px 10px color-mix(in srgb, var(--col-accent) 40%, transparent);
            opacity: .85;
        }

        html:is(.dark, :not(.dark)) body main .grid>div:has(.sortable-ghost) {
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--col-accent) 40%, transparent), 0 20px 40px -24px var(--col-accent) !important;
        }

        html:is(.dark, :not(.dark)) body div:has(> div > #col-todo) span.w-2\.5 {
            background: var(--au-todo) !important;
            box-shadow: 0 0 0 4px rgba(169, 155, 232, .22) !important;
        }

        html:is(.dark, :not(.dark)) body div:has(> div > #col-in_progress) span.w-2\.5 {
            background: var(--au-prog) !important;
            box-shadow: 0 0 0 4px rgba(124, 196, 232, .22) !important;
        }

        html:is(.dark, :not(.dark)) body div:has(> div > #col-done) span.w-2\.5 {
            background: var(--au-done) !important;
            box-shadow: 0 0 0 4px rgba(127, 209, 181, .22) !important;
        }

        div:has(> div > #col-in_progress) span.w-2\.5::after {
            background: var(--au-prog);
        }

        html:is(.dark, :not(.dark)) body #count-todo {
            background: rgba(169, 155, 232, .28) !important;
            color: #4a3fa8 !important;
        }

        html:is(.dark, :not(.dark)) body #count-in_progress {
            background: rgba(124, 196, 232, .3) !important;
            color: #1f6a8c !important;
        }

        html:is(.dark, :not(.dark)) body [id^="count-done"] {
            background: rgba(127, 209, 181, .32) !important;
            color: #1d6b55 !important;
        }

        html.dark body #count-todo {
            color: #cfc8fa !important;
        }

        html.dark body #count-in_progress {
            color: #a9dcf2 !important;
        }

        html.dark body [id^="count-done"] {
            color: #a6e6d0 !important;
        }

        /* ── 6. KARTU ─────────────────────────────────────────────── */
        .kanban-task-card::before {
            background: linear-gradient(180deg, #8ad8c3, #8cc9ec 40%, #ab9ae8 75%, #ecaedd);
            box-shadow: 0 0 8px rgba(150, 135, 230, .35);
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) {
            background-color: var(--sns-card-bg) !important;
            position: relative;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]) {
            border-color: var(--sns-card-border) !important;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]):hover {
            border-color: var(--sns-card-border-hover) !important;
        }

        html:is(.dark, :not(.dark)) body #col-todo .kanban-task-card {
            background-image: linear-gradient(135deg, rgba(169, 155, 232, .12), transparent 50%) !important;
        }

        html:is(.dark, :not(.dark)) body #col-in_progress .kanban-task-card {
            background-image: linear-gradient(135deg, rgba(124, 196, 232, .14), transparent 50%) !important;
        }

        html:is(.dark, :not(.dark)) body #col-done .kanban-task-card {
            background-image: linear-gradient(135deg, rgba(127, 209, 181, .16), transparent 50%) !important;
        }

        .sortable-chosen .kanban-task-card {
            box-shadow: 0 0 0 2px rgba(150, 135, 230, .5) !important;
        }

        html:is(.dark, :not(.dark)) body .kanban-column .h-full[class*="bg-brand-500"] {
            background-color: transparent !important;
            background-image: linear-gradient(90deg, #7cc4e8, #a393e6) !important;
        }

        html:is(.dark, :not(.dark)) body .kanban-column .h-full[class*="bg-emerald-500"] {
            background-color: transparent !important;
            background-image: linear-gradient(90deg, #7fd1b5, #7cc4e8) !important;
        }

        /* ── 7. TOMBOL & BADGE ────────────────────────────────────── */
        html:is(.dark, :not(.dark)) body button.primary,
        html:is(.dark, :not(.dark)) body button[class~="bg-brand-600"],
        html:is(.dark, :not(.dark)) body :is(header, main) button.bg-brand-600 {
            background-color: transparent !important;
            background-image: var(--au-flow) !important;
            color: #fff !important;
            border-color: transparent !important;
            box-shadow: 0 10px 20px -12px rgba(100, 90, 200, .6), inset 0 1px 0 rgba(255, 255, 255, .2) !important;
        }

        html:is(.dark, :not(.dark)) body button.primary:hover,
        html:is(.dark, :not(.dark)) body button[class~="bg-brand-600"]:hover {
            filter: brightness(1.06);
        }

        html:is(.dark, :not(.dark)) body #btnExportExcel {
            background-color: transparent !important;
            background-image: linear-gradient(115deg, #2f9484, #3a8fae) !important;
            box-shadow: 0 10px 18px -12px rgba(40, 140, 150, .6) !important;
        }

        html:not(.dark) body :is(#activeRolePill, #activeScopeBoardBadge) {
            background: rgba(150, 135, 230, .16) !important;
            color: #4a46b0 !important;
            border-color: rgba(150, 135, 230, .32) !important;
        }

        html.dark body :is(#activeRolePill, #activeScopeBoardBadge) {
            background: rgba(167, 160, 230, .16) !important;
            color: #cfcaf7 !important;
            border-color: rgba(167, 160, 230, .3) !important;
        }

        /* ── 8. PALET TEKS & PERMUKAAN (light): biru pekat → netral lembut ── */
        html:not(.dark) body .text-slate-400 {
            color: #8087a6;
        }

        html:not(.dark) body .text-slate-500 {
            color: #666d8f;
        }

        html:not(.dark) body .text-slate-600 {
            color: #4d5477;
        }

        html:not(.dark) body :is(.text-slate-700, .text-slate-800, .text-slate-900) {
            color: var(--au-ink);
        }

        html:not(.dark) body :is(.text-brand-500, .text-brand-600, .text-brand-700) {
            color: #5a5fc7;
        }

        html:not(.dark) body .bg-slate-50 {
            background-color: #f5f6fc;
        }

        html:not(.dark) body :is(.bg-slate-100, .hover\:bg-slate-100:hover) {
            background-color: #eceef8;
        }

        html:not(.dark) body .bg-brand-50 {
            background-color: #e8eafb;
        }

        html:not(.dark) body [class*="border-slate-100"]:not([class*="border-l-"]) {
            border-color: #e6e8f5;
        }

        html:not(.dark) body :is([class*="border-slate-200"], [class*="border-slate-300"]):not([class*="border-l-"]) {
            border-color: #d4d8ec;
        }

        html:not(.dark) body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
            background-color: #f4f5fc;
            border-color: #d4d8ec;
            color: var(--au-ink);
        }

        html:not(.dark) body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]):focus {
            background-color: #fff;
            border-color: #7b8fe0;
            box-shadow: 0 0 0 4px rgba(130, 120, 215, .16);
        }

        html.dark body :is(.dark\:text-brand-300, .dark\:text-brand-400, .text-brand-500) {
            color: #b8b4f0;
        }

        /* ── 9. FOKUS, SELEKSI, SCROLLBAR ─────────────────────────── */
        ::selection {
            background: #8a7fdc;
            color: #fff;
        }

        html:is(.dark, :not(.dark)) body :focus-visible {
            outline: 2px solid #8a85e0 !important;
            outline-offset: 2px;
        }

        html:is(.dark, :not(.dark)) body .kanban-scroll::-webkit-scrollbar-thumb,
        html:is(.dark, :not(.dark)) body #appSidebar ::-webkit-scrollbar-thumb {
            background: rgba(140, 125, 225, .32);
        }

        /* ── 10. LOGIN (hanya ada di prototype) ───────────────────── */
        #loginScreen {
            background: transparent !important;
        }

        html:not(.dark) #loginScreen>div {
            background: rgba(255, 255, 255, .72) !important;
            border: 1px solid rgba(255, 255, 255, .9) !important;
            backdrop-filter: blur(22px) saturate(1.4);
            -webkit-backdrop-filter: blur(22px) saturate(1.4);
            box-shadow: 0 30px 70px -34px rgba(90, 80, 170, .4) !important;
        }

        html.dark #loginScreen>div {
            background: rgba(16, 22, 46, .66) !important;
            border-color: rgba(255, 255, 255, .08) !important;
            backdrop-filter: blur(22px) saturate(1.4);
            -webkit-backdrop-filter: blur(22px) saturate(1.4);
        }

        [class*="from-brand-600"][class*="to-indigo-600"] {
            background-image: linear-gradient(135deg, #3fa797, #7b68cf) !important;
        }

        /* ── 11. HEMAT GERAK ──────────────────────────────────────── */
        @media (prefers-reduced-motion: reduce) {

            html::after,
            body::before {
                animation: none !important;
            }
        }

        /* ═══════════════════════════════════════════════════════════════
   12. SOLID & PROFESIONAL
   Latar tetap aurora lembut, tetapi semua yang dibaca/diklik
   (header, toolbar, kolom, kartu, modal, form, teks) dibuat solid,
   berborder jelas, dan berkontras tinggi supaya tegas dan nyaman.
═══════════════════════════════════════════════════════════════ */

        /* ── 12.1 Token: permukaan solid ──────────────────────────── */
        html:not(.dark) {
            --au-ink: #161a38;
            --sns-sidebar-text: #2c3360;
            --sns-header-bg: rgba(255, 255, 255, .93);
            --sns-header-border: #cfd4ea;
            --sns-toolbar-bg: rgba(255, 255, 255, .88);
            --sns-toolbar-border: #d0d5ea;
            --sns-card-bg: #ffffff;
            --sns-card-border: #c9cfe8;
            --sns-card-border-hover: #8b7be0;
            --sns-card-shadow: 0 1px 2px rgba(30, 35, 90, .10), 0 6px 14px -8px rgba(60, 60, 150, .32);
            --sns-card-shadow-hover: 0 16px 28px -14px rgba(90, 80, 200, .5), 0 2px 6px rgba(30, 35, 90, .12);
            --sns-col-title: #161a38;
            --sns-modal-bg: #ffffff;
            --sns-modal-header-bg: #eef0fb;
            --sns-modal-border: #c9cfe8;
        }

        html.dark {
            --sns-sidebar-text: #c2c9e8;
            --sns-header-bg: rgba(12, 17, 36, .94);
            --sns-header-border: #2a3358;
            --sns-toolbar-bg: rgba(12, 17, 36, .86);
            --sns-card-bg: #1b2344;
            --sns-card-border: #2f3965;
            --sns-card-border-hover: #a7a0e6;
            --sns-card-shadow: 0 1px 2px rgba(0, 0, 0, .5), 0 6px 14px -8px rgba(0, 0, 0, .6);
            --sns-card-shadow-hover: 0 16px 30px -14px rgba(0, 0, 0, .75), 0 0 0 1px rgba(167, 160, 230, .45);
            --sns-col-title: #eef1ff;
            --sns-modal-bg: #141b38;
            --sns-modal-header-bg: #1b2344;
            --sns-modal-border: #323d6c;
        }

        /* ── 12.2 Tipografi: lebih tebal & kontras ─────────────────── */
        html:is(.dark, :not(.dark)) body {
            font-weight: 500;
            text-rendering: optimizeLegibility;
        }

        html:not(.dark) body .text-slate-400 {
            color: #6b7396;
        }

        html:not(.dark) body .text-slate-500 {
            color: #565e82;
        }

        html:not(.dark) body .text-slate-600 {
            color: #3e4568;
        }

        html:not(.dark) body :is(.text-slate-700, .text-slate-800, .text-slate-900) {
            color: var(--au-ink);
        }

        html:not(.dark) body :is(input, textarea)::placeholder {
            color: #7a82a6;
        }

        html.dark body :is(.text-slate-400, .dark\:text-slate-400) {
            color: #a9b1d4;
        }

        html.dark body .text-slate-500 {
            color: #98a1c8;
        }

        html.dark body :is(.dark\:text-slate-300, .text-slate-300) {
            color: #d3d9f3;
        }

        html.dark body :is(.dark\:text-slate-200, .dark\:text-slate-100, .text-slate-100) {
            color: #f1f4ff;
        }

        /* ── 12.3 Header & toolbar: solid, garis tegas ─────────────── */
        html:is(.dark, :not(.dark)) body header.h-14 {
            background-color: var(--sns-header-bg) !important;
            border-bottom: 1px solid var(--sns-header-border) !important;
        }

        @supports (background-clip: text) or (-webkit-background-clip: text) {

            html:is(.dark, :not(.dark)) body header.h-14 :is(h1, h2) {
                background: none !important;
                -webkit-text-fill-color: currentColor !important;
                color: var(--au-ink) !important;
                font-weight: 700;
                font-size: 1.0625rem;
                letter-spacing: -.01em;
            }

            html.dark body header.h-14 :is(h1, h2) {
                color: #f4f6ff !important;
            }
        }

        html:is(.dark, :not(.dark)) body #itflowBoardToolbar,
        html:is(.dark, :not(.dark)) body div[class*="bg-white/80"][class*="border-b"] {
            background-color: var(--sns-toolbar-bg) !important;
            border-bottom: 1px solid var(--sns-toolbar-border) !important;
        }

        html:not(.dark) body #searchInput {
            background-color: #fff !important;
            border: 1.5px solid #c3c9e4 !important;
            color: var(--au-ink) !important;
            font-weight: 600;
        }

        html.dark body #searchInput {
            background-color: #0f1630 !important;
            border: 1.5px solid #33406e !important;
            color: #f1f4ff !important;
            font-weight: 600;
        }

        html:not(.dark) body div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] {
            background: #e4e7f6 !important;
            border: 1px solid #cfd4ea !important;
        }

        html.dark body div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"] {
            background: #141b38 !important;
            border: 1px solid #2a3358 !important;
        }

        html:not(.dark) body .time-filter-btn {
            color: #3e4568;
            font-weight: 600;
        }

        html:not(.dark) body .time-filter-btn[class~="bg-white"] {
            background: #fff !important;
            color: var(--au-ink) !important;
            font-weight: 700;
            box-shadow: 0 1px 3px rgba(30, 35, 90, .2), inset 0 0 0 1px #c3c9e4 !important;
        }

        html.dark body .time-filter-btn[class~="bg-white"] {
            background: #2a3466 !important;
            color: #fff !important;
            font-weight: 700;
            box-shadow: inset 0 0 0 1px #4a5694 !important;
        }

        /* ── 12.4 Sidebar: item tegas ──────────────────────────────── */
        html:not(.dark) body #appSidebar {
            border-right: 1px solid #c3c9e4 !important;
        }

        html:is(.dark, :not(.dark)) body #navAllBoardsBtn,
        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"] {
            font-weight: 700 !important;
            border: 1px solid transparent !important;
        }

        html:not(.dark) body #navAllBoardsBtn:hover,
        html:not(.dark) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):hover {
            background-color: #fff !important;
            border-color: #cfd4ea !important;
        }

        html:not(.dark) body #appSidebar [class*="text-\[10px\]"][class*="uppercase"],
        html:not(.dark) body #appSidebar .block.text-\[10px\] {
            color: #4c5580 !important;
            font-weight: 700 !important;
        }

        /* ── 12.5 Kolom: panel tint pekat + header berpita ─────────── */
        html:not(.dark) body main .grid>div:has(> div > #col-todo) {
            background-color: rgba(222, 214, 250, .84) !important;
        }

        html:not(.dark) body main .grid>div:has(> div > #col-in_progress) {
            background-color: rgba(200, 230, 248, .84) !important;
        }

        html:not(.dark) body main .grid>div:has(> div > #col-done) {
            background-color: rgba(200, 238, 226, .86) !important;
        }

        html.dark body main .grid>div:has(> div > #col-todo) {
            background-color: rgba(125, 105, 205, .2) !important;
        }

        html.dark body main .grid>div:has(> div > #col-in_progress) {
            background-color: rgba(70, 150, 200, .2) !important;
        }

        html.dark body main .grid>div:has(> div > #col-done) {
            background-color: rgba(60, 170, 140, .2) !important;
        }

        html:not(.dark) body main .grid>div:has(> div > .kanban-column) {
            border: 1px solid color-mix(in srgb, var(--col-accent) 55%, #ffffff) !important;
        }

        html.dark body main .grid>div:has(> div > .kanban-column) {
            border: 1px solid color-mix(in srgb, var(--col-accent) 38%, #0c1020) !important;
        }

        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"]>div:first-child {
            background: color-mix(in srgb, var(--col-accent) 24%, transparent) !important;
            border-bottom: 1px solid color-mix(in srgb, var(--col-accent) 50%, transparent) !important;
            padding-top: .7rem;
            padding-bottom: .7rem;
        }

        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"] h2,
        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"]:hover h2 {
            text-transform: none !important;
            letter-spacing: 0 !important;
            font-size: 14px !important;
            font-weight: 700 !important;
            color: var(--au-ink) !important;
        }

        html.dark body main .grid>div[class*="rounded-2xl"] h2,
        html.dark body main .grid>div[class*="rounded-2xl"]:hover h2 {
            color: #f1f4ff !important;
        }

        /* hitungan = pil solid, teks putih */
        html:is(.dark, :not(.dark)) body #count-todo,
        html:is(.dark, :not(.dark)) body #count-in_progress,
        html:is(.dark, :not(.dark)) body [id^="count-done"] {
            color: #fff !important;
            font-weight: 700 !important;
            min-width: 24px;
            text-align: center;
        }

        html:is(.dark, :not(.dark)) body #count-todo {
            background: #6f5ed0 !important;
        }

        html:is(.dark, :not(.dark)) body #count-in_progress {
            background: #2282b3 !important;
        }

        html:is(.dark, :not(.dark)) body [id^="count-done"] {
            background: #238a68 !important;
        }

        /* tombol + kolom: kotak solid, terisi warna kolom saat hover */
        html:not(.dark) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] {
            background: #fff !important;
            border: 1px solid color-mix(in srgb, var(--col-accent) 65%, #ffffff) !important;
            color: var(--au-ink) !important;
        }

        html.dark body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] {
            background: #222b52 !important;
            border: 1px solid color-mix(in srgb, var(--col-accent) 50%, #222b52) !important;
            color: #eef1ff !important;
        }

        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] {
            width: 30px;
            height: 30px;
            padding: 0 !important;
            display: inline-grid;
            place-items: center;
            border-radius: 10px !important;
            transition: background-color .15s, color .15s, transform .15s !important;
        }

        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"]:hover {
            background: var(--col-accent) !important;
            color: #fff !important;
            transform: translateY(-1px);
        }

        html:is(.dark, :not(.dark)) body main .grid>div[class*="rounded-2xl"] button[onclick^="openCreateModal"] svg {
            color: inherit !important;
        }

        /* ── 12.6 Kartu: solid, border jelas, strip status di kiri ─── */
        #col-todo {
            --stripe: #8b7be0;
        }

        #col-in_progress {
            --stripe: #3fa3da;
        }

        #col-done {
            --stripe: #3bb08b;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) {
            border-radius: 14px !important;
            background-color: var(--sns-card-bg) !important;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]) {
            border-width: 1px !important;
            border-color: var(--sns-card-border) !important;
            box-shadow: var(--sns-card-shadow);
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]):hover {
            border-color: var(--sns-card-border-hover) !important;
            box-shadow: var(--sns-card-shadow-hover) !important;
        }

        /* strip status permanen (blade: ::before, prototype: inset shadow) */
        .kanban-task-card::before {
            opacity: 1 !important;
            transform: none !important;
            top: 0 !important;
            bottom: 0 !important;
            left: 0 !important;
            width: 5px !important;
            border-radius: 14px 0 0 14px !important;
            box-shadow: none !important;
            background: var(--stripe, #8b7be0) !important;
        }

        html:is(.dark, :not(.dark)) body .kanban-column>[data-id]:not(.kanban-task-card):not([class*="border-rose"]) {
            box-shadow: inset 5px 0 0 var(--stripe, #8b7be0), var(--sns-card-shadow) !important;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) h3 {
            color: var(--au-ink) !important;
            font-weight: 700 !important;
            font-size: 13.5px !important;
            line-height: 1.4 !important;
        }

        html.dark body :is(.kanban-task-card, .kanban-column>[data-id]) h3 {
            color: #f4f6ff !important;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) .font-mono {
            font-weight: 700;
        }

        html:not(.dark) body :is(.kanban-task-card, .kanban-column>[data-id]) [class*="border-t"] {
            border-color: #dde0f1 !important;
        }

        html.dark body :is(.kanban-task-card, .kanban-column>[data-id]) [class*="border-t"] {
            border-color: #2a3358 !important;
        }

        /* progres sub-task lebih tebal & jelas */
        html:not(.dark) body .kanban-column .h-1\.5 {
            height: 6px;
            background-color: #e1e4f4;
        }

        html.dark body .kanban-column .h-1\.5 {
            height: 6px;
            background-color: #26305a;
        }

        /* ── 12.7 Modal & form: panel solid, pita aurora di atas ───── */
        html:is(.dark, :not(.dark)) body dialog.board-modal[open],
        html:is(.dark, :not(.dark)) body [class*="shadow-2xl"][class*="rounded-2xl"] {
            border: 1px solid var(--sns-modal-border) !important;
            border-radius: 16px !important;
            background: linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat, var(--sns-modal-bg) !important;
            box-shadow: 0 30px 70px -20px rgba(40, 40, 120, .5), 0 2px 8px rgba(0, 0, 0, .1) !important;
        }

        html:not(.dark) body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
            background-color: #fff;
            border: 1.5px solid #c3c9e4;
            border-radius: 10px;
        }

        html.dark body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]) {
            border: 1.5px solid #33406e;
            border-radius: 10px;
        }

        html:not(.dark) body dialog.board-modal footer button:not(.primary) {
            background: #fff !important;
            border: 1.5px solid #c3c9e4 !important;
            color: var(--au-ink) !important;
            font-weight: 600;
        }

        html:not(.dark) body dialog.board-modal footer button:not(.primary):hover {
            background: #f1f2fb !important;
        }

        html.dark body dialog.board-modal footer button:not(.primary) {
            background: #1b2344 !important;
            border: 1.5px solid #323d6c !important;
            color: #eef1ff !important;
            font-weight: 600;
        }

        html.dark body dialog.board-modal footer button:not(.primary):hover {
            background: #26305a !important;
        }

        /* ── 12.8 Badge ────────────────────────────────────────────── */
        html:is(.dark, :not(.dark)) body :is(#activeRolePill, #activeScopeBoardBadge) {
            font-weight: 700 !important;
        }

        /* Popup Board: one visual language for native dialogs and workspace overlays. */
        html body :is(dialog.board-modal, #detailModal > div, #newBoardModal > div, #exportModal > div) {
            border: 1px solid var(--sns-modal-border) !important;
            border-radius: 18px !important;
            background: linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat, var(--sns-modal-bg) !important;
            color: var(--sns-sidebar-text);
            box-shadow: 0 28px 68px -20px rgba(22, 37, 92, .42), 0 2px 12px rgba(22, 37, 92, .12) !important;
        }

        html.dark body :is(dialog.board-modal, #detailModal > div, #newBoardModal > div, #exportModal > div) {
            color: #e2e8f0;
            box-shadow: 0 28px 72px -18px rgba(0, 0, 0, .75), 0 0 0 1px rgba(148, 163, 184, .06) !important;
        }

        html body dialog.board-modal>header,
        html body :is(#detailModal, #newBoardModal, #exportModal)>div>div:first-child[class*="border-b"] {
            background-color: var(--sns-modal-header-bg) !important;
            border-bottom-color: var(--sns-modal-border) !important;
        }

        html body dialog.board-modal>header {
            padding: 18px 22px;
        }

        html body dialog.board-modal>header h2 {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            letter-spacing: -.02em;
        }

        html body dialog.board-modal>header button {
            display: grid;
            place-items: center;
            width: 32px;
            height: 32px;
            padding: 0;
            border: 1px solid var(--sns-modal-border);
            border-radius: 9px;
            background: var(--sns-modal-bg);
            color: inherit;
            font-size: 21px;
            line-height: 1;
            transition: background-color .15s ease, transform .15s ease;
        }

        html body dialog.board-modal>header button:hover {
            background: var(--sns-sidebar-hover);
            transform: rotate(90deg);
        }

        html body .board-confirm .confirm-body {
            gap: 14px;
            padding: 22px;
            font-size: 13px;
            line-height: 1.6;
        }

        html body .board-confirm .confirm-body p {
            margin: 0;
        }

        html body .board-confirm .confirm-body strong {
            color: var(--sns-sidebar-active);
            overflow-wrap: anywhere;
        }

        html body .board-confirm .confirm-impact {
            padding: 12px 14px;
            border: 1px solid rgba(225, 29, 72, .19);
            border-radius: 10px;
        }

        html body .board-confirm .confirm-actions {
            padding: 15px 22px;
            background: var(--sns-modal-header-bg);
            border-top-color: var(--sns-modal-border);
        }

        html body .board-confirm .confirm-actions button {
            min-height: 38px;
            padding: 8px 15px;
            font-size: 12px;
            cursor: pointer;
        }

        html body .board-confirm .confirm-actions button:not(.danger):hover {
            background: var(--sns-sidebar-hover);
            border-color: var(--sns-input-focus-border);
        }

        html body .board-confirm .confirm-actions .danger {
            background: linear-gradient(180deg, #e11d48, #be123c) !important;
            border-color: #be123c !important;
            color: #fff !important;
        }

        html body .board-confirm .confirm-actions .danger:hover:not(:disabled) {
            background: #9f1239 !important;
        }

        html body dialog.board-modal::backdrop {
            background: var(--sns-backdrop);
            backdrop-filter: blur(6px);
        }

        html body :is(#detailModal, #newBoardModal, #exportModal) {
            backdrop-filter: blur(6px);
        }

        html body :is(#detailModal:not(.hidden) > div, #newBoardModal:not(.hidden) > div, #exportModal:not(.hidden) > div) {
            animation: sns-popup-enter .2s cubic-bezier(.2, .8, .2, 1) both;
        }

        @keyframes sns-popup-enter {
            from {
                opacity: 0;
                transform: translateY(8px) scale(.97);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            html body :is(#detailModal:not(.hidden) > div, #newBoardModal:not(.hidden) > div, #exportModal:not(.hidden) > div) {
                animation: none !important;
            }

            html body dialog.board-modal>header button {
                transition: none;
            }
        }

        /* SweetAlert results, scoped separately from the Board dialogs. */
        .swal2-popup.sns-swal-popup {
            --sns-alert-accent: #3d55c9;
            box-sizing: border-box;
            width: min(380px, calc(100vw - 32px));
            padding: 26px 25px 30px;
            border: 1px solid var(--sns-modal-border);
            border-radius: 18px;
            background: linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat, var(--sns-modal-bg);
            color: #16255c;
            box-shadow: 0 28px 70px -24px rgba(22, 37, 92, .45), 0 4px 18px rgba(22, 37, 92, .12);
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        html.dark .swal2-popup.sns-swal-popup {
            color: #e2e8f0;
            box-shadow: 0 28px 70px -20px rgba(0, 0, 0, .7);
        }

        .sns-swal-popup.swal2-icon-success {
            --sns-alert-accent: #059669;
        }

        .sns-swal-popup.swal2-icon-error {
            --sns-alert-accent: #e11d48;
        }

        .sns-swal-popup.swal2-icon-warning {
            --sns-alert-accent: #d97706;
        }

        .sns-swal-popup .swal2-icon {
            margin: 7px auto 15px;
            transform: scale(.82);
        }

        .sns-swal-popup .swal2-icon:has(.sns-swal-symbol) {
            width: 68px;
            height: 68px;
            margin: 3px auto 17px;
            transform: none;
            border: 1px solid rgba(5, 150, 105, .2);
            background: #ecfdf5;
            color: #059669;
            box-shadow: 0 9px 22px rgba(5, 150, 105, .12);
            animation: sns-swal-icon-in .38s cubic-bezier(.2, .8, .2, 1.2) both;
        }

        .sns-swal-popup .sns-swal-icon-wrap {
            position: relative;
            display: grid;
            place-items: center;
            width: 68px;
            height: 68px;
        }

        .sns-swal-popup .sns-swal-spinner {
            position: absolute;
            inset: -6px;
            width: 80px;
            height: 80px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            opacity: .8;
            transform-origin: center;
            animation: sns-swal-spin 1s linear infinite !important;
        }

        .sns-swal-popup .swal2-icon:has(.sns-swal-trash) {
            border-color: rgba(225, 29, 72, .2);
            background: #fff1f2;
            color: #e11d48;
            box-shadow: 0 9px 22px rgba(225, 29, 72, .12);
        }

        html.dark .sns-swal-popup .swal2-icon:has(.sns-swal-symbol) {
            background: #052e29;
            color: #6ee7b7;
        }

        html.dark .sns-swal-popup .swal2-icon:has(.sns-swal-trash) {
            background: #4c0519;
            color: #fda4af;
        }

        .sns-swal-popup .sns-swal-symbol {
            width: 34px;
            height: 34px;
            stroke: currentColor;
            stroke-width: 2.1;
            stroke-linecap: round;
            stroke-linejoin: round;
            fill: none;
        }

        .sns-swal-popup .sns-swal-symbol:not(.sns-swal-trash) path {
            stroke-dasharray: 18;
            stroke-dashoffset: 18;
            animation: sns-swal-check .4s ease-out .23s forwards;
        }

        .sns-swal-popup .sns-swal-trash {
            animation: sns-swal-trash-in .42s ease-out .15s both;
        }

        html body .board-confirm .confirm-actions button.is-busy {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        html body .board-confirm .confirm-actions button.is-busy::before {
            content: '';
            width: 14px;
            height: 14px;
            flex: none;
            border: 2px solid rgba(255, 255, 255, .45);
            border-top-color: #fff;
            border-radius: 50%;
            animation: sns-swal-spin .7s linear infinite;
        }

        .sns-swal-popup .sns-swal-title {
            padding: 0;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -.03em;
            line-height: 1.3;
            color: inherit;
        }

        .sns-swal-popup .sns-swal-message {
            margin: 9px 0 0;
            padding: 0;
            font-size: 13px;
            line-height: 1.6;
            color: #52628b;
            overflow-wrap: anywhere;
        }

        html.dark .sns-swal-popup .sns-swal-message {
            color: #aebcda;
        }

        .sns-swal-popup.swal2-show {
            animation: sns-swal-in .2s cubic-bezier(.2, .8, .2, 1) both;
        }

        .sns-swal-popup.swal2-hide {
            animation: sns-swal-out .15s ease-in both;
        }

        @keyframes sns-swal-in {
            from {
                opacity: 0;
                transform: translateY(10px) scale(.96);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @keyframes sns-swal-out {
            to {
                opacity: 0;
                transform: translateY(6px) scale(.98);
            }
        }

        @keyframes sns-swal-spin {
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes sns-swal-icon-in {
            from {
                opacity: 0;
                transform: scale(.65);
            }

            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        @keyframes sns-swal-check {
            to {
                stroke-dashoffset: 0;
            }
        }

        @keyframes sns-swal-trash-in {
            from {
                opacity: 0;
                transform: translateY(-6px) rotate(-12deg);
            }

            to {
                opacity: 1;
                transform: translateY(0) rotate(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {

            /* .sns-swal-spinner sengaja TIDAK dimatikan di sini: ring 3 detik ini tetap berputar. */
            .sns-swal-popup.swal2-show,
            .sns-swal-popup.swal2-hide {
                animation: none !important;
            }

            .sns-swal-popup .swal2-icon:has(.sns-swal-symbol),
            .sns-swal-popup .sns-swal-symbol,
            .sns-swal-popup .sns-swal-symbol path,
            html body .board-confirm .confirm-actions button.is-busy::before {
                animation: none !important;
            }

            .sns-swal-popup .sns-swal-symbol:not(.sns-swal-trash) path {
                stroke-dashoffset: 0;
            }
        }


        /* ═══════════════════════════════════════════════════════════════
   13. TOOLBAR AURORA — pita gradien lembut di area filter/search,
   grup filter berupa kaca putih agar menonjol, pilihan aktif = gradien.
═══════════════════════════════════════════════════════════════ */
        html:is(.dark, :not(.dark)) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
            position: relative;
        }

        html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
            background-color: rgba(255, 255, 255, .6) !important;
            background-image: linear-gradient(100deg,
                    rgba(138, 216, 195, .5) 0%,
                    rgba(140, 201, 236, .44) 34%,
                    rgba(171, 154, 232, .5) 68%,
                    rgba(236, 174, 221, .44) 100%) !important;
        }

        html.dark body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) {
            background-color: rgba(12, 17, 36, .8) !important;
            background-image: linear-gradient(100deg,
                    rgba(60, 170, 150, .28) 0%,
                    rgba(70, 150, 210, .24) 34%,
                    rgba(110, 90, 210, .3) 68%,
                    rgba(190, 100, 190, .24) 100%) !important;
        }

        html:is(.dark, :not(.dark)) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"])::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: -1px;
            height: 2px;
            background: var(--au-ribbon);
            opacity: .8;
            pointer-events: none;
        }

        /* grup filter: kaca putih di atas gradien */
        html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) :is(div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"], #boardProgressSummary) {
            background: rgba(255, 255, 255, .8) !important;
            border: 1px solid rgba(255, 255, 255, .95) !important;
            box-shadow: 0 1px 2px rgba(60, 60, 140, .1), 0 8px 16px -12px rgba(90, 80, 170, .4) !important;
        }

        html.dark body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) :is(div[class*="bg-slate-100"][class*="p-1"][class*="rounded-xl"], #boardProgressSummary) {
            background: rgba(20, 27, 56, .72) !important;
            border: 1px solid rgba(255, 255, 255, .1) !important;
            box-shadow: 0 8px 16px -12px rgba(0, 0, 0, .6) !important;
        }

        /* pilihan aktif (waktu, kategori, level) = gradien aurora */
        html:is(.dark, :not(.dark)) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) button[class~="bg-white"]:is(.time-filter-btn, .cat-filter-btn, [onclick^="setPriorityFilter"]) {
            background-color: transparent !important;
            background-image: var(--au-flow) !important;
            color: #fff !important;
            font-weight: 700 !important;
            box-shadow: 0 6px 14px -8px rgba(100, 90, 200, .65), inset 0 1px 0 rgba(255, 255, 255, .22) !important;
        }

        /* tombol putih lain di toolbar (My Tasks, urutan) */
        html:not(.dark) body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) button[class~="bg-white"]:not(.time-filter-btn):not(.cat-filter-btn):not([onclick^="setPriorityFilter"]) {
            background: rgba(255, 255, 255, .85) !important;
            border-color: rgba(255, 255, 255, .95) !important;
            color: var(--au-ink) !important;
            box-shadow: 0 1px 2px rgba(60, 60, 140, .1), 0 8px 14px -10px rgba(90, 80, 170, .4) !important;
        }

        html.dark body :is(#itflowBoardToolbar, div[class*="bg-white/80"][class*="border-b"]) button[class~="bg-white"]:not(.time-filter-btn):not(.cat-filter-btn):not([onclick^="setPriorityFilter"]) {
            background: rgba(20, 27, 56, .75) !important;
            border-color: rgba(255, 255, 255, .12) !important;
            color: #eef1ff !important;
        }
    </style>

    <style id="sns-aurora-casual">
        /* ═══════════════════════════════════════════════════════════════
   SNS AURORA CASUAL — layer paling akhir (menggantikan "calm").
   Gradien aurora yang terlihat tapi tidak neon: warna menengah, gerak pelan.
   Navbar: panel kaca bertint, penanda scope, chip kontrol, garis aksen.
   Sidebar: item Project tetap kartu solid dengan aksen warna.
   Hapus blok <style id="sns-aurora-casual"> untuk kembali ke versi sebelumnya.
═══════════════════════════════════════════════════════════════ */

        /* ── 1. TOKEN ─────────────────────────────────────────────── */
        :root {
            --au-flow: linear-gradient(115deg, #1fa08e 0%, #3f78de 46%, #7a5fe0 76%, #c05cb8 100%);
            --au-ribbon: linear-gradient(90deg, #5fcfb3, #6fb3ee, #9a86ee, #e290cd, #5fcfb3);
            --au-todo: #8f78f0;
            --au-prog: #45aef0;
            --au-done: #35c79a;
        }

        html:not(.dark) body {
            --sol-bg: #ffffff;
            --sol-border: #c8cfe8;
            --sol-text: #1f2552;
            --nv-bg: rgba(255, 255, 255, .88);
            --nv-tint-a: rgba(105, 205, 182, .60);
            --nv-tint-b: rgba(150, 130, 240, .56);
            --nv-line: rgba(140, 150, 205, .38);
            --nv-shadow: rgba(80, 80, 170, .45);
            --nv-chip: #ffffff;
            --nv-chip-hover: #f1f3fd;
            --nv-chip-line: #cfd5ec;
            --nv-accent: #6a5fd0;
        }

        html.dark body {
            --sol-bg: #1a2240;
            --sol-border: #2f3a6a;
            --sol-text: #e6e9fb;
            --nv-bg: rgba(16, 21, 41, .9);
            --nv-tint-a: rgba(55, 175, 150, .36);
            --nv-tint-b: rgba(120, 98, 225, .42);
            --nv-line: rgba(255, 255, 255, .09);
            --nv-shadow: rgba(0, 0, 0, .7);
            --nv-chip: rgba(255, 255, 255, .05);
            --nv-chip-hover: rgba(255, 255, 255, .1);
            --nv-chip-line: rgba(255, 255, 255, .12);
            --nv-accent: #b4a9f0;
        }

        /* ── 2. LATAR: kabut lembut, redup, hampir diam ────────────── */
        html:not(.dark) body {
            background-color: #eef1f8 !important;
            background-image: linear-gradient(160deg, #d3f0e6 0%, #dce3fb 50%, #eddaf9 100%) !important;
        }

        html.dark body {
            background-color: #0d1222 !important;
            background-image: linear-gradient(160deg, #08151c 0%, #0c102e 50%, #170d2c 100%) !important;
        }

        html:not(.dark) body::before {
            inset: -20%;
            background:
                radial-gradient(40% 38% at 10% 12%, rgba(95, 205, 175, .70), transparent 72%),
                radial-gradient(38% 38% at 90% 10%, rgba(140, 120, 238, .64), transparent 72%),
                radial-gradient(42% 40% at 74% 94%, rgba(95, 185, 242, .62), transparent 72%),
                radial-gradient(34% 34% at 6% 90%, rgba(236, 140, 202, .46), transparent 72%) !important;
            animation: cm-drift 34s ease-in-out infinite alternate !important;
        }

        html.dark body::before {
            inset: -20%;
            background:
                radial-gradient(40% 38% at 10% 12%, rgba(45, 175, 150, .44), transparent 72%),
                radial-gradient(38% 38% at 90% 10%, rgba(110, 88, 220, .50), transparent 72%),
                radial-gradient(42% 40% at 74% 94%, rgba(55, 140, 210, .42), transparent 72%),
                radial-gradient(34% 34% at 6% 90%, rgba(185, 85, 185, .34), transparent 72%) !important;
        }

        @keyframes cm-drift {
            from {
                transform: translate3d(-1.5%, -1%, 0) scale(1);
            }

            to {
                transform: translate3d(1.5%, 2%, 0) rotate(2deg) scale(1.04);
            }
        }

        /* tirai aurora: nyaris tak terasa, hanya memberi kedalaman di atas */
        html::after {
            top: -18%;
            height: 56vh;
            filter: blur(72px);
            opacity: .66;
            animation: cm-curtain 28s ease-in-out infinite alternate !important;
        }

        html.dark::after {
            opacity: .46;
        }

        @keyframes cm-curtain {
            from {
                transform: translate3d(-3%, 0, 0) skewY(-6deg);
            }

            to {
                transform: translate3d(3%, 3vh, 0) skewY(-3deg);
            }
        }

        html:is(.dark, :not(.dark)) body::after {
            background: radial-gradient(520px circle at var(--px, 72%) var(--py, 8%), rgba(160, 125, 235, .13), transparent 65%) !important;
        }

        /* ── 3. SIDEBAR ───────────────────────────────────────────── */
        html:not(.dark) body #appSidebar {
            background-color: #e3ebf7 !important;
            background-image:
                radial-gradient(120% 45% at 0% 0%, rgba(95, 205, 175, .55), transparent 68%),
                radial-gradient(110% 45% at 100% 100%, rgba(236, 140, 202, .40), transparent 68%),
                linear-gradient(175deg, #c2ebdd 0%, #c6d6fa 50%, #dac4f6 100%) !important;
            border-right: 1px solid #c3cae6 !important;
            box-shadow: 4px 0 22px -16px rgba(90, 80, 170, .35) !important;
        }

        html.dark body #appSidebar {
            background-color: #0e1528 !important;
            background-image:
                radial-gradient(120% 45% at 0% 0%, rgba(45, 175, 150, .32), transparent 68%),
                radial-gradient(110% 45% at 100% 100%, rgba(185, 85, 185, .30), transparent 68%),
                linear-gradient(175deg, #0a1d22 0%, #0e1432 50%, #1a1030 100%) !important;
            border-right: 1px solid #252f58 !important;
            box-shadow: none !important;
        }

        /* ── 4. PROJECT: tiap item = kartu solid dengan aksen ──────── */
        #sidebarProjectTree> :nth-child(6n+1) {
            --pj: #7c6ee6;
        }

        #sidebarProjectTree> :nth-child(6n+2) {
            --pj: #3aa6d8;
        }

        #sidebarProjectTree> :nth-child(6n+3) {
            --pj: #2fb38a;
        }

        #sidebarProjectTree> :nth-child(6n+4) {
            --pj: #d86fb8;
        }

        #sidebarProjectTree> :nth-child(6n+5) {
            --pj: #e0963c;
        }

        #sidebarProjectTree> :nth-child(6n+6) {
            --pj: #5b8def;
        }

        #navAllBoardsBtn {
            --pj: #7c6ee6;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):not([class*="bg-emerald-600"]),
        html:is(.dark, :not(.dark)) body #navAllBoardsBtn:not(.active-scope):not([class*="bg-brand-600"]) {
            border: 1px solid var(--sol-border) !important;
            border-radius: 12px !important;
            background-color: var(--sol-bg) !important;
            background-image: none !important;
            color: var(--sol-text) !important;
            box-shadow:
                inset 4px 0 0 var(--pj, #7c6ee6),
                0 1px 2px rgba(30, 35, 90, .10),
                0 6px 12px -9px rgba(60, 60, 150, .38) !important;
            transition: transform .18s var(--sns-ease, ease), box-shadow .18s, border-color .18s;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):not([class*="bg-emerald-600"]) svg:first-child,
        html:is(.dark, :not(.dark)) body #navAllBoardsBtn:not(.active-scope):not([class*="bg-brand-600"]) svg:first-child {
            color: var(--pj, #7c6ee6) !important;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):not([class*="bg-emerald-600"]):hover,
        html:is(.dark, :not(.dark)) body #navAllBoardsBtn:not(.active-scope):not([class*="bg-brand-600"]):hover {
            transform: translateX(2px);
            border-color: var(--pj, #7c6ee6) !important;
            background-image: linear-gradient(90deg, color-mix(in srgb, var(--pj, #7c6ee6) 12%, transparent), transparent 75%) !important;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-50"]:not([class*="bg-brand-600"]) {
            border-color: var(--pj, #7c6ee6) !important;
            background-image: linear-gradient(90deg, color-mix(in srgb, var(--pj, #7c6ee6) 18%, transparent), transparent 85%) !important;
        }

        /* item aktif: gradien aurora mengalir pelan */
        html:is(.dark, :not(.dark)) body:not(.dashboard-mode) #navAllBoardsBtn.active-scope,
        html:is(.dark, :not(.dark)) body:not(.dashboard-mode) #navAllBoardsBtn[class*="bg-brand-600"],
        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            background-image: var(--au-flow) !important;
            background-size: 180% 100% !important;
            border-color: rgba(255, 255, 255, .3) !important;
            border-radius: 12px !important;
            animation: cm-flow 12s ease-in-out infinite alternate;
            box-shadow: 0 10px 20px -10px rgba(100, 80, 210, .6) !important;
        }

        @keyframes cm-flow {
            from {
                background-position: 0% 50%;
            }

            to {
                background-position: 100% 50%;
            }
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree button[onclick^="toggleBoardDropdown"] {
            background-color: var(--sol-bg) !important;
            border: 1px solid var(--sol-border) !important;
            border-radius: 10px !important;
            color: var(--sol-text) !important;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree button[onclick^="toggleBoardDropdown"]:hover {
            border-color: var(--pj, #7c6ee6) !important;
            color: var(--pj, #7c6ee6) !important;
        }

        #sidebarProjectTree .sns-subproject-row::before {
            border-left: 2px solid color-mix(in srgb, var(--pj, #7c6ee6) 50%, transparent) !important;
        }

        #sidebarProjectTree .sns-subproject-row::after {
            border-top: 2px solid color-mix(in srgb, var(--pj, #7c6ee6) 50%, transparent) !important;
        }

        /* ── 5. NAVBAR ────────────────────────────────────────────── */
        html:is(.dark, :not(.dark)) body header.h-14 {
            background-color: var(--nv-bg) !important;
            background-image: linear-gradient(90deg, var(--nv-tint-a) 0%, transparent 40%, transparent 60%, var(--nv-tint-b) 100%) !important;
            border-bottom: 1px solid var(--nv-line) !important;
            box-shadow: 0 12px 26px -20px var(--nv-shadow) !important;
            padding-inline: 1.5rem;
            backdrop-filter: blur(14px) saturate(1.2);
            -webkit-backdrop-filter: blur(14px) saturate(1.2);
        }

        html.sns-scrolled body header.h-14 {
            box-shadow: 0 16px 30px -18px var(--nv-shadow) !important;
        }

        @keyframes cm-ribbon {
            from {
                background-position: 0% 0;
            }

            to {
                background-position: 100% 0;
            }
        }

        /* kilau dimatikan agar navbar tidak ramai */
        header.h-14::before {
            animation: none !important;
            opacity: 0;
        }

        /* garis aksen di dasar navbar: gradien aurora, memudar di kedua ujung */
        header.h-14::after {
            left: 0 !important;
            right: 0 !important;
            bottom: -1px !important;
            height: 3px !important;
            background: var(--au-ribbon) !important;
            background-size: 200% 100% !important;
            opacity: 1 !important;
            animation: cm-ribbon 14s ease-in-out infinite alternate !important;
            -webkit-mask-image: linear-gradient(90deg, transparent, #000 18%, #000 82%, transparent);
            mask-image: linear-gradient(90deg, transparent, #000 18%, #000 82%, transparent);
        }

        /* judul: penanda vertikal = "kamu sedang di scope ini" */
        header.h-14 #activeScopeTitle::before {
            content: "";
            display: inline-block;
            width: 4px;
            height: 1.15em;
            margin-right: .6rem;
            border-radius: 4px;
            vertical-align: -.2em;
            background: var(--au-flow);
        }

        /* progres: chip solid */
        html:is(.dark, :not(.dark)) body header.h-14 #boardProgressSummary {
            background-color: var(--nv-chip);
            border: 1px solid var(--nv-chip-line);
            border-radius: 12px;
            padding: .3rem .75rem;
            box-shadow: 0 1px 2px rgba(40, 50, 110, .08);
        }

        /* tombol kontrol: chip dengan border jelas */
        html:is(.dark, :not(.dark)) body header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):not([class*="bg-red-"]):not(#boardProgressSummary *) {
            background-color: var(--nv-chip) !important;
            border: 1px solid var(--nv-chip-line) !important;
            box-shadow: 0 1px 2px rgba(40, 50, 110, .08) !important;
        }

        html:is(.dark, :not(.dark)) body header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):not([class*="bg-red-"]):not(#boardProgressSummary *):hover {
            background-color: var(--nv-chip-hover) !important;
            border-color: var(--nv-accent) !important;
            box-shadow: 0 6px 14px -8px var(--nv-shadow) !important;
            translate: 0 -1px;
        }

        /* badge role */
        header.h-14 :has(> #rolePillText) {
            border: 1px solid var(--nv-chip-line);
            border-radius: 999px;
            background-image: linear-gradient(90deg, var(--nv-tint-a), var(--nv-tint-b));
        }

        header.h-14 #rolePillText {
            color: var(--nv-accent);
            font-weight: 700;
        }

        /* avatar: cincin tipis */
        html:is(.dark, :not(.dark)) body header.h-14 [class*="rounded-full"][class*="w-8"]:not(button),
        html:is(.dark, :not(.dark)) body header.h-14 [class*="rounded-full"][class*="w-9"]:not(button) {
            box-shadow: 0 0 0 2px var(--nv-bg), 0 0 0 3.5px color-mix(in srgb, var(--nv-accent) 55%, transparent) !important;
        }

        /* ── 6. KOLOM KANBAN: tint halus di bagian atas ────────────── */
        html:is(.dark, :not(.dark)) body main .grid>div:has(> div > #col-todo),
        html:is(.dark, :not(.dark)) body main .grid>div:has(> div > #col-in_progress),
        html:is(.dark, :not(.dark)) body main .grid>div:has(> div > #col-done) {
            background-image: linear-gradient(180deg, color-mix(in srgb, var(--col-accent) 36%, transparent) 0, transparent 150px) !important;
        }

        @media (prefers-reduced-motion: reduce) {

            html::after,
            body::before,
            header.h-14::after,
            html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"],
            html:is(.dark, :not(.dark)) body #navAllBoardsBtn {
                animation: none !important;
            }

            #sidebarProjectTree [onclick^="selectSidebarScope"],
            #navAllBoardsBtn {
                transition: none !important;
            }
        }
    </style>
    <style id="sns-nav-fix">
        /* ═══ Sidebar: Dashboard & Management Reports — hover, klik, dan state aktif (.is-active diatur JS dari URL) ═══ */
        #appSidebar #navDashboardBtn,
        #appSidebar #navReportsBtn {
            position: relative;
            cursor: pointer;
            text-decoration: none;
            transition: background .2s ease, color .2s ease, transform .2s ease, box-shadow .2s ease;
        }

        /* hover */
        html:is(.dark, :not(.dark)) body #appSidebar :is(#navDashboardBtn, #navReportsBtn):not(.is-active):hover,
        html:is(.dark, :not(.dark)) body #appSidebar :is(#navDashboardBtn, #navReportsBtn):not(.is-active):focus-visible {
            background-color: var(--sns-sidebar-hover) !important;
            background-image: none !important;
            color: var(--sns-sidebar-active) !important;
            transform: translateX(3px);
        }

        /* ditekan */
        html:is(.dark, :not(.dark)) body #appSidebar :is(#navDashboardBtn, #navReportsBtn):active {
            transform: translateX(3px) scale(.98);
        }

        /* aktif */
        html:is(.dark, :not(.dark)) body #appSidebar :is(#navDashboardBtn, #navReportsBtn).is-active {
            background-color: transparent !important;
            background-image: var(--au-flow) !important;
            color: #fff !important;
            box-shadow: 0 8px 18px -10px rgba(100, 90, 200, .6), inset 0 1px 0 rgba(255, 255, 255, .2) !important;
            transform: none;
        }

        #appSidebar :is(#navDashboardBtn, #navReportsBtn).is-active * {
            color: #fff !important;
        }

        /* Reports / Dashboard yang TIDAK aktif: paksa polos (menimpa aturan lain dari dashboard.css dll.), hover tetap hidup */
        html:is(.dark, :not(.dark)) body #appSidebar :is(#navDashboardBtn, #navReportsBtn):not(.is-active):not(:hover):not(:focus-visible):not(:active) {
            background-color: transparent !important;
            background-image: none !important;
            color: var(--sns-sidebar-text) !important;
            box-shadow: none !important;
        }

        html:is(.dark, :not(.dark)) body #appSidebar :is(#navDashboardBtn, #navReportsBtn):not(.is-active):not(:hover):not(:focus-visible):not(:active) * {
            color: var(--sns-sidebar-text) !important;
        }

        /* Semua Board IT saat di Dashboard / Reports: tidak aktif, tapi hover & klik tetap terasa */
        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn:not(:hover):not(:focus-visible):not(:active) {
            background-color: transparent !important;
            background-image: none !important;
            color: var(--sns-sidebar-text) !important;
            box-shadow: none !important;
            animation: none !important;
        }

        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn:is(:hover, :focus-visible) {
            background-color: var(--sns-sidebar-hover) !important;
            background-image: none !important;
            color: var(--sns-sidebar-active) !important;
            transform: translateX(3px);
            animation: none !important;
        }

        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn:active {
            transform: translateX(3px) scale(.98);
        }

        body.sns-page-mode #appSidebar #navAllBoardsBtn {
            cursor: pointer;
            transition: background .2s ease, color .2s ease, transform .2s ease;
        }

        body.sns-page-mode #appSidebar #navAllBoardsBtn::before {
            content: none !important;
        }


        /* ── Filter tanggal custom: popover melayang, tidak mengubah layout toolbar ── */
        #itflowBoardToolbar {
            position: relative;
            z-index: 30;
        }

        div:has(> #customDateControls) {
            position: relative;
        }

        #customDateControls:not(.hidden) {
            position: absolute;
            top: calc(100% + 8px);
            left: 0;
            z-index: 60;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
            width: max-content;
            max-width: min(92vw, 460px);
            padding: 12px;
            border-radius: 14px;
            border: 1px solid var(--sns-toolbar-border, #e2e8f0);
            background: var(--sns-sidebar-bg, #fff);
            box-shadow: 0 18px 40px -12px rgba(15, 23, 42, .35);
        }

        #customDateControls label {
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 11px;
            font-weight: 600;
        }

        #customDateControls input[type="date"] {
            width: 140px;
            min-width: 0;
            padding: 6px 8px;
            font-size: 12px;
            border-radius: 10px;
        }

        #customDateControls button {
            padding: 7px 14px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        /* Semua Board IT di Dashboard/Reports: ikon, label, badge ikut warna tombol (bukan putih sisa gaya aktif) */
        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn :is(svg, i, span, div) {
            color: inherit !important;
        }

        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn span[class*="rounded-full"],
        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn span[class*="bg-"] {
            background-color: rgba(100, 116, 139, .16) !important;
            background-image: none !important;
        }

        html:is(.dark, :not(.dark)) body.sns-page-mode #appSidebar #navAllBoardsBtn :is(svg, svg *) {
            stroke: currentColor !important;
            opacity: 1 !important;
        }
    </style>
    <script>
        /* Menu aktif sidebar: dihitung dari URL, berubah instan saat diklik, dan tahan terhadap tombol yang disisipkan belakangan */
        (function snsNavActive() {
            const pathNow = () => location.pathname.replace(/\/+$/, '');
            const state = () => {
                const p = pathNow();
                const reports = p.includes('management-reports');
                const dash = !reports && (p.endsWith('/dashboard') || document.body.classList.contains('dashboard-mode'));
                return { reports, dash };
            };
            function paint(force) {
                const st = force || state();
                document.body.classList.toggle('sns-page-mode', st.reports || st.dash);
                document.getElementById('navReportsBtn')?.classList.toggle('is-active', st.reports);
                document.getElementById('navDashboardBtn')?.classList.toggle('is-active', st.dash);
            }

            // Klik: pindahkan sorotan seketika (sebelum halaman berpindah)
            document.addEventListener('click', e => {
                const a = e.target.closest && e.target.closest('#navDashboardBtn, #navReportsBtn');
                if (!a) return;
                paint({ reports: a.id === 'navReportsBtn', dash: a.id === 'navDashboardBtn' });
            }, true);

            // Tombol Dashboard disisipkan lewat JS: pasang status begitu ia muncul
            const start = () => {
                paint();
                new MutationObserver(() => paint()).observe(document.getElementById('appSidebar') || document.body, { childList: true, subtree: true });
                setTimeout(paint, 400);
            };
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
            else start();
            window.addEventListener('pageshow', () => paint());
        })();
    </script>
    {{-- ================================================================
    SNS GLASSY GLOW — layer PALING AKHIR. Kaca buram (frosted) + tepi cahaya + glow berwarna.
    Hapus blok <style id="sns-glass-glow"> ini untuk kembali ke tampilan sebelumnya.
    ================================================================= --}}
    <style id="sns-glass-glow">
        /* ── 1. TOKEN ─────────────────────────────────────────────── */
        html:not(.dark) body {
            --gg-panel: rgba(255, 255, 255, .42);
            --gg-card: rgba(255, 255, 255, .66);
            --gg-modal: rgba(255, 255, 255, .84);
            --gg-nav: rgba(255, 255, 255, .55);
            --gg-chip: rgba(255, 255, 255, .62);
            --gg-edge: rgba(255, 255, 255, .85);
            --gg-line: rgba(255, 255, 255, .55);
            --gg-shade: rgba(70, 70, 160, .30);
            --gg-hi: inset 0 1px 0 rgba(255, 255, 255, .9), inset 0 -1px 0 rgba(120, 120, 200, .10);
            --gg-glow: rgba(122, 95, 224, .55);
        }

        html.dark body {
            --gg-panel: rgba(18, 26, 56, .42);
            --gg-card: rgba(32, 44, 86, .50);
            --gg-modal: rgba(20, 28, 58, .80);
            --gg-nav: rgba(14, 20, 44, .50);
            --gg-chip: rgba(255, 255, 255, .07);
            --gg-edge: rgba(255, 255, 255, .16);
            --gg-line: rgba(255, 255, 255, .10);
            --gg-shade: rgba(0, 0, 0, .55);
            --gg-hi: inset 0 1px 0 rgba(255, 255, 255, .14), inset 0 -1px 0 rgba(0, 0, 0, .25);
            --gg-glow: rgba(150, 125, 255, .60);
        }

        /* ── 2. NAVBAR: kaca + garis cahaya ───────────────────────── */
        html:is(.dark, :not(.dark)) body header.h-14 {
            background-color: var(--gg-nav) !important;
            backdrop-filter: blur(20px) saturate(1.7) !important;
            -webkit-backdrop-filter: blur(20px) saturate(1.7) !important;
            border-bottom: 1px solid var(--gg-edge) !important;
            box-shadow: var(--gg-hi), 0 10px 40px -18px var(--gg-glow) !important;
        }

        html:is(.dark, :not(.dark)) body header.h-14 #boardProgressSummary,
        html:is(.dark, :not(.dark)) body header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):not([class*="bg-red-"]):not(#boardProgressSummary *) {
            background-color: var(--gg-chip) !important;
            border: 1px solid var(--gg-edge) !important;
            backdrop-filter: blur(10px) saturate(1.5);
            -webkit-backdrop-filter: blur(10px) saturate(1.5);
            box-shadow: var(--gg-hi), 0 4px 14px -8px var(--gg-shade) !important;
            transition: box-shadow .25s, translate .25s, border-color .25s;
        }

        html:is(.dark, :not(.dark)) body header.h-14 button:not([class*="bg-brand-"]):not([class*="bg-emerald-"]):not([class*="bg-red-"]):not(#boardProgressSummary *):hover {
            border-color: var(--gg-glow) !important;
            box-shadow: var(--gg-hi), 0 0 0 1px var(--gg-glow), 0 0 20px -2px var(--gg-glow) !important;
        }

        /* ── 3. SIDEBAR: item project jadi kaca, aktif menyala ────── */
        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):not([class*="bg-emerald-600"]),
        html:is(.dark, :not(.dark)) body #navAllBoardsBtn:not(.active-scope):not([class*="bg-brand-600"]) {
            background-color: var(--gg-card) !important;
            border: 1px solid var(--gg-edge) !important;
            backdrop-filter: blur(10px) saturate(1.5);
            -webkit-backdrop-filter: blur(10px) saturate(1.5);
            box-shadow:
                inset 4px 0 0 var(--pj, #7c6ee6),
                var(--gg-hi),
                0 8px 18px -12px var(--gg-shade) !important;
        }

        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"]:not([class*="bg-brand-600"]):not([class*="bg-emerald-600"]):hover,
        html:is(.dark, :not(.dark)) body #navAllBoardsBtn:not(.active-scope):not([class*="bg-brand-600"]):hover {
            box-shadow:
                inset 4px 0 0 var(--pj, #7c6ee6),
                0 0 0 1px color-mix(in srgb, var(--pj, #7c6ee6) 60%, transparent),
                0 0 22px -4px color-mix(in srgb, var(--pj, #7c6ee6) 65%, transparent) !important;
        }

        html:is(.dark, :not(.dark)) body:not(.dashboard-mode) #navAllBoardsBtn.active-scope,
        html:is(.dark, :not(.dark)) body:not(.dashboard-mode) #navAllBoardsBtn[class*="bg-brand-600"],
        html:is(.dark, :not(.dark)) body #sidebarProjectTree [onclick^="selectSidebarScope"][class*="bg-brand-600"] {
            border-color: rgba(255, 255, 255, .55) !important;
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, .45),
                0 0 0 1px rgba(255, 255, 255, .18),
                0 0 26px -2px var(--gg-glow),
                0 12px 24px -10px var(--gg-glow) !important;
        }

        /* ── 4. KOLOM KANBAN: panel kaca dengan glow warna status ──── */
        html:is(.dark, :not(.dark)) body main .grid.grid>div:has(> div > :is(#col-todo, #col-in_progress, #col-done)) {
            background-color: color-mix(in srgb, var(--col-accent, #8f78f0) 9%, var(--gg-panel)) !important;
            backdrop-filter: blur(20px) saturate(1.7) !important;
            -webkit-backdrop-filter: blur(20px) saturate(1.7) !important;
            border: 1px solid var(--gg-edge) !important;
            box-shadow:
                var(--gg-hi),
                0 20px 44px -26px var(--gg-shade),
                0 0 34px -14px color-mix(in srgb, var(--col-accent, #8f78f0) 55%, transparent) !important;
            transition: box-shadow .3s, border-color .3s;
        }

        html:is(.dark, :not(.dark)) body main .grid.grid>div:has(> div > :is(#col-todo, #col-in_progress, #col-done)):hover {
            border-color: color-mix(in srgb, var(--col-accent, #8f78f0) 55%, var(--gg-edge)) !important;
            box-shadow:
                var(--gg-hi),
                0 24px 50px -24px var(--gg-shade),
                0 0 44px -8px color-mix(in srgb, var(--col-accent, #8f78f0) 70%, transparent) !important;
        }

        /* garis aksen di atas kolom ikut bercahaya */
        main .grid>div[class*="rounded-2xl"]::before {
            box-shadow: 0 0 14px 1px var(--col-accent, #8f78f0);
        }

        /* ── 5. KARTU TUGAS: kaca tipis, tepi terang, glow saat hover ─ */
        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]) {
            background-color: color-mix(in srgb, var(--stripe, #8b7be0) 7%, var(--gg-card)) !important;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]) {
            border: 1px solid var(--gg-edge) !important;
            box-shadow: var(--gg-hi), 0 10px 22px -14px var(--gg-shade) !important;
        }

        html:is(.dark, :not(.dark)) body .kanban-column>[data-id]:not(.kanban-task-card):not([class*="border-rose"]) {
            box-shadow: inset 5px 0 0 var(--stripe, #8b7be0), var(--gg-hi), 0 10px 22px -14px var(--gg-shade) !important;
        }

        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id]):not([class*="border-rose"]):hover {
            border-color: color-mix(in srgb, var(--stripe, #8b7be0) 65%, var(--gg-edge)) !important;
            box-shadow:
                var(--gg-hi),
                0 0 0 1px color-mix(in srgb, var(--stripe, #8b7be0) 45%, transparent),
                0 0 26px -2px color-mix(in srgb, var(--stripe, #8b7be0) 60%, transparent),
                0 16px 30px -14px var(--gg-shade) !important;
        }

        html body .kanban-task-card::before {
            box-shadow: 0 0 12px 1px var(--stripe, #8b7be0) !important;
        }

        /* task terlambat: glow merah lembut */
        html:is(.dark, :not(.dark)) body :is(.kanban-task-card, .kanban-column>[data-id])[class*="border-rose"] {
            box-shadow: var(--gg-hi), 0 0 22px -4px rgba(244, 63, 94, .5) !important;
        }

        /* kartu yang sedang di-drag: melayang dengan glow */
        .sortable-drag .kanban-task-card,
        .sortable-chosen .kanban-task-card {
            box-shadow: var(--gg-hi), 0 0 34px -2px var(--gg-glow), 0 26px 44px -16px var(--gg-shade) !important;
        }

        /* ── 6. MODAL & POPUP: panel kaca ─────────────────────────── */
        html body :is(dialog.board-modal, #detailModal > div, #newBoardModal > div, #exportModal > div) {
            background:
                linear-gradient(90deg, #4fc2a6, #5aa9e6, #8b7be0, #d986c8) top left / 100% 4px no-repeat,
                var(--gg-modal) !important;
            border: 1px solid var(--gg-edge) !important;
            backdrop-filter: blur(26px) saturate(1.6);
            -webkit-backdrop-filter: blur(26px) saturate(1.6);
            box-shadow:
                var(--gg-hi),
                0 0 60px -14px var(--gg-glow),
                0 32px 70px -22px var(--gg-shade) !important;
        }

        /* ── 7. INPUT: fokus menyala ──────────────────────────────── */
        html body :is(input, select, textarea):not([type="checkbox"]):not([type="radio"]):not([type="range"]):focus {
            border-color: var(--gg-glow) !important;
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--gg-glow) 28%, transparent), 0 0 18px -2px var(--gg-glow) !important;
            outline: none;
        }

        /* ── 8. FALLBACK ──────────────────────────────────────────── */
        @supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
            html:not(.dark) body { --gg-panel: rgba(244, 246, 253, .92); --gg-card: rgba(255, 255, 255, .96); --gg-modal: #fff; --gg-nav: rgba(255, 255, 255, .95); }
            html.dark body { --gg-panel: rgba(18, 26, 56, .94); --gg-card: rgba(32, 44, 86, .96); --gg-modal: #141c3a; --gg-nav: rgba(14, 20, 44, .96); }
        }

        @media (prefers-reduced-transparency: reduce) {
            html:not(.dark) body { --gg-panel: rgba(244, 246, 253, .96); --gg-card: #fff; --gg-modal: #fff; --gg-nav: rgba(255, 255, 255, .97); }
            html.dark body { --gg-panel: rgba(18, 26, 56, .97); --gg-card: #202c56; --gg-modal: #141c3a; --gg-nav: rgba(14, 20, 44, .97); }
        }
    </style>
    <style id="sns-export-modal-polish">
        /* ═══ REKAP EXCEL — ikut tema aurora-glass (--gg-*, --au-flow) ═══ */
        #exportModal {
            --x-card: var(--gg-card, rgba(255,255,255,.66));
            --x-edge: var(--gg-edge, rgba(255,255,255,.85));
            --x-hi: var(--gg-hi, inset 0 1px 0 rgba(255,255,255,.9));
            --x-glow: var(--gg-glow, rgba(122,95,224,.55));
            --x-shade: var(--gg-shade, rgba(70,70,160,.30));
            --x-flow: var(--au-flow, linear-gradient(115deg,#1fa08e 0%,#3f78de 46%,#7a5fe0 76%,#c05cb8 100%));
            --x-ac: #7a5fe0;
            --x-text: #2b2f55; --x-muted: #7480a6;
        }
        html.dark #exportModal { --x-ac: #967fff; --x-text: #e6e9ff; --x-muted: #98a2cf; }
        html body #exportModal > div { overflow-y: auto; max-height: calc(100vh - 32px); }

        /* judul section */
        html body #exportModal [class*="uppercase"] {
            display: flex; align-items: center; gap: 8px;
            font-size: 10.5px !important; font-weight: 800 !important; letter-spacing: .1em !important;
            color: var(--x-muted) !important;
        }
        html body #exportModal [class*="uppercase"]::before {
            content: ""; width: 4px; height: 12px; border-radius: 4px; background: var(--x-flow);
            box-shadow: 0 0 10px -1px var(--x-glow);
        }

        /* kartu periode — kaca seperti kartu task / sidebar */
        html body #exportModal .exp-period-btn {
            position: relative; padding: 12px 14px 12px 16px !important; border-radius: 14px !important;
            border: 1px solid var(--x-edge) !important; background-color: var(--x-card) !important;
            backdrop-filter: blur(10px) saturate(1.5); -webkit-backdrop-filter: blur(10px) saturate(1.5);
            box-shadow: var(--x-hi), 0 10px 22px -14px var(--x-shade) !important;
            color: var(--x-text); text-align: left; cursor: pointer;
            transition: box-shadow .25s, translate .25s, border-color .25s, background-color .25s;
        }
        html body #exportModal .exp-period-btn:hover {
            translate: 0 -1px; border-color: var(--x-glow) !important;
            box-shadow: var(--x-hi), 0 0 0 1px var(--x-glow), 0 0 22px -4px var(--x-glow), 0 14px 26px -14px var(--x-shade) !important;
        }
        html body #exportModal .exp-period-btn:focus-visible { outline: 2px solid var(--x-ac); outline-offset: 2px; }
        html body #exportModal .exp-period-btn :is(.font-bold, .text-xs, .sns-exp-t) { font-weight: 700; color: var(--x-text); }
        html body #exportModal .exp-period-btn :is(.sns-exp-s, [class*="text-["]) { color: var(--x-muted); }

        /* terpilih: stripe kiri + glow, sama bahasa visual sidebar aktif */
        html body #exportModal .exp-period-btn:is([aria-pressed="true"], .active, .is-active, .selected, [data-active="true"], [class*="emerald"]) {
            background-color: color-mix(in srgb, var(--x-ac) 13%, var(--x-card)) !important;
            border-color: color-mix(in srgb, var(--x-ac) 65%, var(--x-edge)) !important;
            box-shadow: inset 4px 0 0 var(--x-ac), var(--x-hi), 0 0 26px -4px var(--x-glow), 0 12px 24px -12px var(--x-glow) !important;
        }
        html body #exportModal .exp-period-btn:is([aria-pressed="true"], .active, .is-active, .selected, [data-active="true"], [class*="emerald"])::after {
            content: "✓"; position: absolute; top: 9px; right: 9px; width: 18px; height: 18px;
            display: grid; place-items: center; border-radius: 50%;
            font-size: 11px; font-weight: 800; color: #fff; background: var(--x-flow);
            box-shadow: 0 0 12px -1px var(--x-glow);
        }

        /* blok custom tanggal (di atas pilihan board) */
        .sns-exp-customwrap { display: flex; flex-direction: column; gap: 10px; margin: 0 0 4px; }
        .sns-exp-custom { display: flex !important; align-items: center; gap: 12px; width: 100%; }
        .sns-exp-ico {
            flex: none; display: grid; place-items: center; width: 38px; height: 38px; border-radius: 12px;
            color: #fff; background: var(--x-flow);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.35), 0 8px 16px -8px var(--x-glow);
        }
        .sns-exp-txt { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1; }
        .sns-exp-t { font-size: 12.5px; line-height: 1.2; }
        .sns-exp-s { font-size: 11px; line-height: 1.3; }
        .sns-exp-chev { flex: none; color: var(--x-muted); transition: transform .25s; }
        .sns-exp-custom[aria-pressed="true"] .sns-exp-chev { transform: rotate(180deg); color: var(--x-ac); }
        .sns-exp-custom[aria-pressed="true"]::after { display: none !important; }

        .sns-exp-dates {
            display: grid; grid-template-columns: 1fr 1fr; gap: 12px; padding: 14px;
            border-radius: 14px; border: 1px solid var(--x-edge);
            background: color-mix(in srgb, var(--x-ac) 7%, var(--x-card));
            box-shadow: var(--x-hi), 0 0 24px -12px var(--x-glow);
            animation: sns-exp-in .22s cubic-bezier(.2,.8,.2,1) both;
        }
        @keyframes sns-exp-in { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
        .sns-exp-dates[hidden], .sns-exp-error[hidden] { display: none !important; }

        .sns-exp-filters { display: flex; flex-direction: column; gap: 12px; margin-top: 14px; }
        .sns-exp-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
        .sns-exp-lbl { font-size: 11px; font-weight: 700; color: var(--x-muted); letter-spacing: .02em; }
        html body #exportModal :is(.sns-exp-field input, .sns-exp-field select) {
            width: 100%; height: 42px; padding: 0 12px; border-radius: 12px;
            border: 1px solid var(--x-edge); background-color: color-mix(in srgb, var(--x-card) 80%, transparent);
            box-shadow: var(--x-hi); color: var(--x-text); font-size: 13px; font-weight: 500; color-scheme: light;
        }
        html.dark body #exportModal :is(.sns-exp-field input, .sns-exp-field select) { color-scheme: dark; }
        html body #exportModal .sns-exp-field select {
            appearance: none; -webkit-appearance: none; padding-right: 36px; cursor: pointer;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%237480a6' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 12px center;
        }
        html body #exportModal .sns-exp-field :is(input, select):hover { border-color: var(--x-glow); }

        /* hint validasi */
        .sns-exp-error {
            display: flex; align-items: flex-start; gap: 8px; margin: 0; padding: 10px 12px;
            border-radius: 12px; font-size: 11.5px; line-height: 1.45; font-weight: 600;
            color: #a16207; background: rgba(245,158,11,.12); border: 1px solid rgba(245,158,11,.35);
        }
        .sns-exp-error::before { content: "!"; flex: none; width: 16px; height: 16px; display: grid; place-items: center; border-radius: 50%; font-size: 11px; font-weight: 800; color: #fff; background: #f59e0b; }
        html.dark .sns-exp-error { color: #fcd34d; }

        /* kotak jumlah task = elemen tepat setelah blok PIC */
        #exportFiltersWrap + * {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            margin-top: 14px; padding: 12px 14px; border-radius: 14px;
            border: 1px solid var(--x-edge); background-color: var(--x-card);
            box-shadow: inset 4px 0 0 #2f9484, var(--x-hi), 0 10px 22px -14px var(--x-shade);
        }

        /* footer: tombol Download sama dengan tombol Rekap Excel di toolbar */
        html body #exportModal button[onclick*="confirmExportExcel"] {
            min-height: 42px; padding: 0 18px; border-radius: 12px; border: 0 !important;
            font-size: 12.5px; font-weight: 700; color: #fff !important; cursor: pointer;
            background: linear-gradient(115deg, #2f9484, #3a8fae) !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.25), 0 10px 18px -10px rgba(40,140,150,.8) !important;
            transition: translate .2s, filter .2s, box-shadow .2s;
        }
        html body #exportModal button[onclick*="confirmExportExcel"]:hover { translate: 0 -1px; filter: brightness(1.07); box-shadow: inset 0 1px 0 rgba(255,255,255,.3), 0 0 24px -2px rgba(58,143,174,.8), 0 14px 22px -10px rgba(40,140,150,.9) !important; }
        html body #exportModal button[onclick*="confirmExportExcel"]:disabled { opacity: .5; cursor: not-allowed; translate: 0; }
        html body #exportModal button[onclick*="closeExport"] {
            min-height: 42px; padding: 0 16px; border-radius: 12px; font-size: 12.5px; font-weight: 700; cursor: pointer;
            color: var(--x-text); background-color: var(--gg-chip, rgba(255,255,255,.62)); border: 1px solid var(--x-edge);
            box-shadow: var(--x-hi); transition: border-color .2s, box-shadow .2s;
        }
        html body #exportModal button[onclick*="closeExport"]:hover { border-color: var(--x-glow); box-shadow: var(--x-hi), 0 0 18px -4px var(--x-glow); }

        @media (max-width: 420px) { .sns-exp-dates { grid-template-columns: 1fr; } }
        @media (prefers-reduced-motion: reduce) { #exportModal *, .sns-exp-dates { transition: none !important; animation: none !important; } }
    </style>
</head>

<body
    class="{{ $reportsMode ? 'reports-mode ' : '' }}{{ $dashboardMode ? 'dashboard-mode ' : '' }}{{ $chatMode ? 'chat-mode ' : '' }}bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 font-sans antialiased selection:bg-brand-500 selection:text-white">
    {!! $workspace !!}
    <dialog id="boardConfirmDialog" class="board-modal board-confirm" aria-labelledby="boardConfirmTitle">
        <header>
            <h2 id="boardConfirmTitle"></h2><button type="button" data-modal-close aria-label="Tutup">×</button>
        </header>
        <div class="confirm-body">
            <p>Anda akan menghapus <strong data-confirm-name></strong>.</p>
            <p class="confirm-impact" data-confirm-impact></p>
        </div>
        <div class="confirm-actions"><button type="button" data-modal-cancel>Batal</button><button type="button"
                class="danger" data-modal-confirm>Hapus</button></div>
    </dialog>
    <dialog id="userManagementModal" class="board-modal user-management-modal" aria-labelledby="userManagementTitle">
        <header>
            <div>
                <h2 id="userManagementTitle">Manajemen User</h2><small>Kelola TL dan Staff</small>
            </div><button type="button" data-user-close aria-label="Tutup">×</button>
        </header>
        <div class="user-management-body">
            <div id="userManagementList" class="user-management-list"></div>
            <form id="userManagementForm" class="user-management-form">
                <input type="hidden" id="managedUserId">
                <label>Nama<input id="managedUserName" required maxlength="255"></label>
                <label>NIP<input id="managedUserNip" type="text" required
                        maxlength="20" autocomplete="off"></label>
                <label>Role<select id="managedUserRole">
                        <option value="manager_it">Manager IT</option>
                        <option value="tl">Team Leader</option>
                        <option value="it_staff">Staff</option>
                    </select></label>
                <label>Password<input id="managedUserPassword" type="password" minlength="8"
                        placeholder="Minimal 8 karakter"></label>
                <fieldset id="managedAssignmentField" class="user-assignment-field">
                    <legend>Penempatan Staff</legend>
                    <label class="user-radio"><input type="radio" name="managedAssignment" value="atl" checked> Langsung
                        ke ATL</label>
                    <label class="user-radio"><input type="radio" name="managedAssignment" value="tl"> Di bawah Team
                        Lead</label>
                    <div id="managedTlField" class="tl-checkbox-list"></div>
                </fieldset>
                <div class="user-form-error field-error" id="userManagementError"></div>
                <footer><button type="button" data-user-cancel>Batal</button><button type="submit"
                        class="primary user-save-button">Simpan User</button></footer>
            </form>
        </div>
    </dialog>
    <form id="laravel-logout" method="post" action="{{ route('logout') }}" hidden>@csrf</form>
    <script>
        const itflowData = @json($prototypeData);
        const teamMembers = itflowData.teamMembers;
        /* ── Nama tampilan (panggilan). Kunci = nama lengkap di database, nilai = nama yang tampil ── */
        const SNS_DISPLAY_NAMES = {
            'FARHAN HAIDAR ROSADI': 'FARHAN',
            'JUHDI ROSADI': 'JUHDI',
            'ELDONI MOSUL': 'MOSUL',
            'DHIAURRAHMAN RAZIQ RAMADHAN': 'RAZIQ',
            'ZULFIAN': 'ZULFIAN',
            'MUHAMMAD RANGGA PRAMUDYA': 'RANGGA',
            'ARIS ANGGARA PUTRA': 'ARIS',
            'AHMAD DAVI RAMADANI': 'DAVI',
            'DIMAS TRI SAPUTRA': 'DIMAS',
            'MOCHAMMAD ATHAR RIZALDI': 'ATHAR',
            'DESY NURSALSABILA': 'DESY'
        };
        const snsShortName = n => (typeof n === 'string' && SNS_DISPLAY_NAMES[n.trim().replace(/\s+/g, ' ').toUpperCase()]) || n;
        /* ── Warna avatar per orang: ganti parameter background= di URL avatar (ui-avatars) ── */
        const SNS_AVATAR_BG = {
            FARHAN: '2563eb', JUHDI: '059669', MOSUL: 'd97706', RAZIQ: 'dc2626', ZULFIAN: '7c3aed',
            RANGGA: '0891b2', ARIS: 'db2777', DAVI: '4f46e5', DIMAS: '65a30d', ATHAR: 'ea580c',
            DESY: 'c026d3', REZZA: '0d9488'
        };
        const snsPersonKey = n => {
            if (typeof n !== 'string') return null;
            const up = n.trim().replace(/\s+/g, ' ').toUpperCase();
            const nick = SNS_DISPLAY_NAMES[up] || up;
            if (SNS_AVATAR_BG[nick]) return nick;
            return Object.keys(SNS_AVATAR_BG).find(k => up.startsWith(k + ' ')) || null;
        };
        (function snsApplyAvatarColors(node) {
            if (Array.isArray(node)) return node.forEach(snsApplyAvatarColors);
            if (!node || typeof node !== 'object') return;
            if (typeof node.avatar === 'string') {
                const key = snsPersonKey(node.name || node.nama);
                if (key) {
                    const bg = SNS_AVATAR_BG[key];
                    node.avatar = /background=[0-9a-fA-F]{3,6}/.test(node.avatar)
                        ? node.avatar.replace(/background=[0-9a-fA-F]{3,6}/, 'background=' + bg)
                        : node.avatar + (node.avatar.includes('?') ? '&' : '?') + 'background=' + bg + '&color=fff&bold=true';
                }
            }
            Object.keys(node).forEach(k => { if (node[k] && typeof node[k] === 'object') snsApplyAvatarColors(node[k]); });
        })(itflowData);
        (function snsApplyDisplayNames(node) {
            if (Array.isArray(node)) return node.forEach(snsApplyDisplayNames);
            if (!node || typeof node !== 'object') return;
            Object.keys(node).forEach(k => {
                if (typeof node[k] === 'string') {
                    if (/name|nama|assignee|pic|owner|creator/i.test(k) && !/initial/i.test(k)) node[k] = snsShortName(node[k]);
                } else snsApplyDisplayNames(node[k]);
            });
        })(itflowData);
        const boards = itflowData.boards;
        let subProjects = itflowData.subProjects;
        let tasks = itflowData.tasks;
        const CATEGORY_CONFIG = {
            maintenance: {
                key: 'maintenance', shortLabel: 'Maint/Support', fullLabel: 'Maintenance / Support', icon: 'wrench', badgeClass: 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200/80 dark:border-amber-800/80', tiers: [
                    { value: 'low', label: 'Low', desc: 'Rutin / Santai', dotClass: 'bg-sky-500', pillClass: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-300/80 dark:border-slate-700' },
                    { value: 'high', label: 'High', desc: 'Penting', dotClass: 'bg-amber-500', pillClass: 'bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 border-amber-300/80 dark:border-amber-700' },
                    { value: 'critical', label: 'Critical', desc: 'Mendesak / Darurat', dotClass: 'bg-rose-600', pillClass: 'bg-rose-50 dark:bg-rose-950/80 text-rose-700 dark:text-rose-300 border-rose-300/80 dark:border-rose-700' }]
            },
            development: {
                key: 'development', shortLabel: 'Development', fullLabel: 'Development', icon: 'code-2', badgeClass: 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border-purple-200/80 dark:border-purple-800/80', tiers: [
                    { value: 'basic', label: 'Basic', desc: 'Minor UI / Tweak', dotClass: 'bg-slate-500', pillClass: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-300/80 dark:border-slate-700' },
                    { value: 'great', label: 'Great', desc: 'Fitur Standar / API', dotClass: 'bg-emerald-500', pillClass: 'bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-300 border-emerald-300/80 dark:border-emerald-700' },
                    { value: 'epic', label: 'Epic', desc: 'Modul Besar / Core', dotClass: 'bg-purple-600', pillClass: 'bg-purple-50 dark:bg-purple-950/80 text-purple-700 dark:text-purple-300 border-purple-300/80 dark:border-purple-700' }]
            }
        };
        let currentUserId = itflowData.userId;
        let currentRole = itflowData.role;
        let selectedBoardFilter = 'ALL', selectedSubProjectFilter = 'ALL';
        let expandedBoards = Object.fromEntries(Object.keys(boards).map(key => [key, false]));
        let selectedCategoryFilter = 'all', selectedPriorityFilter = 'all', selectedTimeFilter = 'all', sortOrder = 'desc';
        let selectedAssigneeFilter = null, onlyMyTasks = false;
        let activeTaskId = null, draftTask = null, hasUnsavedChanges = false, sortableInstances = [];
        {!! $prototypeScript !!}

        function showToast(message, type = 'info') {
            const titles = { success: 'Berhasil', error: 'Gagal', warning: 'Perhatian', info: 'Informasi' };
            const icon = Object.hasOwn(titles, type) ? type : 'info';
            const deleted = /\b(?:dihapus|hapus)\b/i.test(message);
            const trashIcon = '<svg class="sns-swal-symbol sns-swal-trash" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m3 0-.8 13H6.8L6 7m4 4v6m4-6v6"/></svg>';
            const successIcon = '<svg class="sns-swal-symbol" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.7 2.7L16 9.5"/></svg>';
            const spinner = '<svg class="sns-swal-spinner" viewBox="0 0 80 80" aria-hidden="true"><circle cx="40" cy="40" r="36" stroke-dasharray="85 142"/></svg>';

            return Swal.fire({
                icon: deleted ? 'error' : icon,
                iconHtml: deleted || icon === 'success' ? `<span class="sns-swal-icon-wrap">${spinner}${deleted ? trashIcon : successIcon}</span>` : undefined,
                titleText: titles[icon],
                text: message,
                timer: 3000,
                timerProgressBar: false,
                showConfirmButton: false,
                heightAuto: false,
                topLayer: true,
                customClass: { popup: 'sns-swal-popup', title: 'sns-swal-title', htmlContainer: 'sns-swal-message' },
                theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
            });
        }
    </script>
    <script src="{{ asset('itflow/board.js') }}?v={{ @filemtime(public_path('itflow/board.js')) ?: 1 }}" defer></script>
    <script
        src="{{ asset('itflow/project-planning.js') }}?v={{ @filemtime(public_path('itflow/project-planning.js')) ?: 1 }}"
        defer></script>
    <script src="{{ asset('itflow/milestones.js') }}?v={{ @filemtime(public_path('itflow/milestones.js')) ?: 1 }}"
        defer></script>
    <script src="{{ asset('itflow/uat.js') }}?v={{ @filemtime(public_path('itflow/uat.js')) ?: 1 }}" defer></script>
    @if ($user->canManageItflow())
        <script src="{{ asset('itflow/dashboard.js') }}" defer></script>
        <script
            src="{{ asset('itflow/management-reports.js') }}?v={{ @filemtime(public_path('itflow/management-reports.js')) ?: 1 }}"
            defer></script>
    @endif
    @if ($user->canManageItflow())
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const allBoards = document.getElementById('navAllBoardsBtn');
                allBoards?.insertAdjacentHTML('beforebegin', '<a id="navDashboardBtn" href="{{ $workspaceKey === 'finance' ? route('finance.atl.dashboard') : route('atl.dashboard') }}" class="sns-dashboard-link sns-dashboard-nav"><i data-lucide="chart-no-axes-combined" class="w-4 h-4"></i><span>Dashboard</span></a>');
                if (window.lucide) lucide.createIcons();
            });
        </script>
        <style>
            .sns-dashboard-link {
                display: flex;
                align-items: center;
                gap: 10px;
                width: 100%;
                padding: 9px 12px;
                margin-bottom: 6px;
                border-radius: 10px;
                color: var(--sns-sidebar-text);
                font-size: 12px;
                font-weight: 700;
            }

            .sns-dashboard-link:hover,
            .sns-dashboard-link:focus-visible {
                background: var(--sns-sidebar-hover);
                color: #2563eb;
            }

            body.dashboard-mode:not(.reports-mode) .sns-dashboard-nav {
                background: var(--sns-sidebar-active);
                color: #fff;
            }

            body.dashboard-mode #navAllBoardsBtn {
                background: transparent !important;
                background-image: none !important;
                color: var(--sns-sidebar-text) !important;
                box-shadow: none !important;
            }

            body.dashboard-mode #navAllBoardsBtn svg {
                color: var(--sns-sidebar-text) !important;
            }
        </style>
    @endif
    {{-- Override logo & brand name from prototype to IT SNSac --}}
    <script>
        (function patchBrand() {
            const SNS_LOGO = '{{ asset('itflow/sns-logo.png') }}';
            const SNS_NAME = @json($workspaceKey === 'finance' ? 'Finance SNSac' : 'IT SNSac');

            function applyBrand() {
                /* Replace every element that contains only the brand icon + "ITFlow" text.
                   The prototype renders two brand containers:
                   1. Login overlay — selector wraps a gradient box + span>IT<span>Flow</span>
                   2. Navbar top-left — same pattern but smaller                             */

                // Replace gradient icon boxes with the SNS logo image
                document.querySelectorAll(
                    '.from-brand-600.to-indigo-600, [class*="from-brand-600"][class*="to-indigo-600"]'
                ).forEach(el => {
                    // Only target the small square brand icon divs (not buttons / badges)
                    if (el.tagName === 'DIV' && (el.classList.contains('rounded-2xl') || el.classList.contains('rounded-xl'))) {
                        el.innerHTML = '';
                        el.style.cssText = 'background:none!important;box-shadow:none!important;padding:0;display:flex;align-items:center;justify-content:center;';
                        const img = document.createElement('img');
                        img.src = SNS_LOGO;
                        img.alt = SNS_NAME;
                        img.style.cssText = 'width:100%;height:100%;object-fit:contain;';
                        el.appendChild(img);
                    }
                });

                // Replace "IT<span>Flow</span>" text spans with "IT SNSac"
                document.querySelectorAll('span').forEach(el => {
                    if (el.textContent.trim() === 'ITFlow' && el.querySelector('span')) {
                        el.textContent = SNS_NAME;
                    }
                });

                // Also patch any loose text nodes that say ITFlow inside heading/p elements
                document.querySelectorAll('h1, h2, p, span, div').forEach(el => {
                    if (el.children.length === 0 && el.textContent.includes('ITFlow')) {
                        el.textContent = el.textContent.replace(/ITFlow/g, SNS_NAME);
                    }
                });

                // Update page title just in case prototype JS overwrites it
                document.title = document.title.replace(/ITFlow/gi, SNS_NAME);
            }

            // Run immediately after DOM is ready, then again after a tick (prototype may render async)
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => { applyBrand(); setTimeout(applyBrand, 300); });
            } else {
                applyBrand();
                setTimeout(applyBrand, 300);
            }
        })();
    </script>
    <script>
        /* SNS Fluent — interaksi: aura kursor, reveal highlight, kartu masuk bertahap, bump counter, fade tema */
        (function snsFluent() {
            const reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
            const root = document.documentElement;

            // 1) Aura + grid titik mengikuti kursor (di-throttle dengan rAF)
            let px = 0, py = 0, tick = false;
            if (!reduce) {
                document.addEventListener('pointermove', e => {
                    px = e.clientX; py = e.clientY;
                    if (tick) return;
                    tick = true;
                    requestAnimationFrame(() => {
                        root.style.setProperty('--px', px + 'px');
                        root.style.setProperty('--py', py + 'px');
                        tick = false;
                    });
                }, { passive: true });
            }

            // 2) Reveal highlight: posisi kursor relatif terhadap kartu / item sidebar
            const REVEAL = '.kanban-task-card, #navAllBoardsBtn, #sidebarProjectTree [onclick^="selectSidebarScope"], #appSidebar button[onclick="openNewBoardModal()"]';
            document.addEventListener('pointermove', e => {
                const el = e.target.closest && e.target.closest(REVEAL);
                if (!el) return;
                const r = el.getBoundingClientRect();
                el.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                el.style.setProperty('--my', (e.clientY - r.top) + 'px');
            }, { passive: true });

            // 3) Kartu baru muncul bertahap (kartu yang cuma dipindah/drag tidak ikut dianimasikan)
            const CARD = '.kanban-task-card';
            function collect(node, out) {
                if (node.nodeType !== 1) return;
                if (node.matches(CARD)) out.push(node);
                if (node.querySelectorAll) node.querySelectorAll(CARD).forEach(c => out.push(c));
            }
            function reveal(cards) {
                let i = 0;
                cards.forEach(card => {
                    if (card.dataset.snsSeen) return;
                    card.dataset.snsSeen = '1';
                    if (reduce) return;
                    card.style.setProperty('--i', Math.min(i++, 12));
                    card.classList.add('sns-in');
                    card.addEventListener('animationend', () => card.classList.remove('sns-in'), { once: true });
                });
            }
            const first = [];
            collect(document.body, first);
            reveal(first);

            // 4) Angka counter kolom "membal" saat berubah
            function bump(el) {
                const badge = el && el.closest && el.closest('[id^="count-"]');
                if (!badge) return;
                const v = badge.textContent.trim();
                if (badge.dataset.v === undefined) { badge.dataset.v = v; return; }
                if (badge.dataset.v === v) return;
                badge.dataset.v = v;
                if (reduce) return;
                badge.classList.remove('sns-bump');
                void badge.offsetWidth;
                badge.classList.add('sns-bump');
            }
            document.querySelectorAll('[id^="count-"]').forEach(b => b.dataset.v = b.textContent.trim());

            new MutationObserver(list => {
                const added = [];
                list.forEach(m => {
                    m.addedNodes.forEach(n => collect(n, added));
                    bump(m.target.nodeType === 1 ? m.target : m.target.parentElement);
                });
                if (added.length) reveal(added);
            }).observe(document.body, { childList: true, subtree: true, characterData: true });

        })();
    </script>
    <script>
        /* SNS Chrome — bayangan header saat scroll + kartu jam WIB di dasar sidebar */
        (function snsChrome() {
            const root = document.documentElement;

            // Header menebalkan bayangan ketika ada area yang di-scroll
            const scrolled = new Set();
            document.addEventListener('scroll', e => {
                const t = e.target === document ? document.scrollingElement : e.target;
                if (!t) return;
                ((t.scrollTop || 0) > 4) ? scrolled.add(t) : scrolled.delete(t);
                root.classList.toggle('sns-scrolled', scrolled.size > 0);
            }, { capture: true, passive: true });

            // Kartu status + jam: hanya dipasang kalau sidebar berupa kolom flex
            function mountFooter() {
                const side = document.getElementById('appSidebar');
                if (!side || side.querySelector('.sns-side-foot')) return;
                const foot = document.createElement('div');
                foot.className = 'sns-side-foot';
                foot.innerHTML = '<span class="sns-dot" aria-hidden="true"></span><div class="sns-clock-copy"><b data-sns-time>--.--</b><span data-sns-date></span></div><button id="sidebarToggleBtn" type="button" class="sidebar-collapse-button" onclick="toggleWorkspaceSidebar()" title="Tutup sidebar" aria-label="Tutup sidebar" aria-expanded="true"><i data-lucide="panel-left-close" class="w-4 h-4"></i></button>';
                side.appendChild(foot);
                if (window.lucide) lucide.createIcons();

                const t = foot.querySelector('[data-sns-time]'), d = foot.querySelector('[data-sns-date]');
                const fT = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Jakarta' });
                const fD = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' });
                const tick = () => { const n = new Date(); t.textContent = fT.format(n).replace(':', '.') + ' WIB'; d.textContent = fD.format(n); };
                tick();
                setInterval(tick, 10000);
            }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mountFooter);
            else mountFooter();
        })();
    </script>
    <script>
        /* SNS MOVE — Rekap Excel → baris 1 toolbar; Progres/Critical → header (sebelah judul board).
           Elemen sama (id tetap), jadi logika role & render JS prototype tidak berubah.
           Badge role tetap di header. */
        (function snsMoveToToolbar() {
            function move() {
                const rekap = document.getElementById('btnExportExcel');
                const progress = document.getElementById('boardProgressSummary');
                const row1 = document.getElementById('searchInput')?.parentElement?.parentElement;
                const headLeft = document.getElementById('activeScopeTitle')?.closest('header')?.firstElementChild;
                if (!rekap || !progress || !row1 || !headLeft) return false;
                if (rekap.dataset.snsMoved) return true;
                row1.appendChild(rekap);
                headLeft.appendChild(progress);
                rekap.dataset.snsMoved = '1';
                return true;
            }
            if (!move()) document.addEventListener('DOMContentLoaded', move);
        })();
    </script>
    <script>
        /* SNS EXPORT — blok Custom tanggal dipindah ke atas "Cakupan Project / Board",
           dan state terpilih kartu periode diberi aria-pressed untuk styling. */
        (function snsExportModalLayout() {
            function place() {
                const modal = document.getElementById('exportModal');
                const wrap = document.getElementById('exportCustomWrap');
                const preset = modal && modal.querySelector('.exp-period-btn:not(#exportCustomPeriod)');
                if (!modal || !wrap || !preset) return false;
                if (wrap.dataset.placed) return true;
                const walker = document.createTreeWalker(modal, NodeFilter.SHOW_TEXT);
                let label = null;
                while (walker.nextNode()) {
                    if (/cakupan\s+project/i.test(walker.currentNode.nodeValue)) { label = walker.currentNode.parentElement; break; }
                }
                if (!label) return false;
                let sec = label;
                while (sec.parentElement && !sec.parentElement.contains(preset)) sec = sec.parentElement;
                if (!sec.parentElement || sec === wrap) return false;
                sec.parentElement.insertBefore(wrap, sec);
                wrap.dataset.placed = '1';
                return true;
            }
            function syncSelected(key) {
                document.querySelectorAll('#exportModal .exp-period-btn').forEach(b => {
                    b.setAttribute('aria-pressed', String(!!key && b.dataset.expPeriod === String(key)));
                });
                const d = document.getElementById('exportCustomDates');
                if (d && key) d.hidden = String(key) !== 'custom';
            }
            function wrapSelect() {
                const orig = window.selectExportPeriod;
                if (typeof orig !== 'function' || orig.__snsWrapped) return;
                const fn = function (key) { const r = orig.apply(this, arguments); syncSelected(key); return r; };
                fn.__snsWrapped = true;
                window.selectExportPeriod = fn;
            }
            function init() { place(); wrapSelect(); }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
            else init();
        })();
    </script>
</body>

</html>
