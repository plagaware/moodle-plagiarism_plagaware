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


define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/plagaware_submissions.php');

$rid = optional_param('recordid', 0, PARAM_INT);
if (!$rid) {
    // Checks submitted by older plugin versions call back with the misspelt parameter name.
    $rid = required_param('recoredid', PARAM_INT);
}
$token = optional_param('token', '', PARAM_ALPHANUM);
$result = required_param('result', PARAM_RAW);
$status = required_param('status', PARAM_TEXT);
$id = required_param('id', PARAM_TEXT);

$record = $DB->get_record('plagiarism_plagaware', ['id' => $rid]);
if (!$record || !plagiarism_plugin_plagaware_submissions::is_valid_callback($record, $token)) {
    http_response_code(403);
    die('Invalid callback');
}

if (get_config('plagiarism_plagaware', 'debugmode')) {
    $logline = sprintf("%s record=%d status=%s result=%s id=%s\n", date('c'), $rid, $status, $result, $id);
    file_put_contents($CFG->dataroot . '/callback.log', $logline, FILE_APPEND | LOCK_EX);
}

$update = new stdClass();
$update->id = $record->id;
$update->result = (is_numeric($result) && $result != -1) ? $result : null;
$update->status = $status;
$update->reporturl = $id ?: get_string('error', 'plagiarism_plagaware');
$DB->update_record('plagiarism_plagaware', $update);

die('Callback registered');
