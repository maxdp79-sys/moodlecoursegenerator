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
 * AJAX endpoint for directory browsing, discovery scanning, drafts, course structure, and job polling.
 *
 * @package    local_coursegenerator
 * @copyright  2026 maxdp79-sys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/manager.php');

require_login();
$context = context_system::instance();
require_capability('local/coursegenerator:manage', $context);
require_sesskey();

$action = required_param('action', PARAM_ALPHA);
$relpath = optional_param('path', '', PARAM_RAW);
$forcerescan = optional_param('force', 0, PARAM_INT) === 1;

$repopath = get_config('local_coursegenerator', 'repopath');
if (empty($repopath)) {
    $repopath = '/var/moodledata/repository/amcr';
}

header('Content-Type: application/json; charset=utf-8');

if ($action === 'listdir') {
    $dirs = local_coursegenerator_manager::list_directory($repopath, $relpath);
    echo json_encode(['ok' => true, 'dirs' => $dirs]);
    exit;
}

if ($action === 'inspect') {
    $data = local_coursegenerator_manager::inspect_folder($repopath, $relpath, $forcerescan);
    if (isset($data['error'])) {
        echo json_encode(['ok' => false, 'error' => $data['error']]);
    } else {
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    exit;
}

if ($action === 'discover') {
    $role = optional_param('role', 'auto', PARAM_ALPHA);
    $data = local_coursegenerator_manager::discover_folder($repopath, $relpath, $role, $forcerescan);
    if (isset($data['error'])) {
        echo json_encode(['ok' => false, 'error' => $data['error']]);
    } else {
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    exit;
}

if ($action === 'buildplan') {
    $role = optional_param('role', 'subject', PARAM_ALPHA);
    $rulesjson = optional_param('rules_json', '[]', PARAM_RAW);
    $rules = json_decode($rulesjson, true);
    if (!is_array($rules)) {
        $rules = [];
    }
    $data = local_coursegenerator_manager::build_plan_from_discovery($repopath, $relpath, $role, $rules);
    if (isset($data['error'])) {
        echo json_encode(['ok' => false, 'error' => $data['error']]);
    } else {
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    exit;
}

if ($action === 'coursestructure') {
    $courseid = required_param('courseid', PARAM_INT);
    $data = local_coursegenerator_manager::get_course_structure($courseid);
    if (isset($data['error'])) {
        echo json_encode(['ok' => false, 'error' => $data['error']]);
    } else {
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    exit;
}

if ($action === 'savedraft') {
    $draftjson = optional_param('draft_json', '', PARAM_RAW);
    $draft = json_decode($draftjson, true);
    if (!is_array($draft)) {
        echo json_encode(['ok' => false, 'error' => 'Bozza non valida']);
        exit;
    }
    $ok = local_coursegenerator_manager::save_user_draft((int)$USER->id, $draft);
    echo json_encode(['ok' => $ok, 'saved_at' => userdate(time(), '%d/%m/%Y %H:%M')]);
    exit;
}

if ($action === 'loaddraft') {
    $draft = local_coursegenerator_manager::load_user_draft((int)$USER->id, $repopath);
    echo json_encode(['ok' => true, 'draft' => $draft]);
    exit;
}

if ($action === 'deletedraft') {
    local_coursegenerator_manager::delete_user_draft((int)$USER->id);
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'jobs') {
    $records = local_coursegenerator_manager::get_recent_jobs(10);
    $jobs = [];
    foreach ($records as $r) {
        $pct = ($r->total_items > 0) ? min(100, (int)round(($r->processed_items / $r->total_items) * 100)) : 0;
        if ($r->status === 'completed') {
            $pct = 100;
        }
        $jobs[] = [
            'id' => (int)$r->id,
            'actionmode' => $r->actionmode ?? 'create',
            'coursename' => $r->coursename,
            'courseid' => $r->courseid ? (int)$r->courseid : null,
            'courseurl' => $r->courseid ? (new moodle_url('/course/view.php', ['id' => (int)$r->courseid]))->out(false) : null,
            'backupurl' => $r->courseid ? (new moodle_url('/backup/backup.php', ['id' => (int)$r->courseid]))->out(false) : null,
            'status' => $r->status,
            'total_items' => (int)$r->total_items,
            'processed_items' => (int)$r->processed_items,
            'percent' => $pct,
            'progress_message' => (string)$r->progress_message,
            'error_message' => (string)$r->error_message,
            'timecreated' => userdate($r->timecreated, '%d/%m/%Y %H:%M'),
        ];
    }
    echo json_encode(['ok' => true, 'jobs' => $jobs]);
    exit;
}

if ($action === 'genmodtitle') {
    $mode = optional_param('mode', 'local', PARAM_ALPHA);
    $subject = optional_param('subject', '', PARAM_TEXT);
    $modtitle = optional_param('modtitle', '', PARAM_TEXT);
    $modnum = optional_param('modnum', '', PARAM_RAW);
    $modrelpath = optional_param('modrelpath', '', PARAM_RAW);
    $activitiesjson = optional_param('activities_json', '[]', PARAM_RAW);
    $activities = json_decode($activitiesjson, true);
    if (!is_array($activities)) {
        $activities = [];
    }
    if ($mode === 'llm') {
        $res = local_coursegenerator_manager::generate_module_title_llm(
            $repopath, $subject, $modtitle, (string)$modnum, (string)$modrelpath, $activities
        );
    } else {
        $res = local_coursegenerator_manager::generate_module_title_local(
            $repopath, $subject, $modtitle, (string)$modnum, (string)$modrelpath, $activities
        );
    }
    echo json_encode($res);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Azione non valida']);
