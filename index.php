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
 * @copyright  2026 maxdp79-sys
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

$formats = local_coursegenerator_manager::get_available_course_formats();
$configuredfmt = (string)get_config('local_coursegenerator', 'defaultformat');
$defaultformat = 'topics';
foreach ($formats as $fmtitem) {
    if ($fmtitem['name'] === $configuredfmt) {
        $defaultformat = $configuredfmt;
        break;
    }
}

$availablemods = local_coursegenerator_manager::get_available_activity_types();
$existingcourses = local_coursegenerator_manager::get_existing_courses();
$saveddraft = local_coursegenerator_manager::load_user_draft((int)$USER->id, $repopath);

$notification = '';
if (data_submitted() && confirm_sesskey()) {
    $actionmode = optional_param('actionmode', 'create', PARAM_ALPHA);
    $coursename = trim(optional_param('coursename', '', PARAM_TEXT));
    $shortname = trim(optional_param('shortname', '', PARAM_TEXT));
    $categoryid = optional_param('categoryid', $defaultcategory, PARAM_INT);
    $courseformat = optional_param('courseformat', $defaultformat, PARAM_ALPHANUMEXT);
    $targetcourseid = optional_param('targetcourseid', 0, PARAM_INT);
    $planjson = optional_param('plan_json', '', PARAM_RAW);

    $subjectsplan = json_decode($planjson, true);

    if (!is_array($subjectsplan) || empty($subjectsplan)) {
        $notification = $OUTPUT->notification('Aggiungi almeno una cartella o modulo prima di avviare l\'operazione.', 'notifyproblem');
    } else if ($actionmode === 'update') {
        if ($targetcourseid <= 0 || !isset($existingcourses[$targetcourseid])) {
            $notification = $OUTPUT->notification('Seleziona un corso esistente valido da aggiornare.', 'notifyproblem');
        } else {
            $targetlabel = $existingcourses[$targetcourseid]->fullname;
            $jobid = local_coursegenerator_manager::queue_generation_job(
                'update',
                $targetlabel,
                '',
                0,
                '',
                $subjectsplan,
                $repopath,
                $targetcourseid
            );
            redirect(new moodle_url('/local/coursegenerator/index.php', ['queued' => $jobid]));
        }
    } else {
        if ($coursename === '') {
            $notification = $OUTPUT->notification('Inserisci il nome del corso.', 'notifyproblem');
        } else {
            $jobid = local_coursegenerator_manager::queue_generation_job(
                'create',
                $coursename,
                $shortname,
                $categoryid,
                $courseformat,
                $subjectsplan,
                $repopath,
                0
            );
            redirect(new moodle_url('/local/coursegenerator/index.php', ['queued' => $jobid]));
        }
    }
}

$queuedid = optional_param('queued', 0, PARAM_INT);
if ($queuedid > 0) {
    $queuedjob = local_coursegenerator_manager::get_job($queuedid);
    $queuedlabel = $queuedjob ? ' "' . s($queuedjob->coursename) . '"' : '';
    $verb = ($queuedjob && ($queuedjob->actionmode ?? 'create') === 'update') ? 'aggiornato' : 'costruito';
    $notification = $OUTPUT->notification(
        "Il corso{$queuedlabel} sta per essere {$verb} in background (Job #{$queuedid}). Puoi chiudere questa pagina o seguire l'avanzamento qui sotto senza rischi di timeout.",
        'notifysuccess'
    );
}

$recentjobs = local_coursegenerator_manager::get_recent_jobs(10);

echo $OUTPUT->header();
echo $notification;

$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_coursegenerator']);
$repostatus = $repoid !== null
    ? '<span class="badge badge-success bg-success text-white ml-2">Repository Moodle collegato (ID ' . $repoid . ') — link file attivi</span>'
    : '<span class="badge badge-warning bg-warning text-dark ml-2">Repository Moodle non associato — i file verranno copiati</span>';

echo '<div class="alert alert-light border d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">';
echo '<div><strong>Repository:</strong> <code>' . s($repopath) . '</code> ' . $repostatus . '</div>';
echo '<div class="d-flex gap-2">';
echo '<button type="button" class="btn btn-sm btn-outline-info mr-2" id="cg-save-draft-btn">Salva stato parziale</button>';
echo '<a href="' . $settingsurl->out() . '" class="btn btn-sm btn-outline-secondary">Impostazioni</a>';
echo '</div>';
echo '</div>';

if ($saveddraft !== null):
    $staleinfo = !empty($saveddraft['stale_paths'])
        ? '<br><small class="text-danger">Modifiche rilevate nel repository rispetto alla bozza: ' . s(implode(', ', $saveddraft['stale_paths'])) . '</small>'
        : '<br><small class="text-success">Controllo repository eseguito: nessuna variazione rilevata nelle cartelle salvate.</small>';
?>
<div class="alert alert-info border d-flex justify-content-between align-items-center mb-3 flex-wrap" id="cg-draft-banner">
    <div>
        <strong>Bozza salvata disponibile</strong> (salvata il <?php echo s($saveddraft['saved_at_formatted']); ?>)
        <?php echo $staleinfo; ?>
    </div>
    <div>
        <button type="button" class="btn btn-sm btn-primary mr-1" id="cg-restore-draft-btn">Ripristina stato salvato</button>
        <button type="button" class="btn btn-sm btn-outline-danger" id="cg-discard-draft-btn">Elimina bozza</button>
    </div>
</div>
<?php endif; ?>

<style>
.cg-tree, .cg-tree ul { list-style: none; padding-left: 18px; margin: 0; }
.cg-tree { padding-left: 4px; }
.cg-node-row { display: flex; align-items: center; gap: 8px; padding: 4px 6px; border-radius: 4px; }
.cg-node-row:hover { background: #f4f6f9; }
.cg-toggle { width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; border: 1px solid #d0d7de; border-radius: 4px; background: #fff; font-size: 11px; user-select: none; }
.cg-toggle.empty { visibility: hidden; }
.cg-folder-name { cursor: pointer; font-weight: 500; flex: 1; }
.cg-sel-card { border: 1px solid #cfd8e3; border-radius: 6px; margin-bottom: 10px; background: #fff; }
.cg-sel-header { background: #f0f4f8; padding: 8px 12px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; border-bottom: 1px solid #dce3ec; }
.cg-mod-card { border: 1px solid #e3e8ee; border-radius: 5px; margin: 8px 12px; background: #fafbfd; }
.cg-mod-header { padding: 6px 10px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cg-act-list { padding: 6px 14px 10px 30px; border-top: 1px solid #eceff3; background: #fff; }
.cg-act-row { display: flex; align-items: center; gap: 6px; margin-bottom: 6px; flex-wrap: wrap; }
.cg-extra-box { margin: 8px 12px; padding: 10px 12px; border: 1px solid #f0ad4e; background: #fffaf0; border-radius: 5px; }
.cg-badge { font-size: 11px; padding: 2px 6px; border-radius: 4px; min-width: 90px; text-align: center; }
.cg-badge-video, .cg-badge-audio { background: #e3f2fd; color: #0d47a1; }
.cg-badge-dispensa, .cg-badge-slides, .cg-badge-pdf { background: #fff3e0; color: #e65100; }
.cg-badge-h5p { background: #e8f5e9; color: #1b5e20; }
.cg-badge-image, .cg-badge-archive, .cg-badge-text, .cg-badge-other, .cg-badge-subtitle { background: #ede7f6; color: #4527a0; }
.cg-progress-wrap { height: 10px; background: #e9ecef; border-radius: 5px; overflow: hidden; margin-top: 4px; }
.cg-progress-bar { height: 100%; background: #0d6efd; transition: width 0.3s ease; }
</style>

<form method="post" id="cg-form">
    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
    <input type="hidden" name="plan_json" id="cg-plan-json" value="">

    <!-- 1. Operazione e Dati del Corso -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body">
            <h4 class="card-title mb-3">1. Operazione e Impostazioni Corso</h4>
            <div class="mb-3">
                <div class="btn-group btn-group-toggle" role="group">
                    <label class="btn btn-outline-primary active" id="cg-op-create-lbl">
                        <input type="radio" name="actionmode" value="create" checked> Crea nuovo corso
                    </label>
                    <label class="btn btn-outline-primary" id="cg-op-update-lbl">
                        <input type="radio" name="actionmode" value="update"> Aggiorna corso esistente (aggiunge senza cancellare)
                    </label>
                </div>
            </div>

            <div id="cg-create-fields" class="row">
                <div class="col-md-4 mb-2">
                    <label class="font-weight-bold" for="cg-coursename">Nome del corso *</label>
                    <input type="text" id="cg-coursename" name="coursename" class="form-control" placeholder="es. ITT Informatica - 1° Anno">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="font-weight-bold" for="cg-shortname">Nome breve (opz.)</label>
                    <input type="text" id="cg-shortname" name="shortname" class="form-control" placeholder="es. inf1">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="font-weight-bold" for="cg-categoryid">Categoria</label>
                    <select id="cg-categoryid" name="categoryid" class="form-control">
                        <?php foreach ($categories as $cid => $cname): ?>
                            <option value="<?php echo (int)$cid; ?>" <?php echo ((int)$cid === $defaultcategory) ? 'selected' : ''; ?>>
                                <?php echo s($cname); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="font-weight-bold" for="cg-format">Formato corso</label>
                    <select id="cg-format" name="courseformat" class="form-control">
                        <?php foreach ($formats as $fmt): ?>
                            <option value="<?php echo s($fmt['name']); ?>" <?php echo ($fmt['name'] === $defaultformat) ? 'selected' : ''; ?>>
                                <?php echo s($fmt['label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="form-text text-muted">Testato ufficialmente solo con <strong>topics</strong> (Sezioni personalizzabili) e <strong>focusjourney</strong>.</small>
                </div>
            </div>

            <div id="cg-update-fields" style="display:none;">
                <div class="row">
                    <div class="col-md-4 mb-2">
                        <label class="font-weight-bold" for="cg-course-filter">Filtra corsi</label>
                        <input type="text" id="cg-course-filter" class="form-control" placeholder="Cerca per nome o nome breve...">
                    </div>
                    <div class="col-md-8 mb-2">
                        <label class="font-weight-bold" for="cg-target-course">Corso di destinazione *</label>
                        <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                            <select id="cg-target-course" name="targetcourseid" class="form-control" style="flex: 1 1 260px; min-width: 0;">
                                <option value="0">-- Seleziona un corso esistente --</option>
                                <?php foreach ($existingcourses as $ec): ?>
                                    <option value="<?php echo (int)$ec->id; ?>">
                                        <?php echo s($ec->fullname . ' (' . $ec->shortname . ') [' . $ec->format . ']'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <a href="#" id="cg-target-course-backup" target="_blank" rel="noopener" class="btn btn-warning text-nowrap disabled" aria-disabled="true" tabindex="-1" title="Seleziona prima un corso per aprire la procedura di backup di Moodle">Effettua backup del corso ↗</a>
                        </div>
                        <small class="form-text text-muted" id="cg-target-course-info">Selezionando un corso vedrai qui sotto la sua struttura attuale (sezioni, moduli e attività già presenti).</small>
                    </div>
                </div>

                <!-- Contenuto attuale del corso selezionato -->
                <div id="cg-existing-course-box" class="border rounded p-2 mt-2 bg-light" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div>
                            <strong class="text-dark">Contenuto attuale del corso:</strong>
                            <span id="cg-existing-course-title" class="text-primary font-weight-bold"></span>
                            <a href="#" id="cg-existing-course-link" target="_blank" class="btn btn-sm btn-outline-secondary ml-2">Apri corso ↗</a>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <input type="text" id="cg-existing-filter" class="form-control form-control-sm mr-1" style="width:210px;" placeholder="Cerca sezione/modulo/attività...">
                            <button type="button" class="btn btn-sm btn-outline-secondary mr-1" id="cg-existing-expand-all">Espandi tutto</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="cg-existing-collapse-all">Comprimi tutto</button>
                        </div>
                    </div>
                    <div id="cg-active-target-banner" class="alert alert-secondary py-1 px-2 mb-2 d-flex justify-content-between align-items-center flex-wrap" style="font-size:13px;">
                        <span id="cg-active-target-text">Destinazione predefinita: <strong>+ Nuova sezione in fondo</strong> (clicca su una sezione, modulo o attività qui sotto per fissarla come destinazione attiva)</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="cg-clear-active-target" style="display:none;">Ripristina (+ Nuova sezione)</button>
                    </div>
                    <div id="cg-existing-course-tree" class="bg-white border rounded p-2" style="max-height: 340px; overflow-y: auto;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Scelta Modalità Scansione + Albero Repository -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2">
                <h4 class="card-title mb-0">2. Modalità Lettura Repository e Sfoglia Cartelle</h4>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="cg-force-rescan">
                    <label class="form-check-label small text-muted" for="cg-force-rescan">Forza riscansione (ignora cache MoodleData)</label>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-6 mb-2">
                    <label class="border rounded p-2 d-block bg-light" style="cursor:pointer;">
                        <input type="radio" name="scanmode" value="standard" checked>
                        <strong>Modalità Standard</strong>
                        <div class="small text-muted">Usa la struttura documentata nel README (<code>video.mp4</code>, <code>dispensa.pdf</code>/<code>handout</code>/<code>brochure</code>, <code>slides.pdf</code>, <code>test.h5p</code>). Se trova file extra non previsti, ti avvisa chiedendoti se ignorarli o come mapparli.</div>
                    </label>
                </div>
                <div class="col-md-6 mb-2">
                    <label class="border rounded p-2 d-block bg-light" style="cursor:pointer;">
                        <input type="radio" name="scanmode" value="discovery">
                        <strong>Modalità Discovery (Personalizzata)</strong>
                        <div class="small text-muted">Per qualsiasi struttura di cartelle e nomi file: scansiona la cartella, rileva profondità e gruppi omogenei di file, suggerisce i componenti Moodle attivi e consente sia regole di gruppo (Automatica) che modifiche per singolo file (Manuale).</div>
                    </label>
                </div>
            </div>

            <p class="text-muted small mb-2">Clicca su <strong>▶</strong> o sul nome di una cartella per espanderla; clicca su <strong id="cg-tree-action-label">+ Seleziona (Standard)</strong> per ispezionare e preparare la cartella.</p>
            <div class="border rounded p-2 bg-white" style="max-height: 360px; overflow-y: auto;">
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

    <!-- 3. Pannello Discovery (visibile dopo scansione in modalita Discovery) -->
    <div class="card mb-3 shadow-sm border-warning" id="cg-discovery-panel" style="display:none;">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap">
                <h4 class="card-title text-warning mb-0">3. Analisi Discovery — Configurazione per Gruppi Omogenei (Modalità Automatica)</h4>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="cg-discovery-close">Chiudi pannello</button>
            </div>
            <div id="cg-discovery-summary" class="alert alert-light border small mb-2"></div>
            <div class="row mb-3 align-items-end">
                <div class="col-md-5">
                    <label class="font-weight-bold small" for="cg-discovery-role">Ruolo della cartella selezionata</label>
                    <select id="cg-discovery-role" class="form-control form-control-sm">
                        <option value="course">Corso intero (sottocartelle = Materie → Moduli)</option>
                        <option value="subject">Materia (sottocartelle = Moduli)</option>
                        <option value="module">Singolo Modulo (sottocartelle = Parti / File)</option>
                        <option value="flat">Cartella piatta (tutti i file in un modulo)</option>
                    </select>
                </div>
                <div class="col-md-7 text-right">
                    <button type="button" class="btn btn-success btn-sm" id="cg-discovery-apply-btn">Applica regole e aggiungi a Elementi Selezionati ↓</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered bg-white mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Gruppo risorse</th>
                            <th>Azione</th>
                            <th>Componente Moodle suggerito</th>
                            <th>File (Link / Incorpora)</th>
                            <th>Regola titolo</th>
                        </tr>
                    </thead>
                    <tbody id="cg-discovery-groups-tbody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 4. Elementi Selezionati (Modalità Manuale + titoli editabili) -->
    <div class="card mb-4 shadow-sm border-primary">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap">
                <h4 class="card-title text-primary mb-0">4. Elementi Selezionati (Modalità Manuale e Anteprima Finale)</h4>
                <span class="badge badge-primary bg-primary text-white" id="cg-selected-summary">0 materie</span>
            </div>
            <p class="text-muted small mb-2">Puoi modificare liberamente i nomi di materia e moduli; espandendo un modulo con <strong>▶</strong> accedi alla <strong>Modalità Manuale</strong> per cambiare componente Moodle, link/incorporamento o titolo su ogni singolo file.</p>
            <div id="cg-selected-container" class="p-2 border rounded bg-light" style="min-height: 80px;">
                <div class="text-muted text-center py-3" id="cg-empty-msg">Nessuna cartella selezionata. Seleziona una modalità e poi una cartella dall'albero sopra.</div>
            </div>
        </div>
    </div>

    <div class="text-center mb-4">
        <button type="submit" class="btn btn-primary btn-lg px-5" id="cg-submit-btn">Avvia Generazione in Background</button>
    </div>
</form>

<!-- Stato Job in Background (a fine pagina, contratto di default) -->
<div class="card mb-5 shadow-sm" id="cg-jobs-card" <?php echo empty($recentjobs) ? 'style="display:none;"' : ''; ?>>
    <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap" id="cg-jobs-header" style="cursor:pointer;" role="button" aria-expanded="false">
        <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
            <span id="cg-jobs-toggle-icon" class="font-weight-bold">▶</span>
            <h5 class="mb-0">Attività di Generazione in Background</h5>
            <span class="badge badge-secondary bg-secondary text-white" id="cg-jobs-summary"></span>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="cg-refresh-jobs">Aggiorna stato</button>
    </div>
    <div class="card-body" id="cg-jobs-body" style="display:none;">
        <div id="cg-jobs-list"></div>
    </div>
</div>

<script>
(function() {
    const ajaxUrl = <?php echo json_encode((new moodle_url('/local/coursegenerator/ajax.php'))->out(false)); ?>;
    const backupBaseUrl = <?php echo json_encode((new moodle_url('/backup/backup.php'))->out(false)); ?>;
    const settingsUrl = <?php echo json_encode($settingsurl->out(false)); ?>;
    const sesskey = <?php echo json_encode(sesskey()); ?>;
    const availableMods = <?php echo json_encode($availablemods); ?>;
    const llmEnabled = <?php echo json_encode(local_coursegenerator_manager::is_llm_enabled()); ?>;
    const llmConfigured = <?php echo json_encode(local_coursegenerator_manager::is_llm_configured()); ?>;
    let selectedPlan = [];
    let currentDiscovery = null;
    let targetCourseStructure = null;
    let activeUpdateTarget = null;

    const treeEl = document.getElementById('cg-repo-tree');
    const selectedContainer = document.getElementById('cg-selected-container');
    const summaryBadge = document.getElementById('cg-selected-summary');
    const formEl = document.getElementById('cg-form');
    const planInput = document.getElementById('cg-plan-json');
    const jobsCard = document.getElementById('cg-jobs-card');
    const jobsHeader = document.getElementById('cg-jobs-header');
    const jobsBody = document.getElementById('cg-jobs-body');
    const jobsToggleIcon = document.getElementById('cg-jobs-toggle-icon');
    const jobsSummary = document.getElementById('cg-jobs-summary');
    const jobsList = document.getElementById('cg-jobs-list');
    const refreshJobsBtn = document.getElementById('cg-refresh-jobs');
    let jobsExpanded = false;
    const submitBtn = document.getElementById('cg-submit-btn');
    const forceRescanChk = document.getElementById('cg-force-rescan');

    const createFields = document.getElementById('cg-create-fields');
    const updateFields = document.getElementById('cg-update-fields');
    const targetCourseSelect = document.getElementById('cg-target-course');
    const targetCourseBackupBtn = document.getElementById('cg-target-course-backup');
    const courseFilterInput = document.getElementById('cg-course-filter');
    const targetCourseInfo = document.getElementById('cg-target-course-info');
    const existingCourseBox = document.getElementById('cg-existing-course-box');
    const existingCourseTitle = document.getElementById('cg-existing-course-title');
    const existingCourseLink = document.getElementById('cg-existing-course-link');
    const existingCourseTree = document.getElementById('cg-existing-course-tree');
    const existingFilterInput = document.getElementById('cg-existing-filter');
    const existingExpandAllBtn = document.getElementById('cg-existing-expand-all');
    const existingCollapseAllBtn = document.getElementById('cg-existing-collapse-all');
    const activeTargetBanner = document.getElementById('cg-active-target-banner');
    const activeTargetText = document.getElementById('cg-active-target-text');
    const clearActiveTargetBtn = document.getElementById('cg-clear-active-target');

    const discoveryPanel = document.getElementById('cg-discovery-panel');
    const discoverySummary = document.getElementById('cg-discovery-summary');
    const discoveryRole = document.getElementById('cg-discovery-role');
    const discoveryTbody = document.getElementById('cg-discovery-groups-tbody');
    const discoveryApplyBtn = document.getElementById('cg-discovery-apply-btn');
    const discoveryCloseBtn = document.getElementById('cg-discovery-close');
    const treeActionLabel = document.getElementById('cg-tree-action-label');

    const saveDraftBtn = document.getElementById('cg-save-draft-btn');
    const restoreDraftBtn = document.getElementById('cg-restore-draft-btn');
    const discardDraftBtn = document.getElementById('cg-discard-draft-btn');
    const draftBanner = document.getElementById('cg-draft-banner');

    let pollTimer = null;

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function getActionMode() {
        const el = document.querySelector('input[name="actionmode"]:checked');
        return el ? el.value : 'create';
    }

    function getScanMode() {
        const el = document.querySelector('input[name="scanmode"]:checked');
        return el ? el.value : 'standard';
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

    // Operation mode switch: Create vs Update existing course.
    document.querySelectorAll('input[name="actionmode"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const mode = getActionMode();
            document.getElementById('cg-op-create-lbl').classList.toggle('active', mode === 'create');
            document.getElementById('cg-op-update-lbl').classList.toggle('active', mode === 'update');
            createFields.style.display = (mode === 'create') ? '' : 'none';
            updateFields.style.display = (mode === 'update') ? '' : 'none';
            submitBtn.textContent = (mode === 'update')
                ? 'Avvia Aggiornamento Corso in Background'
                : 'Avvia Generazione in Background';
            renderSelectedPlan();
        });
    });

    // Scan mode switch: Standard vs Discovery.
    document.querySelectorAll('input[name="scanmode"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const sm = getScanMode();
            treeActionLabel.textContent = (sm === 'discovery')
                ? '+ Analizza (Discovery)'
                : '+ Seleziona (Standard)';
        });
    });

    function updateTargetBackupBtn(courseId, explicitUrl) {
        if (!targetCourseBackupBtn) return;
        const cid = parseInt(courseId, 10) || 0;
        if (cid > 0) {
            const url = explicitUrl || (backupBaseUrl + (backupBaseUrl.indexOf('?') === -1 ? '?id=' : '&id=') + cid);
            targetCourseBackupBtn.href = url;
            targetCourseBackupBtn.classList.remove('disabled');
            targetCourseBackupBtn.setAttribute('aria-disabled', 'false');
            targetCourseBackupBtn.removeAttribute('tabindex');
            targetCourseBackupBtn.title = 'Apri la procedura di backup di Moodle in una nuova scheda prima di modificare il corso';
        } else {
            targetCourseBackupBtn.href = '#';
            targetCourseBackupBtn.classList.add('disabled');
            targetCourseBackupBtn.setAttribute('aria-disabled', 'true');
            targetCourseBackupBtn.setAttribute('tabindex', '-1');
            targetCourseBackupBtn.title = 'Seleziona prima un corso per aprire la procedura di backup di Moodle';
        }
    }
    if (targetCourseBackupBtn) {
        targetCourseBackupBtn.addEventListener('click', function(e) {
            if (this.getAttribute('aria-disabled') === 'true') {
                e.preventDefault();
            }
        });
    }
    if (targetCourseSelect) {
        updateTargetBackupBtn(targetCourseSelect.value);
    }

    // Filter existing courses dropdown.
    if (courseFilterInput && targetCourseSelect) {
        const allOptions = Array.from(targetCourseSelect.options).map(o => ({ value: o.value, text: o.textContent }));
        courseFilterInput.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            const cur = targetCourseSelect.value;
            targetCourseSelect.innerHTML = '';
            allOptions.forEach(function(opt) {
                if (opt.value === '0' || opt.text.toLowerCase().indexOf(q) !== -1) {
                    const o = document.createElement('option');
                    o.value = opt.value;
                    o.textContent = opt.text;
                    if (opt.value === cur) o.selected = true;
                    targetCourseSelect.appendChild(o);
                }
            });
            if (targetCourseSelect.value !== cur) {
                updateTargetBackupBtn(targetCourseSelect.value);
            }
        });
    }

    function updateActiveTargetBanner() {
        if (!activeTargetBanner || !activeTargetText || !clearActiveTargetBtn) return;
        if (!activeUpdateTarget) {
            activeTargetBanner.className = 'alert alert-secondary py-1 px-2 mb-2 d-flex justify-content-between align-items-center flex-wrap';
            activeTargetText.innerHTML = 'Destinazione predefinita: <strong>+ Nuova sezione in fondo</strong> (clicca su una sezione, modulo o attività qui sotto per fissarla come destinazione attiva)';
            clearActiveTargetBtn.style.display = 'none';
        } else {
            activeTargetBanner.className = 'alert alert-success py-1 px-2 mb-2 d-flex justify-content-between align-items-center flex-wrap';
            activeTargetText.innerHTML = '<strong>✓ Destinazione attiva:</strong> ' + escHtml(activeUpdateTarget.label) + ' <small class="text-muted">(applicata agli elementi selezionati e alle prossime cartelle che aggiungerai)</small>';
            clearActiveTargetBtn.style.display = '';
        }
    }

    function applyTargetToSubject(subj, tgt) {
        if (!tgt) return;
        subj.target_sectionnum = tgt.secnum;
        subj.target_position = 0;
        (subj.modules || []).forEach(function(m) {
            if (tgt.type === 'section') {
                m.target_sectionnum = -1;
                m.position = 'end';
                m.before_cmid = 0;
            } else if (tgt.type === 'subsection') {
                m.target_sectionnum = tgt.modsecnum;
                m.position = 'end';
                m.before_cmid = 0;
            } else if (tgt.type === 'before') {
                m.target_sectionnum = tgt.modsecnum;
                m.position = 'before';
                m.before_cmid = tgt.before_cmid;
            }
            (m.activities || []).forEach(function(act) {
                act.target_sectionnum = -3;
                act.position = '';
                act.before_cmid = 0;
            });
        });
    }

    function setActiveUpdateTarget(tgt) {
        activeUpdateTarget = tgt;
        if (tgt && selectedPlan.length > 0) {
            selectedPlan.forEach(function(s) {
                applyTargetToSubject(s, tgt);
            });
        }
        updateActiveTargetBanner();
        renderExistingCourseTree();
        renderSelectedPlan();
    }

    if (clearActiveTargetBtn) {
        clearActiveTargetBtn.addEventListener('click', function() {
            activeUpdateTarget = null;
            selectedPlan.forEach(function(s) {
                s.target_sectionnum = -1;
                s.target_position = 0;
                (s.modules || []).forEach(function(m) {
                    m.target_sectionnum = -1;
                    m.position = 'end';
                    m.before_cmid = 0;
                });
            });
            updateActiveTargetBanner();
            renderExistingCourseTree();
            renderSelectedPlan();
        });
    }

    function renderExistingCourseTree(expandAllState) {
        if (!existingCourseBox || !existingCourseTree) return;
        if (!targetCourseStructure || !targetCourseStructure.sections) {
            existingCourseBox.style.display = 'none';
            existingCourseTree.innerHTML = '';
            return;
        }
        existingCourseBox.style.display = '';
        existingCourseTitle.textContent = targetCourseStructure.course.fullname + ' (' + targetCourseStructure.course.shortname + ')';
        if (existingCourseLink && targetCourseStructure.course.courseurl) {
            existingCourseLink.href = targetCourseStructure.course.courseurl;
        }

        const q = existingFilterInput ? existingFilterInput.value.trim().toLowerCase() : '';
        existingCourseTree.innerHTML = '';

        let visibleSections = 0;
        targetCourseStructure.sections.forEach(function(sec) {
            if (typeof expandAllState === 'boolean') {
                sec._expanded = expandAllState;
                (sec.subsections || []).forEach(function(sub) { sub._expanded = expandAllState; });
            }

            const secMatch = !q || sec.name.toLowerCase().indexOf(q) !== -1;
            const matchingDirect = (sec.activities || []).filter(a => !q || secMatch || a.name.toLowerCase().indexOf(q) !== -1 || a.modname.toLowerCase().indexOf(q) !== -1);
            const matchingSubs = (sec.subsections || []).filter(function(sub) {
                if (!q || secMatch || sub.name.toLowerCase().indexOf(q) !== -1) return true;
                return (sub.activities || []).some(a => a.name.toLowerCase().indexOf(q) !== -1 || a.modname.toLowerCase().indexOf(q) !== -1);
            });

            if (q && !secMatch && matchingDirect.length === 0 && matchingSubs.length === 0) {
                return;
            }
            visibleSections++;
            const isSecExpanded = q ? true : !!sec._expanded;

            const isSecActive = !!(activeUpdateTarget && activeUpdateTarget.secnum === sec.sectionnum);
            const secCard = document.createElement('div');
            secCard.className = 'border rounded mb-2 ' + (isSecActive ? 'border-success bg-white' : 'bg-white');
            if (isSecActive) secCard.style.boxShadow = '0 0 0 2px rgba(40,167,69,0.25)';

            const secHead = document.createElement('div');
            secHead.className = 'd-flex align-items-center justify-content-between px-2 py-1 border-bottom flex-wrap ' + (isSecActive ? 'bg-success text-white' : 'bg-light');
            secHead.style.gap = '6px';

            const left = document.createElement('div');
            left.className = 'd-flex align-items-center';
            left.style.gap = '6px';

            const expBtn = document.createElement('button');
            expBtn.type = 'button';
            expBtn.className = 'btn btn-sm btn-outline-secondary';
            expBtn.style.padding = '0px 6px';
            expBtn.textContent = isSecExpanded ? '▼' : '▶';
            expBtn.onclick = function() {
                sec._expanded = !sec._expanded;
                renderExistingCourseTree();
            };

            const titleSpan = document.createElement('span');
            titleSpan.className = 'font-weight-bold';
            titleSpan.style.cursor = 'pointer';
            titleSpan.textContent = sec.name + (sec.visible === 0 ? ' (nascosta)' : '');
            titleSpan.onclick = function() {
                sec._expanded = !sec._expanded;
                renderExistingCourseTree();
            };

            const countSpan = document.createElement('small');
            countSpan.className = isSecActive ? 'text-white-50' : 'text-muted';
            countSpan.textContent = '(' + (sec.subsections ? sec.subsections.length : 0) + ' moduli, ' + (sec.total_activities || 0) + ' attività)';

            left.appendChild(expBtn);
            left.appendChild(titleSpan);
            left.appendChild(countSpan);

            const isExactSecOnly = !!(activeUpdateTarget && activeUpdateTarget.type === 'section' && activeUpdateTarget.secnum === sec.sectionnum);
            const pickSecBtn = document.createElement('button');
            pickSecBtn.type = 'button';
            pickSecBtn.className = isExactSecOnly ? 'btn btn-sm btn-light font-weight-bold text-success' : (isSecActive ? 'btn btn-sm btn-outline-light' : 'btn btn-sm btn-outline-primary');
            pickSecBtn.textContent = isExactSecOnly ? '✓ Sezione attiva' : 'Usa questa sezione';
            pickSecBtn.title = 'Imposta questa sezione come destinazione (i moduli aggiunti diventeranno nuove sottosezioni in questa sezione)';
            pickSecBtn.onclick = function() {
                setActiveUpdateTarget({
                    type: 'section',
                    secnum: sec.sectionnum,
                    modsecnum: -1,
                    before_cmid: 0,
                    label: 'Sezione "' + sec.name + '" (nuovi moduli dentro questa sezione)'
                });
            };

            secHead.appendChild(left);
            secHead.appendChild(pickSecBtn);
            secCard.appendChild(secHead);

            if (isSecExpanded) {
                const secBody = document.createElement('div');
                secBody.className = 'p-2';

                if (matchingDirect.length > 0) {
                    const dirList = document.createElement('div');
                    dirList.className = 'mb-2 pl-2';
                    matchingDirect.forEach(function(a) {
                        const isBeforeDirect = !!(activeUpdateTarget && activeUpdateTarget.type === 'before' && activeUpdateTarget.before_cmid === a.cmid);
                        const row = document.createElement('div');
                        row.className = 'small py-1 px-1 border-bottom d-flex align-items-center justify-content-between' + (isBeforeDirect ? ' bg-info text-white rounded' : '');
                        const leftA = document.createElement('span');
                        leftA.innerHTML = '<span class="badge badge-secondary bg-secondary text-white mr-1">' + escHtml(a.modname) + '</span> ' +
                            escHtml(a.name) + (a.visible === 0 ? ' <em class="text-muted">(nascosto)</em>' : '');
                        const btnA = document.createElement('button');
                        btnA.type = 'button';
                        btnA.className = isBeforeDirect ? 'btn btn-sm btn-light text-info font-weight-bold py-0 px-1' : 'btn btn-sm btn-outline-info py-0 px-1';
                        btnA.style.fontSize = '11px';
                        btnA.textContent = isBeforeDirect ? '✓ Prima di questa' : 'Inserisci prima di questa';
                        btnA.onclick = function() {
                            setActiveUpdateTarget({
                                type: 'before',
                                secnum: sec.sectionnum,
                                modsecnum: sec.sectionnum,
                                before_cmid: a.cmid,
                                label: 'Sezione "' + sec.name + '" → prima di "' + a.name + '"'
                            });
                        };
                        row.appendChild(leftA);
                        row.appendChild(btnA);
                        dirList.appendChild(row);
                    });
                    secBody.appendChild(dirList);
                }

                if (matchingSubs.length > 0) {
                    matchingSubs.forEach(function(sub) {
                        const isSubActive = !!(activeUpdateTarget && activeUpdateTarget.modsecnum === sub.sectionnum);
                        const isExactSubOnly = !!(activeUpdateTarget && activeUpdateTarget.type === 'subsection' && activeUpdateTarget.modsecnum === sub.sectionnum);
                        const isSubExpanded = q ? true : !!sub._expanded;
                        const subBox = document.createElement('div');
                        subBox.className = 'border rounded mb-1 ml-2' + (isSubActive ? ' border-success' : '');

                        const subHead = document.createElement('div');
                        subHead.className = 'd-flex align-items-center justify-content-between px-2 py-1 flex-wrap ' + (isSubActive ? 'bg-success text-white' : 'bg-light');
                        subHead.style.gap = '6px';

                        const sLeft = document.createElement('div');
                        sLeft.className = 'd-flex align-items-center';
                        sLeft.style.gap = '6px';

                        const sExpBtn = document.createElement('button');
                        sExpBtn.type = 'button';
                        sExpBtn.className = 'btn btn-sm btn-light border';
                        sExpBtn.style.padding = '0px 6px';
                        sExpBtn.textContent = isSubExpanded ? '▼' : '▶';
                        sExpBtn.onclick = function() {
                            sub._expanded = !sub._expanded;
                            renderExistingCourseTree();
                        };

                        const sTitle = document.createElement('span');
                        sTitle.className = 'font-weight-bold small';
                        sTitle.style.cursor = 'pointer';
                        sTitle.textContent = '📂 ' + sub.name + ' (' + (sub.activities ? sub.activities.length : 0) + ' attività)';
                        sTitle.onclick = function() {
                            sub._expanded = !sub._expanded;
                            renderExistingCourseTree();
                        };

                        sLeft.appendChild(sExpBtn);
                        sLeft.appendChild(sTitle);

                        const pickSubBtn = document.createElement('button');
                        pickSubBtn.type = 'button';
                        pickSubBtn.className = isExactSubOnly ? 'btn btn-sm btn-light text-success font-weight-bold' : (isSubActive ? 'btn btn-sm btn-outline-light' : 'btn btn-sm btn-outline-success');
                        pickSubBtn.textContent = isExactSubOnly ? '✓ Modulo attivo' : 'Inserisci in questo modulo';
                        pickSubBtn.onclick = function() {
                            setActiveUpdateTarget({
                                type: 'subsection',
                                secnum: sec.sectionnum,
                                modsecnum: sub.sectionnum,
                                before_cmid: 0,
                                label: 'Sezione "' + sec.name + '" → Modulo "' + sub.name + '"'
                            });
                        };

                        subHead.appendChild(sLeft);
                        subHead.appendChild(pickSubBtn);
                        subBox.appendChild(subHead);

                        if (isSubExpanded) {
                            const subActs = (sub.activities || []).filter(a => !q || secMatch || sub.name.toLowerCase().indexOf(q) !== -1 || a.name.toLowerCase().indexOf(q) !== -1 || a.modname.toLowerCase().indexOf(q) !== -1);
                            const actBody = document.createElement('div');
                            actBody.className = 'px-3 py-1 bg-white';
                            if (subActs.length === 0) {
                                actBody.innerHTML = '<small class="text-muted">Modulo vuoto</small>';
                            } else {
                                subActs.forEach(function(a) {
                                    const isBeforeSubAct = !!(activeUpdateTarget && activeUpdateTarget.type === 'before' && activeUpdateTarget.before_cmid === a.cmid);
                                    const aRow = document.createElement('div');
                                    aRow.className = 'small py-1 px-1 border-bottom d-flex align-items-center justify-content-between' + (isBeforeSubAct ? ' bg-info text-white rounded' : '');
                                    const leftSubA = document.createElement('span');
                                    leftSubA.innerHTML = '<span class="badge badge-info bg-info text-white mr-1">' + escHtml(a.modname) + '</span> ' +
                                        escHtml(a.name) + (a.visible === 0 ? ' <em class="text-muted">(nascosto)</em>' : '');
                                    const btnSubA = document.createElement('button');
                                    btnSubA.type = 'button';
                                    btnSubA.className = isBeforeSubAct ? 'btn btn-sm btn-light text-info font-weight-bold py-0 px-1' : 'btn btn-sm btn-outline-info py-0 px-1';
                                    btnSubA.style.fontSize = '11px';
                                    btnSubA.textContent = isBeforeSubAct ? '✓ Prima di questa' : 'Inserisci prima di questa';
                                    btnSubA.onclick = function() {
                                        setActiveUpdateTarget({
                                            type: 'before',
                                            secnum: sec.sectionnum,
                                            modsecnum: sub.sectionnum,
                                            before_cmid: a.cmid,
                                            label: 'Sezione "' + sec.name + '" → Modulo "' + sub.name + '" → prima di "' + a.name + '"'
                                        });
                                    };
                                    aRow.appendChild(leftSubA);
                                    aRow.appendChild(btnSubA);
                                    actBody.appendChild(aRow);
                                });
                            }
                            subBox.appendChild(actBody);
                        }

                        secBody.appendChild(subBox);
                    });
                } else if (matchingDirect.length === 0) {
                    secBody.innerHTML = '<small class="text-muted">Sezione vuota</small>';
                }

                secCard.appendChild(secBody);
            }

            existingCourseTree.appendChild(secCard);
        });

        if (visibleSections === 0) {
            existingCourseTree.innerHTML = '<div class="text-muted small text-center py-2">Nessuna sezione o attività corrispondente al filtro.</div>';
        }
    }

    if (existingFilterInput) {
        existingFilterInput.addEventListener('input', function() { renderExistingCourseTree(); });
    }
    if (existingExpandAllBtn) {
        existingExpandAllBtn.addEventListener('click', function() { renderExistingCourseTree(true); });
    }
    if (existingCollapseAllBtn) {
        existingCollapseAllBtn.addEventListener('click', function() { renderExistingCourseTree(false); });
    }

    if (targetCourseSelect) {
        targetCourseSelect.addEventListener('change', async function() {
            const cid = parseInt(this.value, 10) || 0;
            targetCourseStructure = null;
            activeUpdateTarget = null;
            updateTargetBackupBtn(cid);
            updateActiveTargetBanner();
            if (cid <= 0) {
                targetCourseInfo.textContent = 'Selezionando un corso vedrai qui sotto la sua struttura attuale (sezioni, moduli e attività già presenti).';
                renderExistingCourseTree();
                renderSelectedPlan();
                return;
            }
            targetCourseInfo.textContent = 'Caricamento struttura e contenuti del corso...';
            const resp = await fetchJson({ action: 'coursestructure', courseid: cid });
            if ((parseInt(targetCourseSelect.value, 10) || 0) !== cid) {
                return;
            }
            if (resp.ok && resp.data) {
                targetCourseStructure = resp.data;
                updateTargetBackupBtn(resp.data.course.id, resp.data.course.backupurl);
                targetCourseInfo.textContent = 'Caricate ' + resp.data.sections.length + ' sezioni dal corso "' + resp.data.course.fullname + '".';
            } else {
                targetCourseInfo.textContent = resp.error || 'Impossibile caricare la struttura del corso.';
            }
            renderExistingCourseTree();
            renderSelectedPlan();
        });
    }

    function setJobsExpanded(expanded) {
        jobsExpanded = !!expanded;
        if (jobsBody) {
            jobsBody.style.display = jobsExpanded ? '' : 'none';
        }
        if (jobsToggleIcon) {
            jobsToggleIcon.textContent = jobsExpanded ? '▼' : '▶';
        }
        if (jobsHeader) {
            jobsHeader.setAttribute('aria-expanded', jobsExpanded ? 'true' : 'false');
        }
    }

    if (jobsHeader) {
        jobsHeader.addEventListener('click', function(e) {
            if (e.target.closest('#cg-refresh-jobs')) {
                return;
            }
            setJobsExpanded(!jobsExpanded);
        });
    }

    // Background jobs polling.
    function renderJobs(jobs) {
        if (!jobs || jobs.length === 0) {
            jobsCard.style.display = 'none';
            return;
        }
        jobsCard.style.display = '';
        let hasActive = false;
        let activeCount = 0;
        let html = '<div class="list-group">';
        jobs.forEach(function(j) {
            if (j.status === 'pending' || j.status === 'running') {
                hasActive = true;
                activeCount++;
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
            const opTag = (j.actionmode === 'update')
                ? '<span class="badge badge-info bg-info text-white mr-1">Aggiorna</span>'
                : '<span class="badge badge-dark bg-dark text-white mr-1">Nuovo</span>';

            html += '<div class="list-group-item">';
            html += '<div class="d-flex justify-content-between align-items-center flex-wrap">';
            html += '<div>' + opTag + '<strong>#' + j.id + ' ' + escHtml(j.coursename) + '</strong> <small class="text-muted">(' + escHtml(j.timecreated) + ')</small></div>';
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

        if (jobsSummary) {
            const tot = jobs.length;
            if (activeCount > 0) {
                jobsSummary.className = 'badge badge-primary bg-primary text-white';
                jobsSummary.textContent = tot + (tot === 1 ? ' lavoro' : ' lavori') + ' (' + activeCount + ' in corso)';
            } else {
                jobsSummary.className = 'badge badge-secondary bg-secondary text-white';
                jobsSummary.textContent = tot + (tot === 1 ? ' lavoro' : ' lavori');
            }
        }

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
        refreshJobsBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            loadJobs();
        });
    }
    loadJobs();

    // Save / Restore / Discard partial draft in Moodledata.
    if (saveDraftBtn) {
        saveDraftBtn.addEventListener('click', async function() {
            saveDraftBtn.disabled = true;
            const draft = {
                actionmode: getActionMode(),
                scanmode: getScanMode(),
                coursename: document.getElementById('cg-coursename').value,
                shortname: document.getElementById('cg-shortname').value,
                categoryid: document.getElementById('cg-categoryid').value,
                courseformat: document.getElementById('cg-format').value,
                targetcourseid: targetCourseSelect ? targetCourseSelect.value : '0',
                selectedPlan: selectedPlan
            };
            const resp = await fetchJson({ action: 'savedraft', draft_json: JSON.stringify(draft) });
            saveDraftBtn.disabled = false;
            if (resp.ok) {
                alert('Stato parziale salvato in MoodleData (' + resp.saved_at + ').');
            } else {
                alert(resp.error || 'Errore durante il salvataggio della bozza.');
            }
        });
    }

    if (restoreDraftBtn) {
        restoreDraftBtn.addEventListener('click', async function() {
            const resp = await fetchJson({ action: 'loaddraft' });
            if (!resp.ok || !resp.draft) {
                alert('Nessuna bozza trovata.');
                return;
            }
            const d = resp.draft;
            if (d.actionmode) {
                const r = document.querySelector('input[name="actionmode"][value="' + d.actionmode + '"]');
                if (r) { r.checked = true; r.dispatchEvent(new Event('change')); }
            }
            if (d.scanmode) {
                const s = document.querySelector('input[name="scanmode"][value="' + d.scanmode + '"]');
                if (s) { s.checked = true; s.dispatchEvent(new Event('change')); }
            }
            if (d.coursename !== undefined) document.getElementById('cg-coursename').value = d.coursename;
            if (d.shortname !== undefined) document.getElementById('cg-shortname').value = d.shortname;
            if (d.categoryid !== undefined) document.getElementById('cg-categoryid').value = d.categoryid;
            if (d.courseformat !== undefined) document.getElementById('cg-format').value = d.courseformat;
            if (d.targetcourseid && targetCourseSelect) {
                targetCourseSelect.value = d.targetcourseid;
                targetCourseSelect.dispatchEvent(new Event('change'));
            }
            selectedPlan = Array.isArray(d.selectedPlan) ? d.selectedPlan : [];
            renderSelectedPlan();
            if (draftBanner) draftBanner.style.display = 'none';
        });
    }

    if (discardDraftBtn) {
        discardDraftBtn.addEventListener('click', async function() {
            await fetchJson({ action: 'deletedraft' });
            if (draftBanner) draftBanner.style.display = 'none';
        });
    }

    // Repository lazy tree interactions.
    if (treeEl) {
        treeEl.addEventListener('click', async function(e) {
            const addBtn = e.target.closest('.cg-add-btn');
            if (addBtn) {
                const relpath = addBtn.getAttribute('data-relpath');
                const force = (forceRescanChk && forceRescanChk.checked) ? 1 : 0;
                const sm = getScanMode();

                addBtn.disabled = true;
                addBtn.textContent = 'Scansione...';
                try {
                    if (sm === 'discovery') {
                        const resp = await fetchJson({ action: 'discover', path: relpath, role: 'auto', force: force });
                        if (resp.ok && resp.data) {
                            openDiscoveryPanel(resp.data);
                            addBtn.textContent = 'Analizzato ✓';
                        } else {
                            alert(resp.error || 'Impossibile analizzare la cartella');
                            addBtn.textContent = '+ Seleziona';
                        }
                    } else {
                        const resp = await fetchJson({ action: 'inspect', path: relpath, force: force });
                        if (resp.ok && resp.data) {
                            addInspectedStandardFolder(resp.data);
                            addBtn.textContent = 'Aggiunto ✓';
                            addBtn.classList.remove('btn-outline-primary');
                            addBtn.classList.add('btn-success');
                        } else {
                            alert(resp.error || 'Impossibile leggere la cartella');
                            addBtn.textContent = '+ Seleziona';
                        }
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

    // Discovery Panel rendering and application.
    function buildGroupRowHtml(g, onChangePrefix) {
        const modOptions = (g.allowed_modtypes && g.allowed_modtypes.length ? g.allowed_modtypes : Object.keys(availableMods))
            .filter(m => !!availableMods[m])
            .map(m => '<option value="' + escHtml(m) + '"' + (g.modtype === m ? ' selected' : '') + '>' + escHtml(availableMods[m]) + '</option>')
            .join('');

        return '' +
            '<td><strong>' + escHtml(g.pattern) + '</strong> <span class="badge badge-secondary bg-secondary text-white">' + g.count + '</span>' +
                (g.samples && g.samples.length ? '<br><small class="text-muted">Es: ' + escHtml(g.samples.join(', ')) + '</small>' : '') +
                (g.reason ? '<br><small class="text-info">' + escHtml(g.reason) + '</small>' : '') +
            '</td>' +
            '<td><select class="form-control form-control-sm ' + onChangePrefix + '-action" data-key="' + escHtml(g.key) + '">' +
                '<option value="use"' + (g.action === 'use' ? ' selected' : '') + '>Usa</option>' +
                '<option value="ignore"' + (g.action === 'ignore' ? ' selected' : '') + '>Ignora</option>' +
            '</select></td>' +
            '<td><select class="form-control form-control-sm ' + onChangePrefix + '-modtype" data-key="' + escHtml(g.key) + '">' + modOptions + '</select></td>' +
            '<td><select class="form-control form-control-sm ' + onChangePrefix + '-storage" data-key="' + escHtml(g.key) + '">' +
                '<option value="linked"' + (g.storage === 'linked' ? ' selected' : '') + '>Linkato (repository)</option>' +
                '<option value="embedded"' + (g.storage === 'embedded' ? ' selected' : '') + '>Incorporato (copiato)</option>' +
            '</select></td>' +
            '<td>' +
                '<select class="form-control form-control-sm mb-1 ' + onChangePrefix + '-trule" data-key="' + escHtml(g.key) + '">' +
                    '<option value="part"' + (g.title_rule === 'part' ? ' selected' : '') + '>Parte X</option>' +
                    '<option value="filename_clean"' + (g.title_rule === 'filename_clean' ? ' selected' : '') + '>Nome file pulito</option>' +
                    '<option value="folder"' + (g.title_rule === 'folder' ? ' selected' : '') + '>Nome cartella</option>' +
                    '<option value="test_pattern"' + (g.title_rule === 'test_pattern' ? ' selected' : '') + '>test materia modulo X parte Y</option>' +
                    '<option value="custom_pattern"' + (g.title_rule === 'custom_pattern' ? ' selected' : '') + '>Personalizzato...</option>' +
                '</select>' +
                '<input type="text" class="form-control form-control-sm ' + onChangePrefix + '-customtitle" data-key="' + escHtml(g.key) + '" placeholder="es. Dialoghi Modulo {modulo}" value="' + escHtml(g.custom_title || '') + '" style="display:' + (g.title_rule === 'custom_pattern' ? '' : 'none') + ';">' +
            '</td>';
    }

    function openDiscoveryPanel(data) {
        currentDiscovery = data;
        discoveryPanel.style.display = '';
        const cacheBadge = data.from_cache
            ? '<span class="badge badge-info bg-info text-white ml-2">Da cache MoodleData (aggiornata)</span>'
            : '<span class="badge badge-success bg-success text-white ml-2">Scansione fresca salvata in cache</span>';

        discoverySummary.innerHTML =
            '<strong>Cartella:</strong> <code>' + escHtml(data.relpath || '/') + '</code> ' + cacheBadge +
            ' — Trovate <strong>' + data.stats.dirs + '</strong> sottocartelle, <strong>' + data.stats.files + '</strong> file in <strong>' + data.stats.groups + '</strong> gruppi omogenei.';

        discoveryRole.value = data.active_role || data.detected_role || 'subject';
        discoveryTbody.innerHTML = '';

        data.groups.forEach(function(g) {
            const tr = document.createElement('tr');
            tr.innerHTML = buildGroupRowHtml(g, 'cg-disc');
            discoveryTbody.appendChild(tr);
        });

        discoveryPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    if (discoveryTbody) {
        discoveryTbody.addEventListener('change', function(e) {
            if (!currentDiscovery) return;
            const key = e.target.getAttribute('data-key');
            const g = currentDiscovery.groups.find(x => x.key === key);
            if (!g) return;
            if (e.target.classList.contains('cg-disc-action')) g.action = e.target.value;
            if (e.target.classList.contains('cg-disc-modtype')) {
                g.modtype = e.target.value;
                if (['scorm', 'imscp', 'page'].includes(g.modtype)) {
                    g.storage = 'embedded';
                    const st = discoveryTbody.querySelector('.cg-disc-storage[data-key="' + CSS.escape(key) + '"]');
                    if (st) st.value = 'embedded';
                }
            }
            if (e.target.classList.contains('cg-disc-storage')) g.storage = e.target.value;
            if (e.target.classList.contains('cg-disc-trule')) {
                g.title_rule = e.target.value;
                const inp = discoveryTbody.querySelector('.cg-disc-customtitle[data-key="' + CSS.escape(key) + '"]');
                if (inp) inp.style.display = (g.title_rule === 'custom_pattern') ? '' : 'none';
            }
        });
        discoveryTbody.addEventListener('input', function(e) {
            if (!currentDiscovery) return;
            if (e.target.classList.contains('cg-disc-customtitle')) {
                const key = e.target.getAttribute('data-key');
                const g = currentDiscovery.groups.find(x => x.key === key);
                if (g) g.custom_title = e.target.value;
            }
        });
    }

    if (discoveryCloseBtn) {
        discoveryCloseBtn.addEventListener('click', function() {
            discoveryPanel.style.display = 'none';
        });
    }

    if (discoveryApplyBtn) {
        discoveryApplyBtn.addEventListener('click', async function() {
            if (!currentDiscovery) return;
            discoveryApplyBtn.disabled = true;
            discoveryApplyBtn.textContent = 'Generazione anteprima...';
            const resp = await fetchJson({
                action: 'buildplan',
                path: currentDiscovery.relpath,
                role: discoveryRole.value,
                rules_json: JSON.stringify(currentDiscovery.groups)
            });
            discoveryApplyBtn.disabled = false;
            discoveryApplyBtn.textContent = 'Applica regole e aggiungi a Elementi Selezionati ↓';

            if (!resp.ok || !resp.data || !resp.data.subjects || resp.data.subjects.length === 0) {
                alert((resp && resp.error) ? resp.error : 'Nessuna risorsa attiva selezionata.');
                return;
            }

            resp.data.subjects.forEach(function(s) {
                if (s.relpath && selectedPlan.some(x => x.relpath === s.relpath)) {
                    if (!confirm('Attenzione: la cartella "' + s.relpath + '" è già stata aggiunta in Elementi Selezionati. Vuoi aggiungerla comunque un\'altra volta?')) {
                        return;
                    }
                }
                const subjNew = {
                    uid: Date.now() + '_' + Math.random().toString(36).slice(2, 7),
                    title: s.title,
                    relpath: s.relpath,
                    fingerprint: resp.data.fingerprint || '',
                    target_sectionnum: -1,
                    expanded: true,
                    extra_groups: [],
                    ignore_all_extra: true,
                    modules: s.modules.map(function(m) {
                        return {
                            title: m.title,
                            relpath: m.relpath || '',
                            target_sectionnum: -1,
                            enabled: true,
                            expanded: false,
                            activities: m.activities
                        };
                    })
                };
                if (getActionMode() === 'update' && activeUpdateTarget) {
                    applyTargetToSubject(subjNew, activeUpdateTarget);
                }
                selectedPlan.push(subjNew);
            });
            discoveryPanel.style.display = 'none';
            renderSelectedPlan();
        });
    }

    function addInspectedStandardFolder(data) {
        const hasMods = data.modules && data.modules.length > 0;
        const hasExtra = data.extra_groups && data.extra_groups.length > 0;
        if (!hasMods && !hasExtra) {
            alert('Nessun modulo o file trovato in: ' + data.relpath);
            return;
        }
        if (data.relpath && selectedPlan.some(x => x.relpath === data.relpath)) {
            if (!confirm('Attenzione: la cartella "' + data.relpath + '" è già presente in Elementi Selezionati. Vuoi aggiungerla comunque una seconda volta?')) {
                return;
            }
        }
        const subjectItem = {
            uid: Date.now() + '_' + Math.random().toString(36).slice(2, 7),
            title: data.subject_name,
            relpath: data.relpath,
            fingerprint: data.fingerprint || '',
            from_cache: !!data.from_cache,
            target_sectionnum: -1,
            expanded: true,
            ignore_all_extra: true,
            extra_applied: false,
            extra_groups: (data.extra_groups || []).map(function(g) {
                return Object.assign({}, g, { samples: g.files.slice(0, 3).map(f => f.filename) });
            }),
            modules: (data.modules || []).map(function(m) {
                return {
                    title: m.title,
                    relpath: m.relpath || '',
                    modnum: m.modnum || '',
                    target_sectionnum: -1,
                    enabled: true,
                    expanded: false,
                    activities: (m.activities || []).map(function(a) {
                        return {
                            type: a.type || 'pdf',
                            modtype: a.modtype || (a.type === 'video' ? 'label' : (a.type === 'h5p' ? 'h5pactivity' : 'resource')),
                            storage: a.storage || (a.type === 'h5p' ? 'embedded' : 'linked'),
                            name: a.name,
                            filename: a.filename,
                            relpath: a.relpath,
                            hash: a.hash || '',
                            enabled: true
                        };
                    })
                };
            })
        };
        if (getActionMode() === 'update' && activeUpdateTarget) {
            applyTargetToSubject(subjectItem, activeUpdateTarget);
        }
        selectedPlan.push(subjectItem);
        renderSelectedPlan();
    }

    function applyExtraGroupsToSubject(subj) {
        if (!subj.extra_groups || subj.extra_groups.length === 0) return;

        subj.extra_groups.forEach(function(g) {
            if (subj.ignore_all_extra || g.action !== 'use') {
                return;
            }
            g.files.forEach(function(f) {
                // Find target module by module_relpath or first module.
                let targetMod = subj.modules.find(m => m.relpath === f.module_relpath);
                if (!targetMod) {
                    targetMod = subj.modules[0];
                }
                if (!targetMod) {
                    targetMod = {
                        title: f.module_title || 'Modulo Extra',
                        relpath: f.module_relpath || subj.relpath,
                        modnum: f.modnum || '',
                        target_sectionnum: -1,
                        enabled: true,
                        expanded: false,
                        activities: []
                    };
                    subj.modules.push(targetMod);
                }

                // Avoid duplicate insertion of same relpath.
                if (targetMod.activities.some(a => a.relpath === f.relpath)) {
                    return;
                }

                const cleanfile = f.filename.replace(/\.[^.]+$/, '').replace(/_/g, ' ').trim();
                const cleanfolder = (f.foldername || '').replace(/_/g, ' ').trim();
                let actname = cleanfile;
                if (g.title_rule === 'part') {
                    actname = f.partnum ? ('parte ' + f.partnum) : cleanfile;
                } else if (g.title_rule === 'folder') {
                    actname = cleanfolder || cleanfile;
                } else if (g.title_rule === 'test_pattern') {
                    actname = ('test ' + subj.title.toLowerCase() + (f.modnum ? ' modulo ' + f.modnum : '') + (f.partnum ? ' parte ' + f.partnum : '')).trim();
                } else if (g.title_rule === 'custom_pattern' && g.custom_title) {
                    actname = g.custom_title
                        .replace(/\{materia\}/g, subj.title)
                        .replace(/\{modulo\}/g, f.modnum || '1')
                        .replace(/\{parte\}/g, f.partnum || '1')
                        .replace(/\{file\}/g, cleanfile)
                        .replace(/\{cartella\}/g, cleanfolder);
                }

                targetMod.activities.push({
                    type: g.category || 'other',
                    modtype: g.modtype || 'resource',
                    storage: g.storage || 'linked',
                    name: actname,
                    filename: f.filename,
                    relpath: f.relpath,
                    enabled: true
                });
            });
        });
        subj.extra_applied = true;
        renderSelectedPlan();
    }

    function findCourseSectionInfo(secnum) {
        if (!targetCourseStructure || !targetCourseStructure.sections) return null;
        for (const sec of targetCourseStructure.sections) {
            if (String(sec.sectionnum) === String(secnum)) return { type: 'section', data: sec };
            for (const sub of (sec.subsections || [])) {
                if (String(sub.sectionnum) === String(secnum)) return { type: 'subsection', data: sub, parent: sec };
            }
        }
        return null;
    }

    function buildTargetDestinationSelect(currentVal, specialOptions, maxWidth) {
        const sel = document.createElement('select');
        sel.className = 'form-control form-control-sm';
        sel.style.maxWidth = maxWidth || '240px';
        specialOptions.forEach(function(sp) {
            const o = document.createElement('option');
            o.value = String(sp.value);
            o.textContent = sp.label;
            if (String(currentVal) === String(sp.value)) o.selected = true;
            sel.appendChild(o);
        });
        if (targetCourseStructure && targetCourseStructure.sections) {
            targetCourseStructure.sections.forEach(function(sec) {
                const grp = document.createElement('optgroup');
                grp.label = sec.name;
                const secOpt = document.createElement('option');
                secOpt.value = String(sec.sectionnum);
                secOpt.textContent = 'Nella sezione: ' + sec.name;
                if (String(currentVal) === String(sec.sectionnum)) secOpt.selected = true;
                grp.appendChild(secOpt);
                (sec.subsections || []).forEach(function(sub) {
                    const subOpt = document.createElement('option');
                    subOpt.value = String(sub.sectionnum);
                    subOpt.textContent = '↳ Modulo: ' + sub.name;
                    if (String(currentVal) === String(sub.sectionnum)) subOpt.selected = true;
                    grp.appendChild(subOpt);
                });
                sel.appendChild(grp);
            });
        }
        return sel;
    }

    function buildPositionSelect(targetSecNum, curPos, curBeforeCmid, includeInherit, onChange) {
        const sel = document.createElement('select');
        sel.className = 'form-control form-control-sm';
        sel.style.maxWidth = '210px';

        const addOpt = function(val, label, selected) {
            const o = document.createElement('option');
            o.value = val;
            o.textContent = label;
            if (selected) o.selected = true;
            sel.appendChild(o);
        };

        if (includeInherit) {
            addOpt('inherit', 'Posizione: dal modulo', !curPos);
        }
        addOpt('end', 'Alla fine', curPos === 'end' || (!includeInherit && !curPos));
        addOpt('start', "All'inizio", curPos === 'start');

        if (targetSecNum >= 0) {
            const info = findCourseSectionInfo(targetSecNum);
            if (info && info.data) {
                const acts = info.data.activities || [];
                acts.forEach(function(a) {
                    const val = 'before:' + a.cmid;
                    addOpt(val, 'Prima di: ' + a.name, curPos === 'before' && String(curBeforeCmid) === String(a.cmid));
                });
                if (info.type === 'section' && info.data.subsections) {
                    info.data.subsections.forEach(function(sub) {
                        if (sub.cmid) {
                            const val = 'before:' + sub.cmid;
                            addOpt(val, 'Prima del modulo: ' + sub.name, curPos === 'before' && String(curBeforeCmid) === String(sub.cmid));
                        }
                    });
                }
            }
        }

        sel.onchange = function() {
            const v = this.value;
            if (v === 'inherit') {
                onChange('', 0);
            } else if (v.indexOf('before:') === 0) {
                onChange('before', parseInt(v.slice(7), 10) || 0);
            } else {
                onChange(v, 0);
            }
        };
        return sel;
    }

    function getActivityDuplicateInfo(act, effectiveSecNum, planRefCounts) {
        const isUpdate = (getActionMode() === 'update');
        const reasons = [];
        const normRef = String(act.relpath || '').replace(/\\/g, '/').replace(/^\/+/, '');

        if (normRef && planRefCounts[normRef] > 1) {
            reasons.push('Duplicato nel piano selezionato (' + planRefCounts[normRef] + 'x)');
        }

        if (isUpdate && targetCourseStructure) {
            const refsMap = targetCourseStructure.existing_refs || {};
            const hashesMap = targetCourseStructure.existing_hashes || {};
            if (normRef && refsMap[normRef] && refsMap[normRef].length > 0) {
                reasons.push('Già presente nel corso (percorso repository): ' + refsMap[normRef].slice(0, 2).join('; '));
            } else if (act.hash && hashesMap[act.hash] && hashesMap[act.hash].length > 0) {
                reasons.push('Già presente nel corso (identico contenuto file): ' + hashesMap[act.hash].slice(0, 2).join('; '));
            } else if (effectiveSecNum >= 0) {
                const info = findCourseSectionInfo(effectiveSecNum);
                if (info && info.data && info.data.activities) {
                    const actNameLower = String(act.name || '').trim().toLowerCase();
                    const actFileLower = String(act.filename || '').trim().toLowerCase();
                    const match = info.data.activities.find(function(ea) {
                        if (actNameLower && String(ea.name || '').trim().toLowerCase() === actNameLower) return true;
                        if (actFileLower && Array.isArray(ea.filenames) && ea.filenames.some(fn => String(fn).toLowerCase() === actFileLower)) return true;
                        return false;
                    });
                    if (match) {
                        reasons.push('Risorsa simile già presente in questa destinazione: "' + match.name + '"');
                    }
                }
            }
        }
        return reasons;
    }

    function renderSelectedPlan() {
        summaryBadge.textContent = selectedPlan.length + (selectedPlan.length === 1 ? ' materia' : ' materie');
        const isUpdate = (getActionMode() === 'update');

        if (selectedPlan.length === 0) {
            selectedContainer.innerHTML = '<div class="text-muted text-center py-3">Nessuna cartella selezionata. Seleziona una modalità e poi una cartella dall\'albero sopra.</div>';
            return;
        }

        // Precompute refpath counts in current plan and duplicate stats.
        const planRefCounts = {};
        selectedPlan.forEach(function(subj) {
            (subj.modules || []).forEach(function(mod) {
                (mod.activities || []).forEach(function(act) {
                    if (!act.enabled) return;
                    const nr = String(act.relpath || '').replace(/\\/g, '/').replace(/^\/+/, '');
                    if (nr) planRefCounts[nr] = (planRefCounts[nr] || 0) + 1;
                });
            });
        });

        let totalEnabledDups = 0;
        const dupDetails = [];
        selectedPlan.forEach(function(subj) {
            (subj.modules || []).forEach(function(mod) {
                let modDups = 0;
                (mod.activities || []).forEach(function(act) {
                    const actDestVal = (act.target_sectionnum !== undefined && act.target_sectionnum >= 0) ? act.target_sectionnum : -3;
                    const effSec = (actDestVal >= 0) ? actDestVal : (mod.target_sectionnum >= 0 ? mod.target_sectionnum : (subj.target_sectionnum >= 0 ? subj.target_sectionnum : -1));
                    const reasons = getActivityDuplicateInfo(act, effSec, planRefCounts);
                    act._dupReasons = reasons;
                    if (reasons.length > 0 && act.enabled) {
                        modDups++;
                        totalEnabledDups++;
                        if (dupDetails.length < 4) dupDetails.push(act.name + ' (' + act.filename + ')');
                    }
                });
                mod._dupCount = modDups;
            });
        });

        selectedContainer.innerHTML = '';

        if (totalEnabledDups > 0) {
            const dupBar = document.createElement('div');
            dupBar.className = 'alert alert-warning d-flex justify-content-between align-items-center flex-wrap mb-2 py-2';
            const leftMsg = document.createElement('div');
            leftMsg.innerHTML = '<strong>⚠ Avviso duplicati:</strong> rilevati <strong>' + totalEnabledDups + '</strong> file/risorse già presenti nel corso selezionato o duplicati nel piano' +
                (dupDetails.length ? ' <small class="text-muted">(es. ' + escHtml(dupDetails.join(', ')) + ')</small>' : '') + '.';
            const uncheckBtn = document.createElement('button');
            uncheckBtn.type = 'button';
            uncheckBtn.className = 'btn btn-sm btn-warning font-weight-bold';
            uncheckBtn.textContent = 'Deseleziona risorse già presenti';
            uncheckBtn.onclick = function() {
                const seenRefs = {};
                selectedPlan.forEach(function(subj) {
                    (subj.modules || []).forEach(function(mod) {
                        (mod.activities || []).forEach(function(act) {
                            const nr = String(act.relpath || '').replace(/\\/g, '/').replace(/^\/+/, '');
                            const inCourse = isUpdate && targetCourseStructure && act._dupReasons && act._dupReasons.some(r => r.indexOf('Già presente') === 0 || r.indexOf('Risorsa simile') === 0);
                            if (inCourse) {
                                act.enabled = false;
                            } else if (nr && seenRefs[nr]) {
                                act.enabled = false;
                            } else if (nr && act.enabled) {
                                seenRefs[nr] = true;
                            }
                        });
                    });
                });
                renderSelectedPlan();
            };
            dupBar.appendChild(leftMsg);
            dupBar.appendChild(uncheckBtn);
            selectedContainer.appendChild(dupBar);
        }
        selectedPlan.forEach(function(subj, sIdx) {
            const card = document.createElement('div');
            card.className = 'cg-sel-card';

            const header = document.createElement('div');
            header.className = 'cg-sel-header';

            const expBtn = document.createElement('button');
            expBtn.type = 'button';
            expBtn.className = 'btn btn-sm btn-outline-secondary';
            expBtn.textContent = subj.expanded ? '▼' : '▶';
            expBtn.onclick = function() { subj.expanded = !subj.expanded; renderSelectedPlan(); };

            const titleInput = document.createElement('input');
            titleInput.type = 'text';
            titleInput.className = 'form-control form-control-sm font-weight-bold';
            titleInput.value = subj.title;
            titleInput.style.maxWidth = '280px';
            titleInput.oninput = function() { subj.title = this.value; };

            const pathTag = document.createElement('small');
            pathTag.className = 'text-muted flex-grow-1';
            pathTag.textContent = subj.relpath + ' (' + subj.modules.length + ' moduli)' + (subj.from_cache ? ' • cache' : '');

            header.appendChild(expBtn);
            header.appendChild(titleInput);
            header.appendChild(pathTag);

            if (isUpdate && targetCourseStructure && targetCourseStructure.sections) {
                const secSel = document.createElement('select');
                secSel.className = 'form-control form-control-sm';
                secSel.style.maxWidth = '250px';
                const newOpt = document.createElement('option');
                newOpt.value = '-1';
                newOpt.textContent = '+ Nuova sezione (Materia) in fondo';
                secSel.appendChild(newOpt);
                targetCourseStructure.sections.forEach(function(sec) {
                    if (sec.sectionnum > 0) {
                        const posOpt = document.createElement('option');
                        posOpt.value = 'newpos:' + sec.sectionnum;
                        posOpt.textContent = '+ Nuova sezione prima di: ' + sec.name;
                        if (subj.target_sectionnum === -1 && String(subj.target_position) === String(sec.sectionnum)) posOpt.selected = true;
                        secSel.appendChild(posOpt);
                    }
                });
                targetCourseStructure.sections.forEach(function(sec) {
                    const o = document.createElement('option');
                    o.value = String(sec.sectionnum);
                    o.textContent = 'In sezione: ' + sec.name;
                    if (String(subj.target_sectionnum) === String(sec.sectionnum)) o.selected = true;
                    secSel.appendChild(o);
                });
                secSel.onchange = function() {
                    if (this.value.indexOf('newpos:') === 0) {
                        subj.target_sectionnum = -1;
                        subj.target_position = parseInt(this.value.slice(7), 10) || 0;
                    } else {
                        subj.target_sectionnum = parseInt(this.value, 10);
                        subj.target_position = 0;
                    }
                    renderSelectedPlan();
                };
                header.appendChild(secSel);
            }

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

            const bulkAutoBtn = document.createElement('button');
            bulkAutoBtn.type = 'button';
            bulkAutoBtn.className = 'btn btn-sm btn-outline-secondary';
            bulkAutoBtn.textContent = '⚡ Titoli auto';
            bulkAutoBtn.title = 'Genera localmente i titoli di tutti i moduli abilitati dalle dispense PDF / sottocartelle (senza AI esterna)';
            bulkAutoBtn.onclick = function() { generateAllModuleTitles(subj, 'local', bulkAutoBtn); };

            const bulkLlmBtn = document.createElement('button');
            bulkLlmBtn.type = 'button';
            bulkLlmBtn.className = llmConfigured ? 'btn btn-sm btn-outline-info' : 'btn btn-sm btn-outline-secondary';
            bulkLlmBtn.textContent = '✨ Titoli AI';
            bulkLlmBtn.title = llmConfigured
                ? 'Genera i titoli di tutti i moduli abilitati con LLM dalle prime righe delle dispense PDF'
                : 'Richiede configurazione provider LLM o Moodle AI in Impostazioni';
            bulkLlmBtn.onclick = function() { generateAllModuleTitles(subj, 'llm', bulkLlmBtn); };

            const remBtn = document.createElement('button');
            remBtn.type = 'button';
            remBtn.className = 'btn btn-sm btn-outline-danger';
            remBtn.textContent = '✕';
            remBtn.onclick = function() { selectedPlan.splice(sIdx, 1); renderSelectedPlan(); };

            header.appendChild(bulkAutoBtn);
            if (llmEnabled) {
                header.appendChild(bulkLlmBtn);
            }
            header.appendChild(upBtn);
            header.appendChild(downBtn);
            header.appendChild(remBtn);
            card.appendChild(header);

            if (subj.expanded) {
                const body = document.createElement('div');
                body.className = 'py-1';

                // Extra non-standard files warning (Standard mode).
                if (subj.extra_groups && subj.extra_groups.length > 0 && !subj.extra_applied) {
                    const extraBox = document.createElement('div');
                    extraBox.className = 'cg-extra-box';

                    const totalExtra = subj.extra_groups.reduce((acc, g) => acc + g.count, 0);
                    const topRow = document.createElement('div');
                    topRow.className = 'd-flex justify-content-between align-items-center flex-wrap mb-2';
                    topRow.innerHTML = '<div><strong>⚠ File non previsti dallo standard rilevati:</strong> ' + subj.extra_groups.length + ' gruppi (' + totalExtra + ' file totali)</div>';

                    const ignLabel = document.createElement('label');
                    ignLabel.className = 'mb-0 font-weight-bold';
                    const ignChk = document.createElement('input');
                    ignChk.type = 'checkbox';
                    ignChk.className = 'mr-1';
                    ignChk.checked = !!subj.ignore_all_extra;
                    ignChk.onchange = function() {
                        subj.ignore_all_extra = this.checked;
                        renderSelectedPlan();
                    };
                    ignLabel.appendChild(ignChk);
                    ignLabel.appendChild(document.createTextNode('Ignora tutti i file non previsti'));
                    topRow.appendChild(ignLabel);
                    extraBox.appendChild(topRow);

                    if (!subj.ignore_all_extra) {
                        const tblWrap = document.createElement('div');
                        tblWrap.className = 'table-responsive';
                        const tbl = document.createElement('table');
                        tbl.className = 'table table-sm table-bordered bg-white mb-2';
                        tbl.innerHTML = '<thead class="thead-light"><tr><th>Gruppo file</th><th>Azione</th><th>Componente Moodle</th><th>Link / Incorpora</th><th>Regola titolo</th></tr></thead>';
                        const tb = document.createElement('tbody');
                        subj.extra_groups.forEach(function(g) {
                            const tr = document.createElement('tr');
                            tr.innerHTML = buildGroupRowHtml(g, 'cg-ext');
                            tb.appendChild(tr);
                        });
                        tbl.appendChild(tb);
                        tblWrap.appendChild(tbl);
                        extraBox.appendChild(tblWrap);

                        tb.addEventListener('change', function(e) {
                            const key = e.target.getAttribute('data-key');
                            const g = subj.extra_groups.find(x => x.key === key);
                            if (!g) return;
                            if (e.target.classList.contains('cg-ext-action')) g.action = e.target.value;
                            if (e.target.classList.contains('cg-ext-modtype')) g.modtype = e.target.value;
                            if (e.target.classList.contains('cg-ext-storage')) g.storage = e.target.value;
                            if (e.target.classList.contains('cg-ext-trule')) {
                                g.title_rule = e.target.value;
                                const inp = tb.querySelector('.cg-ext-customtitle[data-key="' + CSS.escape(key) + '"]');
                                if (inp) inp.style.display = (g.title_rule === 'custom_pattern') ? '' : 'none';
                            }
                        });
                        tb.addEventListener('input', function(e) {
                            if (e.target.classList.contains('cg-ext-customtitle')) {
                                const key = e.target.getAttribute('data-key');
                                const g = subj.extra_groups.find(x => x.key === key);
                                if (g) g.custom_title = e.target.value;
                            }
                        });

                        const applyExtraBtn = document.createElement('button');
                        applyExtraBtn.type = 'button';
                        applyExtraBtn.className = 'btn btn-sm btn-warning';
                        applyExtraBtn.textContent = 'Aggiungi i gruppi selezionati ai moduli';
                        applyExtraBtn.onclick = function() { applyExtraGroupsToSubject(subj); };
                        extraBox.appendChild(applyExtraBtn);
                    }

                    body.appendChild(extraBox);
                }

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
                    modExp.onclick = function() { mod.expanded = !mod.expanded; renderSelectedPlan(); };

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
                    modInput.style.flex = '1';
                    modInput.style.minWidth = '180px';
                    modInput.placeholder = 'es. Modulo 1 - Titolo argomento';
                    modInput.value = mod.title;
                    modInput.oninput = function() { mod.title = this.value; };
                    mod._inputEl = modInput;

                    const modAutoBtn = document.createElement('button');
                    modAutoBtn.type = 'button';
                    modAutoBtn.className = 'btn btn-sm btn-outline-secondary';
                    modAutoBtn.style.padding = '1px 7px';
                    modAutoBtn.textContent = '⚡ Auto';
                    modAutoBtn.title = 'Genera titolo localmente dalle dispense PDF / sottocartelle';
                    modAutoBtn.onclick = function() { generateSingleModuleTitle(subj, mod, 'local', modAutoBtn); };

                    const modLlmBtn = document.createElement('button');
                    modLlmBtn.type = 'button';
                    modLlmBtn.className = llmConfigured ? 'btn btn-sm btn-outline-info' : 'btn btn-sm btn-outline-secondary';
                    modLlmBtn.style.padding = '1px 7px';
                    modLlmBtn.textContent = '✨ AI';
                    modLlmBtn.title = llmConfigured
                        ? 'Genera titolo con LLM dalle prime righe delle dispense PDF'
                        : 'Richiede configurazione provider LLM o Moodle AI in Impostazioni';
                    modLlmBtn.onclick = function() { generateSingleModuleTitle(subj, mod, 'llm', modLlmBtn); };

                    modHeader.appendChild(modExp);
                    modHeader.appendChild(modChk);
                    modHeader.appendChild(modLabel);
                    modHeader.appendChild(modInput);
                    modHeader.appendChild(modAutoBtn);
                    if (llmEnabled) {
                        modHeader.appendChild(modLlmBtn);
                    }

                    if (isUpdate && targetCourseStructure && targetCourseStructure.sections) {
                        const modTargetSel = buildTargetDestinationSelect(
                            mod.target_sectionnum !== undefined ? mod.target_sectionnum : -1,
                            [
                                { value: -1, label: '+ Nuova sottosezione (Modulo)' },
                                { value: -2, label: 'Direttamente nella sezione sopra' },
                            ],
                            '235px'
                        );
                        modTargetSel.title = 'Scegli in quale sezione o modulo esistente inserire questo modulo';
                        modTargetSel.onchange = function() {
                            mod.target_sectionnum = parseInt(this.value, 10);
                            mod.position = 'end';
                            mod.before_cmid = 0;
                            renderSelectedPlan();
                        };
                        modHeader.appendChild(modTargetSel);

                        const effectiveModSec = (mod.target_sectionnum >= 0) ? mod.target_sectionnum : (subj.target_sectionnum >= 0 ? subj.target_sectionnum : -1);
                        const modPosSel = buildPositionSelect(
                            effectiveModSec,
                            mod.position || 'end',
                            mod.before_cmid || 0,
                            false,
                            function(pos, bcmid) {
                                mod.position = pos;
                                mod.before_cmid = bcmid;
                            }
                        );
                        modPosSel.title = 'Posizione di inserimento nella sezione/modulo di destinazione';
                        modHeader.appendChild(modPosSel);
                    }

                    if (mod._dupCount > 0) {
                        const dupModBadge = document.createElement('span');
                        dupModBadge.className = 'badge badge-warning bg-warning text-dark';
                        dupModBadge.textContent = '⚠ ' + mod._dupCount + ' già presenti';
                        modHeader.appendChild(dupModBadge);
                    }

                    const actCount = document.createElement('small');
                    actCount.className = 'text-muted text-nowrap';
                    actCount.textContent = mod.activities.length + ' attività';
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
                            actChk.onchange = function() {
                                act.enabled = this.checked;
                                renderSelectedPlan();
                            };

                            const badge = document.createElement('span');
                            badge.className = 'cg-badge cg-badge-' + (act.type || 'other');
                            badge.textContent = act.filename;

                            const modSel = document.createElement('select');
                            modSel.className = 'form-control form-control-sm';
                            modSel.style.maxWidth = '185px';
                            Object.keys(availableMods).forEach(function(mkey) {
                                const o = document.createElement('option');
                                o.value = mkey;
                                o.textContent = availableMods[mkey];
                                if ((act.modtype || 'resource') === mkey) o.selected = true;
                                modSel.appendChild(o);
                            });
                            modSel.onchange = function() { act.modtype = this.value; };

                            const storSel = document.createElement('select');
                            storSel.className = 'form-control form-control-sm';
                            storSel.style.maxWidth = '130px';
                            [['linked', 'Linkato'], ['embedded', 'Incorporato']].forEach(function(pair) {
                                const o = document.createElement('option');
                                o.value = pair[0];
                                o.textContent = pair[1];
                                if ((act.storage || 'linked') === pair[0]) o.selected = true;
                                storSel.appendChild(o);
                            });
                            storSel.onchange = function() { act.storage = this.value; };

                            const actInput = document.createElement('input');
                            actInput.type = 'text';
                            actInput.className = 'form-control form-control-sm';
                            actInput.style.flex = '1';
                            actInput.style.minWidth = '180px';
                            actInput.value = act.name;
                            actInput.oninput = function() { act.name = this.value; };

                            row.appendChild(actChk);
                            row.appendChild(badge);
                            if (act._dupReasons && act._dupReasons.length > 0 && act.enabled) {
                                const dupBadge = document.createElement('span');
                                dupBadge.className = 'badge badge-warning bg-warning text-dark';
                                dupBadge.title = act._dupReasons.join(' | ');
                                dupBadge.textContent = '⚠ Già presente';
                                row.appendChild(dupBadge);
                            }
                            row.appendChild(modSel);
                            row.appendChild(storSel);
                            row.appendChild(actInput);

                            if (isUpdate && targetCourseStructure && targetCourseStructure.sections) {
                                const actDestVal = (act.target_sectionnum !== undefined && act.target_sectionnum >= 0) ? act.target_sectionnum : -3;
                                const actDestSel = buildTargetDestinationSelect(
                                    actDestVal,
                                    [{ value: -3, label: 'Destinazione: dal modulo' }],
                                    '210px'
                                );
                                actDestSel.title = 'Scegli una sezione o modulo specifico per questa singola risorsa';
                                actDestSel.onchange = function() {
                                    act.target_sectionnum = parseInt(this.value, 10);
                                    if (act.target_sectionnum < 0) {
                                        act.position = '';
                                        act.before_cmid = 0;
                                    } else if (!act.position) {
                                        act.position = 'end';
                                    }
                                    renderSelectedPlan();
                                };
                                row.appendChild(actDestSel);

                                const effectiveActSec = (actDestVal >= 0) ? actDestVal : (mod.target_sectionnum >= 0 ? mod.target_sectionnum : (subj.target_sectionnum >= 0 ? subj.target_sectionnum : -1));
                                const actPosSel = buildPositionSelect(
                                    effectiveActSec,
                                    act.position || '',
                                    act.before_cmid || 0,
                                    true,
                                    function(pos, bcmid) {
                                        act.position = pos;
                                        act.before_cmid = bcmid;
                                    }
                                );
                                actPosSel.title = 'Posizione della risorsa nella sezione/modulo';
                                row.appendChild(actPosSel);
                            }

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

    async function requestModuleTitle(subj, mod, mode) {
        const minimalActs = (mod.activities || []).map(function(a) {
            return { type: a.type || '', filename: a.filename || '', relpath: a.relpath || '' };
        });
        return await fetchJson({
            action: 'genmodtitle',
            mode: mode,
            subject: subj.title || '',
            modtitle: mod.title || '',
            modnum: mod.modnum || '',
            modrelpath: mod.relpath || '',
            activities_json: JSON.stringify(minimalActs)
        });
    }

    async function generateSingleModuleTitle(subj, mod, mode, btnEl) {
        const origText = btnEl.textContent;
        btnEl.disabled = true;
        btnEl.textContent = '…';
        try {
            const resp = await requestModuleTitle(subj, mod, mode);
            if (resp.ok && resp.title) {
                mod.title = resp.title;
                if (mod._inputEl) {
                    mod._inputEl.value = resp.title;
                }
                btnEl.textContent = '✓';
                setTimeout(function() { btnEl.textContent = origText; }, 1200);
            } else {
                btnEl.textContent = origText;
                if (resp && resp.not_configured) {
                    if (confirm((resp.error || 'LLM non configurato.') + '\n\nVuoi aprire le Impostazioni di Course Generator?')) {
                        window.location.href = settingsUrl;
                    }
                } else {
                    alert((resp && resp.error) ? resp.error : 'Impossibile generare il titolo del modulo.');
                }
            }
        } catch (err) {
            btnEl.textContent = origText;
            alert('Errore di rete durante la generazione del titolo.');
        }
        btnEl.disabled = false;
    }

    async function generateAllModuleTitles(subj, mode, btnEl) {
        const mods = (subj.modules || []).filter(m => m.enabled);
        if (mods.length === 0) {
            alert('Nessun modulo abilitato in questa materia.');
            return;
        }
        const origText = btnEl.textContent;
        btnEl.disabled = true;
        let okCount = 0;
        for (let i = 0; i < mods.length; i++) {
            btnEl.textContent = (i + 1) + '/' + mods.length + '…';
            try {
                const resp = await requestModuleTitle(subj, mods[i], mode);
                if (resp.ok && resp.title) {
                    mods[i].title = resp.title;
                    if (mods[i]._inputEl) {
                        mods[i]._inputEl.value = resp.title;
                    }
                    okCount++;
                } else if (resp && resp.not_configured) {
                    btnEl.textContent = origText;
                    btnEl.disabled = false;
                    if (confirm((resp.error || 'LLM non configurato.') + '\n\nVuoi aprire le Impostazioni di Course Generator?')) {
                        window.location.href = settingsUrl;
                    }
                    return;
                }
            } catch (err) {}
        }
        btnEl.textContent = '✓ (' + okCount + '/' + mods.length + ')';
        btnEl.disabled = false;
        setTimeout(function() { btnEl.textContent = origText; }, 2000);
    }

    formEl.addEventListener('submit', function(e) {
        const mode = getActionMode();
        if (selectedPlan.length === 0) {
            e.preventDefault();
            alert('Seleziona almeno una cartella o modulo prima di procedere.');
            return;
        }
        if (mode === 'create' && !document.getElementById('cg-coursename').value.trim()) {
            e.preventDefault();
            alert('Inserisci il nome del corso.');
            return;
        }
        if (mode === 'update' && (!targetCourseSelect || parseInt(targetCourseSelect.value, 10) <= 0)) {
            e.preventDefault();
            alert('Seleziona un corso esistente da aggiornare.');
            return;
        }
        let dupCount = 0;
        selectedPlan.forEach(function(s) {
            (s.modules || []).forEach(function(m) {
                if (!m.enabled) return;
                (m.activities || []).forEach(function(a) {
                    if (a.enabled && a._dupReasons && a._dupReasons.length > 0) dupCount++;
                });
            });
        });
        if (dupCount > 0) {
            if (!confirm('Attenzione: ci sono ' + dupCount + ' risorse già presenti nel corso o duplicate nel piano selezionato. Vuoi inserirle comunque (oppure annulla e usa "Deseleziona risorse già presenti")?')) {
                e.preventDefault();
                return;
            }
        }
        planInput.value = JSON.stringify(selectedPlan);
    });
})();
</script>
<?php

echo $OUTPUT->footer();
