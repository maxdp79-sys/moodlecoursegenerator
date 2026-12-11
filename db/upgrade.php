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
 * Upgrade steps for local_coursegenerator.
 *
 * @package    local_coursegenerator
 * @copyright  2026 maxdp79-sys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

function xmldb_local_coursegenerator_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026120510) {
        if (!get_config('local_coursegenerator', 'repopath')) {
            set_config('repopath', '/var/moodledata/repository/amcr', 'local_coursegenerator');
        }
        if (!get_config('local_coursegenerator', 'category')) {
            $maincategory = $DB->get_record('course_categories', ['parent' => 0]);
            if ($maincategory) {
                set_config('category', $maincategory->id, 'local_coursegenerator');
            }
        }
        upgrade_plugin_savepoint(true, 2026120510, 'local', 'coursegenerator');
    }

    if ($oldversion < 2026120601) {
        $table = new xmldb_table('local_coursegenerator_jobs');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('coursename', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending');
        $table->add_field('total_items', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('processed_items', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('progress_message', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('error_message', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('status_idx', XMLDB_INDEX_NOTUNIQUE, ['status']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026120601, 'local', 'coursegenerator');
    }

    if ($oldversion < 2026121001) {
        $table = new xmldb_table('local_coursegenerator_jobs');
        $field = new xmldb_field('actionmode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'create', 'userid');

        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        if (!get_config('local_coursegenerator', 'defaultformat')) {
            set_config('defaultformat', 'topics', 'local_coursegenerator');
        }

        upgrade_plugin_savepoint(true, 2026121001, 'local', 'coursegenerator');
    }

    return true;
}
