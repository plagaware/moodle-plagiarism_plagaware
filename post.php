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


require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/plagaware_submissions.php');

$type = required_param('type', PARAM_ALPHA);
$userid = required_param('userid', PARAM_INT);
$cmidd = optional_param('cmid', 0, PARAM_INT);
$return = required_param('return', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id('assign', $return, 0, false, MUST_EXIST);
require_login($cm->course, false, $cm);
require_sesskey();
$context = context_module::instance($cm->id);
require_capability('mod/assign:grade', $context);

if ($type == "text") {
	$assignmentid = required_param('assignment', PARAM_INT);
	if ($assignmentid != $cm->instance) {
		throw new moodle_exception('invalidrequest', 'error');
	}
	$post = plagiarism_plugin_plagaware_submissions::check_and_send_submission_text_to_plagaware($userid, $assignmentid);
} else if ($type == "file") {
	$fid = required_param('fid', PARAM_INT);
	// Only submission files of this assignment may be sent.
	$isassignmentfile = $DB->record_exists('files', [
		'id' => $fid,
		'contextid' => $context->id,
		'component' => 'assignsubmission_file',
		'filearea' => 'submission_files',
		'itemid' => $cmidd,
		'userid' => $userid,
	]);
	if (!$isassignmentfile) {
		throw new moodle_exception('invalidrequest', 'error');
	}
	$post = plagiarism_plugin_plagaware_submissions::check_and_send_submission_file_to_plagaware($userid, $fid, $context->id, $cmidd);
} else {
	throw new moodle_exception('invalidrequest', 'error');
}

if (($action == 'grading') || ($action == 'viewpluginassignsubmission')) {
	$urltogo = new moodle_url('/mod/assign/view.php', array('id' => $return, 'action' => 'grading'));
} else {
	$urltogo = new moodle_url('/mod/assign/view.php', array('userid' => $userid, 'id' => $return, 'action' => 'grader'));
}

if ($post) {
	redirect($urltogo, get_string('submitted', 'plagiarism_plagaware'), null, \core\output\notification::NOTIFY_SUCCESS);
} else {
	redirect($urltogo, get_string('submission_error', 'plagiarism_plagaware'), null, \core\output\notification::NOTIFY_WARNING);
}
