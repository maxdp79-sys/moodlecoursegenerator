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
 * Admin settings and navigation links for local_coursegenerator.
 *
 * @package    local_coursegenerator
 * @copyright  2026 Massimo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('courses', new admin_externalpage(
        'local_coursegenerator_tool',
        get_string('pluginname', 'local_coursegenerator'),
        new moodle_url('/local/coursegenerator/index.php'),
        'local/coursegenerator:manage'
    ));

    $settings = new admin_settingpage(
        'local_coursegenerator',
        get_string('pluginname', 'local_coursegenerator')
    );

    if ($ADMIN->fulltree) {
        global $DB;

        $settings->add(new admin_setting_configtext(
            'local_coursegenerator/repopath',
            get_string('repository_path', 'local_coursegenerator'),
            get_string('repository_path_desc', 'local_coursegenerator'),
            '/var/moodledata/repository/amcr',
            PARAM_PATH
        ));

        $categories = $DB->get_records_menu('course_categories', null, 'sortorder ASC', 'id, name');
        if (!empty($categories)) {
            $defaultcat = array_key_first($categories);
            $settings->add(new admin_setting_configselect(
                'local_coursegenerator/category',
                get_string('coursecategory', 'local_coursegenerator'),
                get_string('coursecategory_desc', 'local_coursegenerator'),
                $defaultcat,
                $categories
            ));
        }
    }

    $ADMIN->add('localplugins', $settings);
}
