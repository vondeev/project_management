<section id="managementReportsView" class="mr-view" hidden aria-labelledby="mrTitle">
    <header class="mr-header">
        <div><span class="mr-eyebrow">MANAGEMENT INTELLIGENCE</span><h1 id="mrTitle">Management Reports</h1><p>Delivery, project health, and acceptance in one accountable view.</p></div>
        <div class="mr-actions"><button type="button" id="mrSnapshots">Saved snapshots</button><button type="button" id="mrSave" disabled>Save snapshot</button><button type="button" id="mrExport" class="mr-primary" disabled>Export XLSX</button></div>
    </header>
    <form id="mrFilters" class="mr-panel mr-filters" aria-label="Report filters">
        <label>Reporting period<select name="period" id="mrPeriod"><option value="this_month">This month</option></select></label>
        <label>From<input type="date" name="start_date" id="mrStart"></label>
        <label>Through<input type="date" name="end_date" id="mrEnd"></label>
        <label>Project<select name="project_id" id="mrProject"><option value="">All projects</option></select></label>
        <label>Sub-project<select name="sub_project_id" id="mrSubproject"><option value="">All sub-projects</option></select></label>
        <label class="mr-pic-filter">PIC<select name="pic_ids" id="mrPics" multiple size="2" aria-describedby="mrPicHint"></select><small id="mrPicHint">No selection = all PICs. Ctrl/Cmd selects multiple.</small></label>
        <button type="submit" class="mr-primary" id="mrApply">Apply filters</button>
    </form>
    <div class="mr-context"><span id="mrContext">Select a reporting period to begin.</span><button type="button" id="mrLive" hidden>Return to live report</button></div>
    <div id="mrStatus" class="mr-status" role="status" aria-live="polite"></div>
    <div id="mrContent" hidden>
        <div id="mrQuality" class="mr-quality"></div>
        <div id="mrCards" class="mr-cards" aria-label="Six key performance indicators"></div>
        <div id="mrTabs" class="mr-tabs" role="tablist" aria-label="Report sections">
            <button type="button" role="tab" id="mrTab-overview" aria-controls="mrSection" aria-selected="true" data-section="overview">KPI Overview</button>
            <button type="button" role="tab" id="mrTab-tasks" aria-controls="mrSection" aria-selected="false" tabindex="-1" data-section="tasks">Task Performance</button>
            <button type="button" role="tab" id="mrTab-projects" aria-controls="mrSection" aria-selected="false" tabindex="-1" data-section="projects">Project Performance</button>
            <button type="button" role="tab" id="mrTab-milestones" aria-controls="mrSection" aria-selected="false" tabindex="-1" data-section="milestones">Milestone</button>
            <button type="button" role="tab" id="mrTab-uat" aria-controls="mrSection" aria-selected="false" tabindex="-1" data-section="uat">UAT / Trial</button>
            <button type="button" role="tab" id="mrTab-pics" aria-controls="mrSection" aria-selected="false" tabindex="-1" data-section="pics">PIC</button>
        </div>
        <div id="mrSection" role="tabpanel" aria-labelledby="mrTab-overview" tabindex="0"></div>
        <footer id="mrFootnote" class="mr-footnote"></footer>
    </div>
    <div id="mrModal" class="mr-modal" hidden>
        <div class="mr-dialog" role="dialog" aria-modal="true" aria-labelledby="mrModalTitle" tabindex="-1">
            <header><div><span class="mr-eyebrow">REPORT DETAIL</span><h2 id="mrModalTitle">Details</h2></div><button type="button" id="mrModalClose" aria-label="Close report details">Close</button></header>
            <p id="mrModalContext" class="mr-muted"></p><div id="mrModalBody"></div>
        </div>
    </div>
</section>
