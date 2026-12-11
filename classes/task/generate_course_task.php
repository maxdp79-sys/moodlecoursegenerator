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
 * Ad-hoc background task for creating or updating a Moodle course from a planned folder tree.
 *
 * @package    local_coursegenerator
 * @copyright  2026 maxdp79-sys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegenerator\task;

defined('MOODLE_INTERNAL') || die();

class generate_course_task extends \core\task\adhoc_task {

    public function get_name(): string {
        return get_string('pluginname', 'local_coursegenerator');
    }

    public function execute(): void {
        global $DB, $CFG, $USER;

        require_once($CFG->dirroot . '/local/coursegenerator/classes/manager.php');

        \core_php_time_limit::raise(0);
        raise_memory_limit(MEMORY_HUGE);

        $data = $this->get_custom_data();
        if (empty($data) || empty($data->jobid)) {
            return;
        }

        $jobid = (int)$data->jobid;
        $job = $DB->get_record('local_coursegenerator_jobs', ['id' => $jobid]);
        if (!$job) {
            return;
        }

        $userid = (int)($data->userid ?? $job->userid ?? 0);
        if (empty($USER->id) || (int)$USER->id !== $userid) {
            $user = $userid > 0 ? $DB->get_record('user', ['id' => $userid, 'deleted' => 0]) : null;
            if (!$user) {
                $user = get_admin();
            }
            if ($user) {
                \core\cron::setup_user($user);
            }
        }

        $actionmode = (string)($data->actionmode ?? $job->actionmode ?? 'create');
        $startmsg = ($actionmode === 'update') ? 'Avvio aggiornamento corso esistente...' : 'Avvio creazione corso...';

        $DB->update_record('local_coursegenerator_jobs', (object)[
            'id' => $jobid,
            'status' => 'running',
            'progress_message' => $startmsg,
            'timemodified' => time(),
        ]);

        $subjectsplan = json_decode((string)$data->planjson, true);
        if (!is_array($subjectsplan)) {
            $DB->update_record('local_coursegenerator_jobs', (object)[
                'id' => $jobid,
                'status' => 'failed',
                'error_message' => 'Dati del piano corso non validi.',
                'timemodified' => time(),
            ]);
            return;
        }

        $lastupdate = 0;
        $progresscb = function(int $processed, string $message) use ($DB, $jobid, &$lastupdate): void {
            $now = time();
            if ($now - $lastupdate >= 1 || $processed === 0) {
                $DB->update_record('local_coursegenerator_jobs', (object)[
                    'id' => $jobid,
                    'processed_items' => $processed,
                    'progress_message' => \core_text::substr($message, 0, 250),
                    'timemodified' => $now,
                ]);
                $lastupdate = $now;
            }
        };

        if ($actionmode === 'update') {
            $targetcourseid = (int)($data->targetcourseid ?? $job->courseid ?? 0);
            $res = \local_coursegenerator_manager::update_course_from_plan(
                $targetcourseid,
                $subjectsplan,
                (string)$data->repopath,
                $progresscb
            );
        } else {
            $res = \local_coursegenerator_manager::create_course_from_plan(
                (string)$data->coursename,
                (string)($data->shortname ?? ''),
                (int)($data->categoryid ?? 0),
                (string)($data->courseformat ?? 'topics'),
                $subjectsplan,
                (string)$data->repopath,
                $progresscb
            );
        }

        if (!empty($res['success'])) {
            $verb = ($actionmode === 'update') ? 'Aggiornamento completato' : 'Completato';
            $msg = "{$verb}: {$res['modules_created']} moduli aggiunti, {$res['files_processed']} attività inserite.";
            if (!empty($res['messages'])) {
                $msg .= ' Avvisi: ' . implode(' | ', $res['messages']);
            }
            $DB->update_record('local_coursegenerator_jobs', (object)[
                'id' => $jobid,
                'courseid' => (int)$res['courseid'],
                'status' => 'completed',
                'processed_items' => (int)$res['files_processed'],
                'progress_message' => \core_text::substr($msg, 0, 250),
                'timemodified' => time(),
            ]);
        } else {
            $err = !empty($res['messages']) ? implode("\n", $res['messages']) : 'Errore sconosciuto';
            $DB->update_record('local_coursegenerator_jobs', (object)[
                'id' => $jobid,
                'courseid' => !empty($res['courseid']) ? (int)$res['courseid'] : null,
                'status' => 'failed',
                'progress_message' => ($actionmode === 'update') ? 'Aggiornamento fallito' : 'Creazione fallita',
                'error_message' => $err,
                'timemodified' => time(),
            ]);
        }
    }
}
