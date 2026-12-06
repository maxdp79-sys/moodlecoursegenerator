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
 * AJAX endpoint for directory browsing and background job polling.
 *
 * @package    local_coursegenerator
 * @copyright  2026 Massimo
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
    $data = local_coursegenerator_manager::inspect_folder($repopath, $relpath);
    if (isset($data['error'])) {
        echo json_encode(['ok' => false, 'error' => $data['error']]);
    } else {
        echo json_encode(['ok' => true, 'data' => $data]);
    }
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

echo json_encode(['ok' => false, 'error' => 'Azione non valida']);
