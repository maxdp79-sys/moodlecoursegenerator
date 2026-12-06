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
 * Core course generation and repository inspection manager.
 *
 * @package    local_coursegenerator
 * @copyright  2026 Massimo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

class local_coursegenerator_manager {

    /**
     * Normalize and validate a relative path inside the repository root.
     */
    public static function resolve_safe_path(string $repopath, string $relpath): ?string {
        $realroot = realpath($repopath);
        if ($realroot === false || !is_dir($realroot)) {
            return null;
        }
        $relpath = trim(str_replace('\\', '/', $relpath), '/');
        if ($relpath === '') {
            return $realroot;
        }
        if (strpos($relpath, '..') !== false) {
            return null;
        }
        $full = $realroot . '/' . $relpath;
        $realfull = realpath($full);
        if ($realfull === false) {
            return null;
        }
        if ($realfull !== $realroot && strpos($realfull, $realroot . '/') !== 0) {
            return null;
        }
        return $realfull;
    }

    /**
     * List immediate subdirectories of a repository folder for lazy tree browsing.
     */
    public static function list_directory(string $repopath, string $relpath = ''): array {
        $dir = self::resolve_safe_path($repopath, $relpath);
        if ($dir === null || !is_dir($dir)) {
            return [];
        }

        $relclean = trim(str_replace('\\', '/', $relpath), '/');
        $entries = @scandir($dir);
        if ($entries === false) {
            return [];
        }

        $dirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            if (strtolower($entry) === 'slides') {
                continue;
            }
            $childfull = $dir . '/' . $entry;
            if (!is_dir($childfull)) {
                continue;
            }

            $childrel = ($relclean === '') ? $entry : $relclean . '/' . $entry;
            $haschildren = self::dir_has_subdirectories($childfull);

            $dirs[] = [
                'name' => $entry,
                'relpath' => $childrel,
                'has_children' => $haschildren,
            ];
        }

        usort($dirs, function($a, $b) {
            return strnatcasecmp($a['name'], $b['name']);
        });

        return $dirs;
    }

    /**
     * Check if a directory contains subdirectories (ignoring hidden and 'slides').
     */
    private static function dir_has_subdirectories(string $dir): bool {
        $entries = @scandir($dir);
        if ($entries === false) {
            return false;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.' || strtolower($entry) === 'slides') {
                continue;
            }
            if (is_dir($dir . '/' . $entry)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Map folder slugs to readable Italian subject names, ignoring year folders.
     */
    public static function guess_subject_name(string $relpath): string {
        $map = [
            'mat' => 'Matematica',
            'ita' => 'Italiano',
            'sto' => 'Storia',
            'ing' => 'Inglese',
            'spa' => 'Spagnolo',
            'diritto_economia' => 'Diritto ed Economia',
            'eco_azi' => 'Economia Aziendale',
            'inf' => 'Informatica',
            'sci_terra' => 'Scienze della Terra',
            'chi' => 'Chimica',
            'prog_inf' => 'Informatica',
            'sis_ret' => 'Sistemi e Reti',
            'tel' => 'Telecomunicazioni',
            'tps_inf' => 'TPSIT',
            'sci_umane' => 'Scienze Umane',
            'dise' => 'Disegno e Progettazione',
            'sist' => 'Sistemi e Automazione',
            'tecn' => 'Tecnologie Meccaniche',
            'itti informatica' => 'Informatica',
            'afm' => 'AFM',
            'les' => 'LES',
            'meccatronica' => 'Meccatronica',
        ];

        $segments = array_values(array_filter(explode('/', trim($relpath, '/')), function($s) {
            return $s !== '';
        }));

        $best = '';
        foreach ($segments as $seg) {
            $lower = strtolower($seg);
            // Ignore purely numeric year directories like 01, 02, 04.
            if (preg_match('/^\d{1,2}$/', $seg)) {
                continue;
            }
            // Ignore module/part folder names when searching for subject name.
            if (preg_match('/^(modulo|ud)\s*\d+/i', $seg) || preg_match('/^M\d+_/i', $seg) || preg_match('/^\d{2}\s+funzioni/i', $seg)) {
                continue;
            }
            // Handle folders like 01_storia, 02_geografia.
            if (preg_match('/^\d{1,2}_(.+)$/', $lower, $m)) {
                $best = ucwords(str_replace('_', ' ', $m[1]));
                continue;
            }
            if (isset($map[$lower])) {
                $best = $map[$lower];
            } else {
                $best = ucwords(str_replace('_', ' ', $seg));
            }
        }

        return $best !== '' ? $best : 'Materia';
    }

    /**
     * Format a clean module title from a folder name.
     */
    private static function format_module_title(string $foldername): string {
        // E.g. "modulo 1" -> "Modulo 1".
        if (preg_match('/^modulo\s*0*(\d+)(.*)$/i', $foldername, $m)) {
            $rest = trim(str_replace('_', ' ', $m[2]));
            return 'Modulo ' . (int)$m[1] . ($rest !== '' ? ' ' . $rest : '');
        }
        // E.g. "M01_fondamenta_grammatica_italiana" -> "Modulo 1 Fondamenta grammatica italiana".
        if (preg_match('/^M0*(\d+)[_\s-]*(.*)$/i', $foldername, $m)) {
            $rest = trim(str_replace('_', ' ', $m[2]));
            $rest = preg_replace('/\s+p\d+$/i', '', $rest);
            return 'Modulo ' . (int)$m[1] . ($rest !== '' ? ' ' . ucfirst($rest) : '');
        }
        // E.g. "01 funzioni" -> "Modulo 1 Funzioni".
        if (preg_match('/^0*(\d+)\s+(.+)$/', $foldername, $m)) {
            return 'Modulo ' . (int)$m[1] . ' ' . ucfirst(trim($m[2]));
        }
        return ucfirst(str_replace('_', ' ', $foldername));
    }

    /**
     * Extract module number if present.
     */
    private static function extract_module_number(string $name): string {
        if (preg_match('/\bmodulo\s*0*(\d+)/i', $name, $m)) {
            return (string)(int)$m[1];
        }
        if (preg_match('/^M0*(\d+)/i', $name, $m)) {
            return (string)(int)$m[1];
        }
        if (preg_match('/^0*(\d+)\b/', $name, $m)) {
            return (string)(int)$m[1];
        }
        return '';
    }

    /**
     * Extract part number from a folder name like ..._p6 or ..._p06.
     */
    private static function extract_part_number(string $foldername): string {
        if (preg_match('/[_-]p0*(\d+)$/i', $foldername, $m)) {
            return (string)(int)$m[1];
        }
        if (preg_match('/\bparte\s*0*(\d+)\b/i', $foldername, $m)) {
            return (string)(int)$m[1];
        }
        return '';
    }

    /**
     * Inspect a selected repository folder and return structured Subject -> Modules -> Activities.
     */
    public static function inspect_folder(string $repopath, string $relpath): array {
        $dir = self::resolve_safe_path($repopath, $relpath);
        if ($dir === null || !is_dir($dir)) {
            return ['error' => 'Cartella non trovata'];
        }

        $relclean = trim(str_replace('\\', '/', $relpath), '/');
        $subjectname = self::guess_subject_name($relclean);

        $subfolders = self::list_immediate_dirs($dir);
        $directfiles = self::list_valid_files($dir);

        $modules = [];

        // Check if immediate subfolders are part folders (e.g. ..._p1, ..._p2 inside "modulo 9").
        $haspartchildren = false;
        foreach ($subfolders as $sf) {
            if (self::extract_part_number($sf) !== '') {
                $haspartchildren = true;
                break;
            }
        }

        if (empty($subfolders) && !empty($directfiles)) {
            // Selected folder is itself a leaf module/part.
            $foldername = basename($dir);
            $modnum = self::extract_module_number($foldername);
            $partnum = self::extract_part_number($foldername);
            $activities = self::map_files_to_activities($dir, $relclean, $subjectname, $modnum, $partnum);
            if (!empty($activities)) {
                $modules[] = [
                    'title' => self::format_module_title($foldername),
                    'relpath' => $relclean,
                    'activities' => $activities,
                ];
            }
        } else if ($haspartchildren) {
            // Selected folder is a single module containing part folders (e.g. mat/02/modulo 9).
            $foldername = basename($dir);
            $modnum = self::extract_module_number($foldername);
            $activities = self::collect_module_activities($dir, $relclean, $subjectname, $modnum);
            if (!empty($activities)) {
                $modules[] = [
                    'title' => self::format_module_title($foldername),
                    'relpath' => $relclean,
                    'activities' => $activities,
                ];
            }
        } else {
            // Selected folder contains module folders (e.g. mat/01, ita/01, afm/eco_azi/01).
            foreach ($subfolders as $sub) {
                $subfull = $dir . '/' . $sub;
                $subrel = ($relclean === '') ? $sub : $relclean . '/' . $sub;
                $modnum = self::extract_module_number($sub);
                $activities = self::collect_module_activities($subfull, $subrel, $subjectname, $modnum);
                if (!empty($activities)) {
                    $modules[] = [
                        'title' => self::format_module_title($sub),
                        'relpath' => $subrel,
                        'activities' => $activities,
                    ];
                }
            }

            // Fallback: if no subfolder yielded activities, check direct files.
            if (empty($modules) && !empty($directfiles)) {
                $foldername = basename($dir);
                $modnum = self::extract_module_number($foldername);
                $activities = self::map_files_to_activities($dir, $relclean, $subjectname, $modnum, '');
                if (!empty($activities)) {
                    $modules[] = [
                        'title' => self::format_module_title($foldername),
                        'relpath' => $relclean,
                        'activities' => $activities,
                    ];
                }
            }
        }

        return [
            'subject_name' => $subjectname,
            'relpath' => $relclean,
            'modules' => $modules,
        ];
    }

    /**
     * Recursively collect activities for a module directory (handling direct parts, UD folders, and extra files).
     */
    private static function collect_module_activities(string $dir, string $relpath, string $subjectname, string $modnum): array {
        $activities = [];
        $subfolders = self::list_immediate_dirs($dir);

        if (empty($subfolders)) {
            $partnum = self::extract_part_number(basename($dir));
            return self::map_files_to_activities($dir, $relpath, $subjectname, $modnum, $partnum);
        }

        // Process subfolders first (parts or UD folders) in natural / part-number order.
        $subfolders = self::sort_part_dirs($subfolders);
        $seqpart = 1;
        foreach ($subfolders as $sub) {
            $subfull = $dir . '/' . $sub;
            $subrel = $relpath . '/' . $sub;
            $nested = self::list_immediate_dirs($subfull);
            if (empty($nested)) {
                $partnum = self::extract_part_number($sub);
                if ($partnum === '' && preg_match('/^M0*(\d+)[_-]/i', $sub, $pm)) {
                    $partnum = (string)(int)$pm[1];
                }
                if ($partnum === '' && count($subfolders) > 1) {
                    $partnum = (string)$seqpart;
                }
                $seqpart++;
                $acts = self::map_files_to_activities($subfull, $subrel, $subjectname, $modnum, $partnum);
                $activities = array_merge($activities, $acts);
            } else {
                // Deeper nesting (e.g. UD 1 -> parts).
                $acts = self::collect_module_activities($subfull, $subrel, $subjectname, $modnum);
                $activities = array_merge($activities, $acts);
            }
        }

        // Also include any module-level extra files (e.g. "Esercizi fine modulo.pdf", "Funzioni_Quiz...h5p").
        $directacts = self::map_files_to_activities($dir, $relpath, $subjectname, $modnum, '');
        if (!empty($directacts)) {
            $activities = array_merge($activities, $directacts);
        }

        return $activities;
    }

    /**
     * List immediate valid subdirectories sorted naturally.
     */
    private static function list_immediate_dirs(string $dir): array {
        $entries = @scandir($dir);
        if ($entries === false) {
            return [];
        }
        $dirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.' || strtolower($entry) === 'slides') {
                continue;
            }
            if (is_dir($dir . '/' . $entry)) {
                $dirs[] = $entry;
            }
        }
        usort($dirs, 'strnatcasecmp');
        return $dirs;
    }

    /**
     * Sort part directories numerically by _pX suffix when present, falling back to natural order.
     */
    private static function sort_part_dirs(array $dirs): array {
        usort($dirs, function($a, $b) {
            $pa = self::extract_part_number($a);
            $pb = self::extract_part_number($b);
            if ($pa !== '' && $pb !== '') {
                $cmp = ((int)$pa) <=> ((int)$pb);
                if ($cmp !== 0) {
                    return $cmp;
                }
            } else if ($pa !== '' && $pb === '') {
                return -1;
            } else if ($pa === '' && $pb !== '') {
                return 1;
            }
            return strnatcasecmp($a, $b);
        });
        return $dirs;
    }

    /**
     * List valid content files in a directory.
     */
    private static function list_valid_files(string $dir): array {
        $entries = @scandir($dir);
        if ($entries === false) {
            return [];
        }
        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            if (!is_file($dir . '/' . $entry)) {
                continue;
            }
            $lower = strtolower($entry);
            // Excluded files per specification: lezione.pdf, .vtt subtitles, scripts/junk.
            if ($lower === 'lezione.pdf' || $lower === 'thumbs.db') {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($ext, ['mp4', 'mov', 'avi', 'webm', 'pdf', 'h5p'])) {
                $files[] = $entry;
            }
        }
        return $files;
    }

    /**
     * Map files in a single folder into ordered Moodle activities.
     */
    private static function map_files_to_activities(string $dir, string $relpath, string $subjectname, string $modnum, string $partnum): array {
        $files = self::list_valid_files($dir);
        if (empty($files)) {
            return [];
        }

        $buckets = [
            'video' => [],
            'dispensa' => [],
            'slides' => [],
            'pdf' => [],
            'h5p' => [],
        ];

        foreach ($files as $file) {
            $lower = strtolower($file);
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $filerel = $relpath . '/' . $file;

            if (in_array($ext, ['mp4', 'mov', 'avi', 'webm'])) {
                $name = ($partnum !== '') ? 'parte ' . $partnum : pathinfo($file, PATHINFO_FILENAME);
                $buckets['video'][] = [
                    'type' => 'video',
                    'name' => $name,
                    'filename' => $file,
                    'relpath' => $filerel,
                ];
            } else if ($ext === 'pdf') {
                if ($lower === 'dispensa.pdf') {
                    $buckets['dispensa'][] = [
                        'type' => 'dispensa',
                        'name' => 'dispensa',
                        'filename' => $file,
                        'relpath' => $filerel,
                    ];
                } else if ($lower === 'slides.pdf' || $lower === 'slide.pdf') {
                    $buckets['slides'][] = [
                        'type' => 'slides',
                        'name' => 'slides',
                        'filename' => $file,
                        'relpath' => $filerel,
                    ];
                } else {
                    $clean = trim(str_replace('_', ' ', pathinfo($file, PATHINFO_FILENAME)));
                    $buckets['pdf'][] = [
                        'type' => 'pdf',
                        'name' => $clean,
                        'filename' => $file,
                        'relpath' => $filerel,
                    ];
                }
            } else if ($ext === 'h5p') {
                if ($lower === 'test.h5p' || $lower === 'quiz.h5p') {
                    $parts = ['test', strtolower($subjectname)];
                    if ($modnum !== '') {
                        $parts[] = 'modulo ' . $modnum;
                    }
                    if ($partnum !== '') {
                        $parts[] = 'parte ' . $partnum;
                    }
                    $name = implode(' ', $parts);
                } else {
                    $name = trim(str_replace('_', ' ', pathinfo($file, PATHINFO_FILENAME)));
                }
                $buckets['h5p'][] = [
                    'type' => 'h5p',
                    'name' => $name,
                    'filename' => $file,
                    'relpath' => $filerel,
                ];
            }
        }

        return array_merge(
            $buckets['video'],
            $buckets['dispensa'],
            $buckets['slides'],
            $buckets['pdf'],
            $buckets['h5p']
        );
    }

    /**
     * Find Moodle filesystem repository instance ID matching the given path.
     */
    public static function find_repository_id(string $repopath): ?int {
        global $DB, $CFG;

        $realrepopath = realpath($repopath);
        if ($realrepopath === false) {
            return null;
        }

        $sql = "SELECT ri.id, ric.value AS fs_path
                  FROM {repository_instances} ri
                  JOIN {repository} r ON r.id = ri.typeid
                  JOIN {repository_instance_config} ric ON ric.instanceid = ri.id
                 WHERE r.type = 'filesystem' AND ric.name = 'fs_path'";
        $instances = $DB->get_records_sql($sql);

        foreach ($instances as $inst) {
            $candidate = realpath($CFG->dataroot . '/repository/' . $inst->fs_path);
            if ($candidate !== false && $candidate === $realrepopath) {
                return (int)$inst->id;
            }
        }

        return null;
    }

    /**
     * Queue a background course generation job using Moodle adhoc_task.
     */
    public static function queue_generation_job(
        string $coursename,
        string $shortname,
        int $categoryid,
        string $courseformat,
        array $subjectsplan,
        string $repopath
    ): int {
        global $DB, $USER;

        $totalitems = 0;
        foreach ($subjectsplan as $subj) {
            foreach (($subj['modules'] ?? []) as $mod) {
                if (empty($mod['enabled'])) {
                    continue;
                }
                foreach (($mod['activities'] ?? []) as $act) {
                    if (!empty($act['enabled'])) {
                        $totalitems++;
                    }
                }
            }
        }

        $now = time();
        $job = (object)[
            'userid' => (int)$USER->id,
            'coursename' => \core_text::substr($coursename, 0, 255),
            'courseid' => null,
            'status' => 'pending',
            'total_items' => $totalitems,
            'processed_items' => 0,
            'progress_message' => 'In coda per esecuzione in background...',
            'error_message' => null,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $jobid = (int)$DB->insert_record('local_coursegenerator_jobs', $job);

        $task = new \local_coursegenerator\task\generate_course_task();
        $task->set_userid((int)$USER->id);
        $task->set_custom_data([
            'jobid' => $jobid,
            'userid' => (int)$USER->id,
            'coursename' => $coursename,
            'shortname' => $shortname,
            'categoryid' => $categoryid,
            'courseformat' => $courseformat,
            'planjson' => json_encode($subjectsplan),
            'repopath' => $repopath,
        ]);
        \core\task\manager::queue_adhoc_task($task);

        return $jobid;
    }

    /**
     * Get a single generation job record.
     */
    public static function get_job(int $jobid): ?stdClass {
        global $DB;
        $rec = $DB->get_record('local_coursegenerator_jobs', ['id' => $jobid]);
        return $rec ?: null;
    }

    /**
     * Get recent generation jobs.
     */
    public static function get_recent_jobs(int $limit = 10): array {
        global $DB;
        return $DB->get_records('local_coursegenerator_jobs', null, 'id DESC', '*', 0, $limit);
    }

    /**
     * Create a complete Moodle course from the edited plan.
     */
    public static function create_course_from_plan(
        string $coursename,
        string $shortname,
        int $categoryid,
        string $courseformat,
        array $subjectsplan,
        string $repopath,
        ?callable $progresscb = null
    ): array {
        global $DB, $CFG, $USER, $PAGE;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/resourcelib.php');

        $result = [
            'success' => false,
            'courseid' => null,
            'files_processed' => 0,
            'modules_created' => 0,
            'messages' => [],
        ];

        try {
            if (empty($categoryid) || !$DB->record_exists('course_categories', ['id' => $categoryid])) {
                $cat = $DB->get_record('course_categories', ['parent' => 0], '*', IGNORE_MULTIPLE);
                $categoryid = $cat ? (int)$cat->id : 1;
            }

            if ($shortname === '') {
                $base = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower(str_replace(' ', '_', $coursename)));
                $shortname = substr(($base !== '' ? $base : 'corso') . '_' . date('Ymd_His'), 0, 100);
            } else {
                // Ensure unique shortname.
                $orig = $shortname;
                $i = 1;
                while ($DB->record_exists('course', ['shortname' => $shortname])) {
                    $shortname = substr($orig, 0, 90) . '_' . $i;
                    $i++;
                }
            }

            $formats = core_component::get_plugin_list('format');
            if (!isset($formats[$courseformat])) {
                $courseformat = isset($formats['focusjourney']) ? 'focusjourney' : 'topics';
            }

            if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
                $PAGE->set_context(context_system::instance());
            }

            $coursedisplay = defined('COURSE_DISPLAY_MULTIPAGE') ? COURSE_DISPLAY_MULTIPAGE : 1;
            $courseconfig = get_config('moodlecourse');
            $course = new stdClass();
            $course->fullname = $coursename;
            $course->shortname = $shortname;
            $course->category = $categoryid;
            $course->visible = 1;
            $course->format = $courseformat;
            $course->numsections = 0;
            $course->coursedisplay = $coursedisplay;
            $course->hiddensections = 1;
            if ($courseformat === 'focusjourney') {
                $course->heroenabled = 1;
                $course->showinstructor = 1;
                $course->showactivitypanel = 1;
                $course->defaultview = 'journey';
                $course->collapsecompleted = 0;
            }
            $course->newsitems = $courseconfig->newsitems ?? 5;
            $course->showgrades = 1;
            $course->enablecompletion = 1;
            $course->showcompletionconditions = 1;
            $course->showactivitydates = 1;
            $course->startdate = time();
            $course->enddate = time() + YEARSECS;

            $course = create_course($course);
            $courseid = (int)$course->id;
            $result['courseid'] = $courseid;

            // Force 1 section per page (coursedisplay = 1) and format options.
            $formatoptions = [
                'coursedisplay' => $coursedisplay,
                'hiddensections' => 1,
            ];
            if ($courseformat === 'focusjourney') {
                $formatoptions['heroenabled'] = 1;
                $formatoptions['showinstructor'] = 1;
                $formatoptions['showactivitypanel'] = 1;
                $formatoptions['defaultview'] = 'journey';
                $formatoptions['collapsecompleted'] = 0;
            }
            course_get_format($courseid)->update_course_format_options($formatoptions);

            if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
                $PAGE->set_context(context_course::instance($courseid));
            }

            // Load full course record for add_moduleinfo.
            $courserecord = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

            $repoid = self::find_repository_id($repopath);
            $subsectioninstalled = $DB->record_exists('modules', ['name' => 'subsection']);

            $modids = [
                'subsection' => $subsectioninstalled ? (int)$DB->get_field('modules', 'id', ['name' => 'subsection']) : 0,
                'label' => (int)$DB->get_field('modules', 'id', ['name' => 'label'], MUST_EXIST),
                'resource' => (int)$DB->get_field('modules', 'id', ['name' => 'resource'], MUST_EXIST),
                'h5pactivity' => $DB->record_exists('modules', ['name' => 'h5pactivity'])
                    ? (int)$DB->get_field('modules', 'id', ['name' => 'h5pactivity']) : 0,
            ];

            $sectionnum = 1;
            foreach ($subjectsplan as $subj) {
                $subjtitle = trim((string)($subj['title'] ?? ''));
                $modules = $subj['modules'] ?? [];
                if ($subjtitle === '' || empty($modules)) {
                    continue;
                }

                // Filter enabled modules.
                $enabledmodules = array_filter($modules, function($m) {
                    if (empty($m['enabled'])) {
                        return false;
                    }
                    foreach (($m['activities'] ?? []) as $act) {
                        if (!empty($act['enabled'])) {
                            return true;
                        }
                    }
                    return false;
                });
                if (empty($enabledmodules)) {
                    continue;
                }

                // Create top-level Subject section.
                $subjsection = course_create_section($courseid, $sectionnum);
                $DB->set_field('course_sections', 'name', $subjtitle, ['id' => $subjsection->id]);
                $subjsectionnum = (int)$subjsection->section;

                foreach ($enabledmodules as $mod) {
                    $modtitle = trim((string)($mod['title'] ?? 'Modulo'));
                    $targetsectionnum = $subjsectionnum;

                    // Create a mod_subsection inside the subject section when available (matches Course 19!).
                    if ($subsectioninstalled && $modids['subsection'] > 0) {
                        $subinfo = new stdClass();
                        $subinfo->modulename = 'subsection';
                        $subinfo->module = $modids['subsection'];
                        $subinfo->section = $subjsectionnum;
                        $subinfo->visible = 1;
                        $subinfo->name = $modtitle;

                        $createdsub = add_moduleinfo($subinfo, $courserecord);
                        $delegatedsec = $DB->get_record('course_sections', [
                            'component' => 'mod_subsection',
                            'itemid' => $createdsub->instance,
                        ]);
                        if ($delegatedsec) {
                            $targetsectionnum = (int)$delegatedsec->section;
                        }
                    }

                    $result['modules_created']++;
                    if ($progresscb !== null) {
                        $progresscb($result['files_processed'], "{$subjtitle} → {$modtitle}");
                    }

                    foreach (($mod['activities'] ?? []) as $act) {
                        if (empty($act['enabled'])) {
                            continue;
                        }
                        $actname = trim((string)($act['name'] ?? 'Attività'));
                        $acttype = (string)($act['type'] ?? 'pdf');
                        $relpath = (string)($act['relpath'] ?? '');
                        $filename = (string)($act['filename'] ?? basename($relpath));

                        $fullpath = self::resolve_safe_path($repopath, $relpath);
                        if ($fullpath === null || !is_file($fullpath)) {
                            $result['messages'][] = "File non trovato: {$relpath}";
                            continue;
                        }

                        if ($acttype === 'video') {
                            self::create_video_label($courserecord, $targetsectionnum, $modids['label'], $actname, $filename, $relpath, $fullpath, $repoid);
                            $result['files_processed']++;
                        } else if ($acttype === 'h5p' && $modids['h5pactivity'] > 0) {
                            self::create_h5p_activity($courserecord, $targetsectionnum, $modids['h5pactivity'], $actname, $filename, $fullpath);
                            $result['files_processed']++;
                        } else {
                            self::create_pdf_resource($courserecord, $targetsectionnum, $modids['resource'], $actname, $filename, $relpath, $fullpath, $repoid);
                            $result['files_processed']++;
                        }

                        if ($progresscb !== null) {
                            $progresscb($result['files_processed'], "{$subjtitle} → {$modtitle} → {$actname}");
                        }
                    }
                }

                $sectionnum++;
            }

            rebuild_course_cache($courseid, true);
            $result['success'] = true;
        } catch (Throwable $e) {
            $result['success'] = false;
            $result['messages'][] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Prepare a draft file either by repository reference (linked) or by copying from disk.
     */
    private static function prepare_draft_file(string $filename, string $relpath, string $fullpath, ?int $repoid, bool $preferlink): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        $usercontext = context_user::instance($USER->id);
        $fs = get_file_storage();

        $filerecord = [
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea'  => 'draft',
            'itemid'    => $draftitemid,
            'filepath'  => '/',
            'filename'  => $filename,
        ];

        if ($preferlink && $repoid !== null) {
            $fs->create_file_from_reference($filerecord, $repoid, ltrim($relpath, '/'));
        } else {
            $fs->create_file_from_pathname($filerecord, $fullpath);
        }

        return $draftitemid;
    }

    /**
     * Create a mod_label containing an HTML5 video linked to the repository.
     */
    private static function create_video_label(
        stdClass $course,
        int $sectionnum,
        int $moduleid,
        string $name,
        string $filename,
        string $relpath,
        string $fullpath,
        ?int $repoid
    ): void {
        $draftitemid = self::prepare_draft_file($filename, $relpath, $fullpath, $repoid, true);

        $moduleinfo = new stdClass();
        $moduleinfo->modulename = 'label';
        $moduleinfo->module = $moduleid;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->visible = 1;
        $moduleinfo->name = $name;
        $moduleinfo->introeditor = [
            'text' => '<p><video title="video" controls="controls" width="1280" height="720"><source src="@@PLUGINFILE@@/' . rawurlencode($filename) . '"></video></p>',
            'format' => FORMAT_HTML,
            'itemid' => $draftitemid,
        ];

        add_moduleinfo($moduleinfo, $course);
    }

    /**
     * Create a mod_resource (PDF dispensa/slides) linked to the repository.
     */
    private static function create_pdf_resource(
        stdClass $course,
        int $sectionnum,
        int $moduleid,
        string $name,
        string $filename,
        string $relpath,
        string $fullpath,
        ?int $repoid
    ): void {
        $draftitemid = self::prepare_draft_file($filename, $relpath, $fullpath, $repoid, true);

        $moduleinfo = new stdClass();
        $moduleinfo->modulename = 'resource';
        $moduleinfo->module = $moduleid;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->visible = 1;
        $moduleinfo->name = $name;
        $moduleinfo->intro = '';
        $moduleinfo->introformat = FORMAT_HTML;
        $moduleinfo->display = RESOURCELIB_DISPLAY_EMBED;
        $moduleinfo->printintro = 1;
        $moduleinfo->showtype = 1;
        $moduleinfo->files = $draftitemid;

        add_moduleinfo($moduleinfo, $course);
    }

    /**
     * Create an embedded mod_h5pactivity with 70% passing grade.
     */
    private static function create_h5p_activity(
        stdClass $course,
        int $sectionnum,
        int $moduleid,
        string $name,
        string $filename,
        string $fullpath
    ): void {
        global $DB;

        // Embedded (copied into Moodle file storage, not referenced).
        $draftitemid = self::prepare_draft_file($filename, '', $fullpath, null, false);

        $moduleinfo = new stdClass();
        $moduleinfo->modulename = 'h5pactivity';
        $moduleinfo->module = $moduleid;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->visible = 1;
        $moduleinfo->name = $name;
        $moduleinfo->intro = '';
        $moduleinfo->introformat = FORMAT_HTML;
        $moduleinfo->packagefile = $draftitemid;
        $moduleinfo->displayoptions = 15;
        $moduleinfo->enabletracking = 1;
        $moduleinfo->grademethod = 1;
        $moduleinfo->reviewmode = 1;
        $moduleinfo->grade = 100;
        $moduleinfo->gradepass = 70;
        $moduleinfo->completion = COMPLETION_TRACKING_AUTOMATIC;
        $moduleinfo->completionusegrade = 1;
        $moduleinfo->completionpassgrade = 1;

        $created = add_moduleinfo($moduleinfo, $course);

        // Ensure gradepass = 70 is persisted on the grade item.
        if (!empty($created->instance)) {
            $DB->set_field('grade_items', 'gradepass', 70, [
                'courseid' => $course->id,
                'itemmodule' => 'h5pactivity',
                'iteminstance' => $created->instance,
            ]);
        }
    }
}
