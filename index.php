<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Main admin UI page for local_coursegenerator.
 *
 * @package    local_coursegenerator
 * @copyright  2026 Massimo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/manager.php');

require_login();
$context = context_system::instance();
require_capability('local/coursegenerator:manage', $context);

$PAGE->set_url(new moodle_url('/local/coursegenerator/index.php'));
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('pluginname', 'local_coursegenerator'));
$PAGE->set_heading(get_string('pluginname', 'local_coursegenerator'));

$repopath = get_config('local_coursegenerator', 'repopath');
if (empty($repopath)) {
    $repopath = '/var/moodledata/repository/amcr';
}

$repoid = local_coursegenerator_manager::find_repository_id($repopath);
$rootdirs = local_coursegenerator_manager::list_directory($repopath, '');
$categories = $DB->get_records_menu('course_categories', null, 'name ASC', 'id, name');
$defaultcategory = (int)get_config('local_coursegenerator', 'category');
if (empty($defaultcategory) || !isset($categories[$defaultcategory])) {
    $defaultcategory = (int)array_key_first($categories);
}

$formats = core_component::get_plugin_list('format');
$defaultformat = isset($formats['focusjourney']) ? 'focusjourney' : 'topics';

$notification = '';
if (data_submitted() && confirm_sesskey()) {
    $coursename = trim(required_param('coursename', PARAM_TEXT));
    $shortname = trim(optional_param('shortname', '', PARAM_TEXT));
    $categoryid = optional_param('categoryid', $defaultcategory, PARAM_INT);
    $courseformat = optional_param('courseformat', $defaultformat, PARAM_ALPHANUMEXT);
    $planjson = optional_param('plan_json', '', PARAM_RAW);

    $subjectsplan = json_decode($planjson, true);

    if ($coursename === '' || !is_array($subjectsplan) || empty($subjectsplan)) {
        $notification = $OUTPUT->notification('Inserisci il nome del corso e aggiungi almeno una cartella dall\'albero del repository.', 'notifyproblem');
    } else {
        $jobid = local_coursegenerator_manager::queue_generation_job(
            $coursename,
            $shortname,
            $categoryid,
            $courseformat,
            $subjectsplan,
            $repopath
        );
        redirect(new moodle_url('/local/coursegenerator/index.php', ['queued' => $jobid]));
    }
}

$queuedid = optional_param('queued', 0, PARAM_INT);
if ($queuedid > 0) {
    $queuedjob = local_coursegenerator_manager::get_job($queuedid);
    $queuedlabel = $queuedjob ? ' "' . s($queuedjob->coursename) . '"' : '';
    $notification = $OUTPUT->notification(
        "Il corso{$queuedlabel} sta per essere costruito in background (Job #{$queuedid}). Puoi creare un altro corso, chiudere questa pagina o seguire l'avanzamento qui sotto senza rischi di timeout.",
        'notifysuccess'
    );
}

$recentjobs = local_coursegenerator_manager::get_recent_jobs(10);

echo $OUTPUT->header();
echo $notification;

$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_coursegenerator']);
$repostatus = $repoid !== null
    ? '<span class="badge badge-success bg-success text-white ml-2">Repository Moodle collegato (ID ' . $repoid . ') — file linkati attivi</span>'
    : '<span class="badge badge-warning bg-warning text-dark ml-2">Repository Moodle non associato — i file verranno copiati</span>';

echo '<div class="alert alert-light border d-flex justify-content-between align-items-center mb-3">';
echo '<div><strong>Repository:</strong> <code>' . s($repopath) . '</code> ' . $repostatus . '</div>';
echo '<a href="' . $settingsurl->out() . '" class="btn btn-sm btn-outline-secondary">Impostazioni</a>';
echo '</div>';

?>
<style>
.cg-tree, .cg-tree ul { list-style: none; padding-left: 18px; margin: 0; }
.cg-tree { padding-left: 4px; }
.cg-node-row { display: flex; align-items: center; gap: 8px; padding: 4px 6px; border-radius: 4px; }
.cg-node-row:hover { background: #f4f6f9; }
.cg-toggle { width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; border: 1px solid #d0d7de; border-radius: 4px; background: #fff; font-size: 11px; user-select: none; }
.cg-toggle.empty { visibility: hidden; }
.cg-folder-name { cursor: pointer; font-weight: 500; flex: 1; }
.cg-sel-card { border: 1px solid #cfd8e3; border-radius: 6px; margin-bottom: 10px; background: #fff; }
.cg-sel-header { background: #f0f4f8; padding: 8px 12px; display: flex; align-items: center; gap: 8px; border-bottom: 1px solid #dce3ec; }
.cg-mod-card { border: 1px solid #e3e8ee; border-radius: 5px; margin: 8px 12px; background: #fafbfd; }
.cg-mod-header { padding: 6px 10px; display: flex; align-items: center; gap: 8px; }
.cg-act-list { padding: 6px 14px 10px 30px; border-top: 1px solid #eceff3; background: #fff; }
.cg-act-row { display: flex; align-items: center; gap: 8px; margin-bottom: 5px; }
.cg-badge { font-size: 11px; padding: 2px 6px; border-radius: 4px; min-width: 110px; text-align: center; }
.cg-badge-video { background: #e3f2fd; color: #0d47a1; }
.cg-badge-dispensa, .cg-badge-slides, .cg-badge-pdf { background: #fff3e0; color: #e65100; }
.cg-badge-h5p { background: #e8f5e9; color: #1b5e20; }
.cg-progress-wrap { height: 10px; background: #e9ecef; border-radius: 5px; overflow: hidden; margin-top: 4px; }
.cg-progress-bar { height: 100%; background: #0d6efd; transition: width 0.3s ease; }
</style>

<!-- Stato Job in Background -->
<div class="card mb-3 shadow-sm" id="cg-jobs-card" <?php echo empty($recentjobs) ? 'style="display:none;"' : ''; ?>>
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="card-title mb-0">Attività di Generazione in Background</h4>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="cg-refresh-jobs">Aggiorna stato</button>
        </div>
        <div id="cg-jobs-list"></div>
    </div>
</div>

<form method="post" id="cg-form">
    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
    <input type="hidden" name="plan_json" id="cg-plan-json" value="">

    <!-- 1. Dati del Corso -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body">
            <h4 class="card-title mb-3">1. Impostazioni Corso</h4>
            <div class="row">
                <div class="col-md-5 mb-2">
                    <label class="font-weight-bold" for="cg-coursename">Nome del corso *</label>
                    <input type="text" id="cg-coursename" name="coursename" class="form-control" placeholder="es. ITT Informatica - 1° Anno" required>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="font-weight-bold" for="cg-shortname">Nome breve (opzionale)</label>
                    <input type="text" id="cg-shortname" name="shortname" class="form-control" placeholder="es. inf1">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="font-weight-bold" for="cg-categoryid">Categoria</label>
                    <select id="cg-categoryid" name="categoryid" class="form-control">
                        <?php foreach ($categories as $cid => $cname): ?>
                            <option value="<?php echo (int)$cid; ?>" <?php echo ((int)$cid === $defaultcategory) ? 'selected' : ''; ?>>
                                <?php echo s($cname); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="font-weight-bold" for="cg-format">Formato</label>
                    <select id="cg-format" name="courseformat" class="form-control">
                        <?php foreach (array_keys($formats) as $fmt): ?>
                            <?php if (in_array($fmt, ['focusjourney', 'topics', 'weeks'])): ?>
                                <option value="<?php echo s($fmt); ?>" <?php echo ($fmt === $defaultformat) ? 'selected' : ''; ?>>
                                    <?php echo s($fmt); ?>
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Elementi Selezionati (espandibili ed editabili) -->
    <div class="card mb-3 shadow-sm border-primary">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h4 class="card-title text-primary mb-0">2. Elementi Selezionati</h4>
                <span class="badge badge-primary bg-primary text-white" id="cg-selected-summary">0 materie</span>
            </div>
            <p class="text-muted small mb-2">Seleziona le cartelle dall'albero qui sotto. I titoli della materia e dei singoli moduli (<strong>Modulo 1</strong>, <strong>Modulo 2</strong>, ecc.) sono subito modificabili per aggiungere l'argomento desiderato; clicca <strong>▶</strong> su un modulo per gestire le singole attività.</p>
            <div id="cg-selected-container" class="p-2 border rounded bg-light" style="min-height: 80px;">
                <div class="text-muted text-center py-3" id="cg-empty-msg">Nessuna cartella selezionata. Espandi e seleziona le cartelle dal repository qui sotto.</div>
            </div>
        </div>
    </div>

    <!-- 3. Albero del Repository (parte chiuso con sole cartelle principali) -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h4 class="card-title mb-2">3. Sfoglia Repository (Albero Cartelle)</h4>
            <p class="text-muted small mb-2">Clicca su <strong>▶</strong> o sul nome di una cartella per espanderla; clicca su <strong>+ Seleziona</strong> per aggiungerla al corso sopra.</p>
            <div class="border rounded p-2 bg-white" style="max-height: 420px; overflow-y: auto;">
                <?php if (empty($rootdirs)): ?>
                    <div class="alert alert-warning mb-0">Nessuna cartella trovata in <code><?php echo s($repopath); ?></code></div>
                <?php else: ?>
                    <ul class="cg-tree" id="cg-repo-tree">
                        <?php foreach ($rootdirs as $dir): ?>
                            <li data-relpath="<?php echo s($dir['relpath']); ?>" data-loaded="0">
                                <div class="cg-node-row">
                                    <span class="cg-toggle <?php echo $dir['has_children'] ? '' : 'empty'; ?>" data-action="toggle">▶</span>
                                    <span class="cg-folder-name" data-action="toggle">📁 <?php echo s($dir['name']); ?></span>
                                    <button type="button" class="btn btn-sm btn-outline-primary cg-add-btn" data-relpath="<?php echo s($dir['relpath']); ?>">+ Seleziona</button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="text-center mb-5">
        <button type="submit" class="btn btn-primary btn-lg px-5" id="cg-submit-btn">Avvia Generazione in Background</button>
    </div>
</form>

<script>
(function() {
    const ajaxUrl = <?php echo json_encode((new moodle_url('/local/coursegenerator/ajax.php'))->out(false)); ?>;
    const sesskey = <?php echo json_encode(sesskey()); ?>;
    const selectedPlan = [];

    const treeEl = document.getElementById('cg-repo-tree');
    const selectedContainer = document.getElementById('cg-selected-container');
    const summaryBadge = document.getElementById('cg-selected-summary');
    const formEl = document.getElementById('cg-form');
    const planInput = document.getElementById('cg-plan-json');
    const jobsCard = document.getElementById('cg-jobs-card');
    const jobsList = document.getElementById('cg-jobs-list');
    const refreshJobsBtn = document.getElementById('cg-refresh-jobs');
    let pollTimer = null;

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function fetchJson(params) {
        const body = new URLSearchParams(Object.assign({ sesskey: sesskey }, params));
        const res = await fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: body.toString()
        });
        return await res.json();
    }

    function renderJobs(jobs) {
        if (!jobs || jobs.length === 0) {
            jobsCard.style.display = 'none';
            return;
        }
        jobsCard.style.display = '';
        let hasActive = false;
        let html = '<div class="list-group">';
        jobs.forEach(function(j) {
            if (j.status === 'pending' || j.status === 'running') {
                hasActive = true;
            }
            let badgeClass = 'badge-secondary bg-secondary text-white';
            let statusLabel = 'In coda';
            if (j.status === 'running') {
                badgeClass = 'badge-primary bg-primary text-white';
                statusLabel = 'In esecuzione (' + j.processed_items + '/' + j.total_items + ')';
            } else if (j.status === 'completed') {
                badgeClass = 'badge-success bg-success text-white';
                statusLabel = 'Completato';
            } else if (j.status === 'failed') {
                badgeClass = 'badge-danger bg-danger text-white';
                statusLabel = 'Errore';
            }

            html += '<div class="list-group-item">';
            html += '<div class="d-flex justify-content-between align-items-center">';
            html += '<div><strong>#' + j.id + ' ' + escHtml(j.coursename) + '</strong> <small class="text-muted">(' + escHtml(j.timecreated) + ')</small></div>';
            html += '<div><span class="badge ' + badgeClass + '">' + escHtml(statusLabel) + '</span>';
            if (j.status === 'completed' && j.courseurl) {
                html += ' <a href="' + escHtml(j.courseurl) + '" target="_blank" class="btn btn-sm btn-success ml-2">Apri corso</a>';
                html += ' <a href="' + escHtml(j.backupurl) + '" target="_blank" class="btn btn-sm btn-outline-primary ml-1">Esporta .mbz</a>';
            }
            html += '</div></div>';
            if (j.status === 'pending' || j.status === 'running') {
                html += '<div class="cg-progress-wrap"><div class="cg-progress-bar" style="width:' + j.percent + '%"></div></div>';
            }
            if (j.progress_message) {
                html += '<div class="small text-muted mt-1">' + escHtml(j.progress_message) + '</div>';
            }
            if (j.status === 'failed' && j.error_message) {
                html += '<div class="small text-danger mt-1">' + escHtml(j.error_message) + '</div>';
            }
            html += '</div>';
        });
        html += '</div>';
        jobsList.innerHTML = html;

        if (hasActive && !pollTimer) {
            pollTimer = setInterval(loadJobs, 3000);
        } else if (!hasActive && pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    async function loadJobs() {
        try {
            const resp = await fetchJson({ action: 'jobs' });
            if (resp.ok) {
                renderJobs(resp.jobs);
            }
        } catch (e) {}
    }

    if (refreshJobsBtn) {
        refreshJobsBtn.addEventListener('click', loadJobs);
    }
    loadJobs();

    if (treeEl) {
        treeEl.addEventListener('click', async function(e) {
            const addBtn = e.target.closest('.cg-add-btn');
            if (addBtn) {
                const relpath = addBtn.getAttribute('data-relpath');
                addBtn.disabled = true;
                addBtn.textContent = 'Caricamento...';
                try {
                    const resp = await fetchJson({ action: 'inspect', path: relpath });
                    if (resp.ok && resp.data) {
                        addInspectedFolder(resp.data);
                        addBtn.textContent = 'Aggiunto ✓';
                        addBtn.classList.remove('btn-outline-primary');
                        addBtn.classList.add('btn-success');
                    } else {
                        alert(resp.error || 'Impossibile leggere la cartella');
                        addBtn.textContent = '+ Seleziona';
                    }
                } catch (err) {
                    alert('Errore di rete');
                    addBtn.textContent = '+ Seleziona';
                }
                addBtn.disabled = false;
                return;
            }

            const toggleTarget = e.target.closest('[data-action="toggle"]');
            if (toggleTarget) {
                const li = toggleTarget.closest('li');
                const toggleBtn = li.querySelector(':scope > .cg-node-row > .cg-toggle');
                if (!toggleBtn || toggleBtn.classList.contains('empty')) {
                    return;
                }
                const relpath = li.getAttribute('data-relpath');
                let subUl = li.querySelector(':scope > ul');

                if (li.getAttribute('data-loaded') === '0') {
                    toggleBtn.textContent = '…';
                    const resp = await fetchJson({ action: 'listdir', path: relpath });
                    if (resp.ok) {
                        subUl = document.createElement('ul');
                        resp.dirs.forEach(function(d) {
                            const childLi = document.createElement('li');
                            childLi.setAttribute('data-relpath', d.relpath);
                            childLi.setAttribute('data-loaded', '0');
                            childLi.innerHTML =
                                '<div class="cg-node-row">' +
                                    '<span class="cg-toggle ' + (d.has_children ? '' : 'empty') + '" data-action="toggle">▶</span>' +
                                    '<span class="cg-folder-name" data-action="toggle">📁 ' + escHtml(d.name) + '</span>' +
                                    '<button type="button" class="btn btn-sm btn-outline-primary cg-add-btn" data-relpath="' + escHtml(d.relpath) + '">+ Seleziona</button>' +
                                '</div>';
                            subUl.appendChild(childLi);
                        });
                        li.appendChild(subUl);
                        li.setAttribute('data-loaded', '1');
                        toggleBtn.textContent = '▼';
                    } else {
                        toggleBtn.textContent = '▶';
                    }
                } else if (subUl) {
                    const isHidden = subUl.style.display === 'none';
                    subUl.style.display = isHidden ? '' : 'none';
                    toggleBtn.textContent = isHidden ? '▼' : '▶';
                }
            }
        });
    }

    function addInspectedFolder(data) {
        if (!data.modules || data.modules.length === 0) {
            alert('Nessun modulo o file valido trovato in: ' + data.relpath);
            return;
        }
        const subjectItem = {
            uid: Date.now() + '_' + Math.random().toString(36).slice(2, 7),
            title: data.subject_name,
            relpath: data.relpath,
            expanded: true,
            modules: data.modules.map(function(m) {
                return {
                    title: m.title,
                    enabled: true,
                    expanded: false,
                    activities: m.activities.map(function(a) {
                        return {
                            type: a.type,
                            name: a.name,
                            filename: a.filename,
                            relpath: a.relpath,
                            enabled: true
                        };
                    })
                };
            })
        };
        selectedPlan.push(subjectItem);
        renderSelectedPlan();
    }

    function renderSelectedPlan() {
        summaryBadge.textContent = selectedPlan.length + (selectedPlan.length === 1 ? ' materia' : ' materie');

        if (selectedPlan.length === 0) {
            selectedContainer.innerHTML = '<div class="text-muted text-center py-3">Nessuna cartella selezionata. Espandi e seleziona le cartelle dal repository qui sotto.</div>';
            return;
        }

        selectedContainer.innerHTML = '';
        selectedPlan.forEach(function(subj, sIdx) {
            const card = document.createElement('div');
            card.className = 'cg-sel-card';

            const header = document.createElement('div');
            header.className = 'cg-sel-header';

            const expBtn = document.createElement('button');
            expBtn.type = 'button';
            expBtn.className = 'btn btn-sm btn-outline-secondary';
            expBtn.textContent = subj.expanded ? '▼' : '▶';
            expBtn.title = 'Espandi / Comprimi';
            expBtn.onclick = function() {
                subj.expanded = !subj.expanded;
                renderSelectedPlan();
            };

            const titleInput = document.createElement('input');
            titleInput.type = 'text';
            titleInput.className = 'form-control form-control-sm font-weight-bold';
            titleInput.value = subj.title;
            titleInput.style.maxWidth = '360px';
            titleInput.oninput = function() { subj.title = this.value; };

            const pathTag = document.createElement('small');
            pathTag.className = 'text-muted flex-grow-1';
            pathTag.textContent = subj.relpath + ' (' + subj.modules.length + ' moduli)';

            const upBtn = document.createElement('button');
            upBtn.type = 'button';
            upBtn.className = 'btn btn-sm btn-light border';
            upBtn.textContent = '↑';
            upBtn.disabled = (sIdx === 0);
            upBtn.onclick = function() {
                const tmp = selectedPlan[sIdx - 1];
                selectedPlan[sIdx - 1] = selectedPlan[sIdx];
                selectedPlan[sIdx] = tmp;
                renderSelectedPlan();
            };

            const downBtn = document.createElement('button');
            downBtn.type = 'button';
            downBtn.className = 'btn btn-sm btn-light border';
            downBtn.textContent = '↓';
            downBtn.disabled = (sIdx === selectedPlan.length - 1);
            downBtn.onclick = function() {
                const tmp = selectedPlan[sIdx + 1];
                selectedPlan[sIdx + 1] = selectedPlan[sIdx];
                selectedPlan[sIdx] = tmp;
                renderSelectedPlan();
            };

            const remBtn = document.createElement('button');
            remBtn.type = 'button';
            remBtn.className = 'btn btn-sm btn-outline-danger';
            remBtn.textContent = '✕';
            remBtn.title = 'Rimuovi';
            remBtn.onclick = function() {
                selectedPlan.splice(sIdx, 1);
                renderSelectedPlan();
            };

            header.appendChild(expBtn);
            header.appendChild(titleInput);
            header.appendChild(pathTag);
            header.appendChild(upBtn);
            header.appendChild(downBtn);
            header.appendChild(remBtn);
            card.appendChild(header);

            if (subj.expanded) {
                const body = document.createElement('div');
                body.className = 'py-1';
                subj.modules.forEach(function(mod) {
                    const modCard = document.createElement('div');
                    modCard.className = 'cg-mod-card';

                    const modHeader = document.createElement('div');
                    modHeader.className = 'cg-mod-header';

                    const modExp = document.createElement('button');
                    modExp.type = 'button';
                    modExp.className = 'btn btn-sm btn-light border';
                    modExp.style.padding = '1px 6px';
                    modExp.textContent = mod.expanded ? '▼' : '▶';
                    modExp.onclick = function() {
                        mod.expanded = !mod.expanded;
                        renderSelectedPlan();
                    };

                    const modChk = document.createElement('input');
                    modChk.type = 'checkbox';
                    modChk.checked = mod.enabled;
                    modChk.onchange = function() { mod.enabled = this.checked; };

                    const modLabel = document.createElement('small');
                    modLabel.className = 'text-muted text-nowrap font-weight-bold';
                    modLabel.textContent = 'Titolo modulo:';

                    const modInput = document.createElement('input');
                    modInput.type = 'text';
                    modInput.className = 'form-control form-control-sm font-weight-bold';
                    modInput.placeholder = 'es. Modulo 1 - Titolo argomento';
                    modInput.title = 'Modifica manualmente il titolo del modulo';
                    modInput.value = mod.title;
                    modInput.oninput = function() { mod.title = this.value; };

                    const actCount = document.createElement('small');
                    actCount.className = 'text-muted text-nowrap';
                    actCount.textContent = mod.activities.length + ' attività';

                    modHeader.appendChild(modExp);
                    modHeader.appendChild(modChk);
                    modHeader.appendChild(modLabel);
                    modHeader.appendChild(modInput);
                    modHeader.appendChild(actCount);
                    modCard.appendChild(modHeader);

                    if (mod.expanded) {
                        const actList = document.createElement('div');
                        actList.className = 'cg-act-list';
                        mod.activities.forEach(function(act) {
                            const row = document.createElement('div');
                            row.className = 'cg-act-row';

                            const actChk = document.createElement('input');
                            actChk.type = 'checkbox';
                            actChk.checked = act.enabled;
                            actChk.onchange = function() { act.enabled = this.checked; };

                            const badge = document.createElement('span');
                            badge.className = 'cg-badge cg-badge-' + act.type;
                            if (act.type === 'video') badge.textContent = 'Video (linkato)';
                            else if (act.type === 'h5p') badge.textContent = 'H5P (70% incorp.)';
                            else badge.textContent = 'PDF (linkato)';

                            const actInput = document.createElement('input');
                            actInput.type = 'text';
                            actInput.className = 'form-control form-control-sm';
                            actInput.value = act.name;
                            actInput.oninput = function() { act.name = this.value; };

                            row.appendChild(actChk);
                            row.appendChild(badge);
                            row.appendChild(actInput);
                            actList.appendChild(row);
                        });
                        modCard.appendChild(actList);
                    }

                    body.appendChild(modCard);
                });
                card.appendChild(body);
            }

            selectedContainer.appendChild(card);
        });
    }

    formEl.addEventListener('submit', function(e) {
        if (selectedPlan.length === 0) {
            e.preventDefault();
            alert('Seleziona almeno una cartella dall\'albero del repository prima di generare il corso.');
            return;
        }
        planInput.value = JSON.stringify(selectedPlan);
    });
})();
</script>
<?php

echo $OUTPUT->footer();
