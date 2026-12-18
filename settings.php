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
 * @package    plagiarism_plagaware
 * @author     Sameh N. Saman developer@plagaware.com
 * @copyright  @2023 plagaware.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/plagiarismlib.php');
require_once($CFG->dirroot . '/plagiarism/plagaware/lib.php');

// Also checks login and the moodle/site:config capability.
admin_externalpage_setup('plagiarismplagaware');

require_once(__DIR__ . '/plagaware_settings_form.php');

$mform = new plagaware_settings_form();

$mform->set_data(get_config('plagiarism_plagaware'));

if ($mform->is_cancelled()) {
    redirect(new moodle_url('/'));
}

echo $OUTPUT->header();


if ($data = $mform->get_data()) {
    foreach ($data as $field => $value) {
        if (strpos($field, "submit") === false) {
            set_config($field, $value, 'plagiarism_plagaware');
        }
    }
    echo $OUTPUT->notification(get_string('saved_plagaware_settings', 'plagiarism_plagaware'), 'notifysuccess');
}

echo "<h3>" . get_string('plagaware_settings_header', 'plagiarism_plagaware') . "</h3>\n";

echo $OUTPUT->box_start();

$mform->display();

$config = get_config('plagiarism_plagaware');
if ($config->debugmode) {
    echo "<h4>Debug Information</h4>";
    if ($config->create_json_index_file) {
        $file_count = plagiarism_plagaware_get_lc_file_count();
        echo ("<p>" . sprintf(get_string('lc_file_count', 'plagiarism_plagaware'), $file_count) . "</p>");
    }
}


echo $OUTPUT->box_end();
echo $OUTPUT->footer();

/**
 * Count the files waiting to be picked up by the library synchronization.
 *
 * @return int
 */
function plagiarism_plagaware_get_lc_file_count()
{
    global $DB;

    $config = get_config('plagiarism_plagaware');
    $graceSecondsAfterCutoffDate = $config->index_file_grace_seconds_after_cutoff;

    // Turn config into arrays of ints
    $includeIds = plagiarism_plagaware_create_numeric_array_in($config->lc_include_assignment_ids);
    $excludeIds = plagiarism_plagaware_create_numeric_array_in($config->lc_exclude_assignment_ids);

    $now = time();

    $params = [
        'now'       => $now,
        'grace'     => $graceSecondsAfterCutoffDate,
        'component' => 'assignsubmission_file',
        'filearea'  => 'submission_files',
    ];

    $sql = "SELECT COUNT(f.id) AS file_count
        FROM {files} f
        JOIN {assign_submission} s ON f.itemid = s.id
        JOIN {assign} a ON s.assignment = a.id
        LEFT JOIN {plagiarism_plagaware_library} p ON p.contenthash = f.contenthash
        WHERE COALESCE(a.cutoffdate, 0) > 0
          AND (:now - COALESCE(a.cutoffdate, 0)) > :grace
          AND f.component = :component
          AND f.filearea = :filearea
          AND (f.mimetype LIKE 'application/%' OR f.mimetype = 'text/plain')
          AND (p.status IS NULL OR p.status = 'NEW')";

    // Optional filters.
    if (!empty($includeIds)) {
        [$insql, $inparams] = $DB->get_in_or_equal($includeIds, SQL_PARAMS_NAMED, 'inc');
        $sql .= " AND a.id $insql";
        $params += $inparams;
    }
    if (!empty($excludeIds)) {
        [$notsql, $notparams] = $DB->get_in_or_equal($excludeIds, SQL_PARAMS_NAMED, 'exc', false);
        $sql .= " AND a.id $notsql";
        $params += $notparams;
    }

    $row = $DB->get_record_sql($sql, $params);
    return $row->file_count ?? 0;
}
