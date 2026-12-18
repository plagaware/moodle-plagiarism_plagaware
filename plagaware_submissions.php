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



defined('MOODLE_INTERNAL') || die();


class plagiarism_plugin_plagaware_submissions
{

	/** Seconds after which a check still waiting for its callback is considered timed out. */
	const CALLBACK_TIMEOUT = 3 * 60 * 60;

	/**
	 * Return the site secret used to sign callback URLs, generating it on first use.
	 */
	public static function get_callback_secret(): string {
		$secret = get_config('plagiarism_plagaware', 'callbacksecret');
		if (empty($secret)) {
			$secret = random_string(64);
			set_config('callbacksecret', $secret, 'plagiarism_plagaware');
			set_config('callbacksecretcreated', time(), 'plagiarism_plagaware');
		}
		return $secret;
	}

	/**
	 * Return the token that authenticates PlagAware callbacks for the given record.
	 */
	public static function get_callback_token(int $recordid): string {
		return hash_hmac('sha256', 'callback:' . $recordid, self::get_callback_secret());
	}

	/**
	 * Check whether a callback for the given record is authentic.
	 */
	public static function is_valid_callback(stdClass $record, string $token): bool {
		if ($token !== '') {
			return hash_equals(self::get_callback_token($record->id), $token);
		}

		// Checks submitted before callback tokens were introduced have no token in their callback URL.
		// Accept them only while they are still pending and have not timed out.
		$secretcreated = (int) get_config('plagiarism_plagaware', 'callbacksecretcreated');
		return $secretcreated
			&& $record->status === 'waiting'
			&& $record->timecreated < $secretcreated
			&& (time() - $record->timecreated) < self::CALLBACK_TIMEOUT;
	}

	/**
	 * Create a new record to track file submissions to PlagAware with default settings
	 */
	private static function CreateNewPlagAwareFileRecord($assignid, $userid, $fileinfo) {
		$record = new stdClass();
		$record->assignid = $assignid;
		$record->userid = $userid;
		$record->filetype = "file";
		$record->fileid = $fileinfo->id;
		$record->timecreated = time();
		$record->reporturl = 1;
		$record->status = "waiting";
		return $record;
	}

	/**
	 * Create a new record to track online text submissions to PlagAware with default settings
	 */
	private static function CreateNewPlagAwareTextRecord($assignsubmission, $userid) {
		$record = new stdClass();
		$record->assignid = $assignsubmission->assignment;
		$record->userid = $userid;
		$record->filetype = "onlinetext";
		$record->fileid = $assignsubmission->id;
		$record->timecreated = time();
		$record->reporturl = 1;
		$record->status = "waiting";
		return $record;
	}

	/**
	 * Fetch an existing record for a given file transmission. Used to make sure files are not submitted repeatedly.
	 */
	private static function GetExistingPlagAwareFileRecord($assignid, $userid, $fileinfo) {
		global $DB;
		$existingRecordSql = "SELECT id, status  FROM {plagiarism_plagaware} WHERE userid = ? AND filetype = ? AND assignid = ?  AND fileid = ?";
		$existingRecord = $DB->get_record_sql($existingRecordSql, array($userid, "file", $assignid, $fileinfo->id));
		return $existingRecord;
	}

	/**
	 * Fetch an existing record for a given online text transmission. Used to make sure texts are not submitted repeatedly.
	 */
	private static function GetExistingPlagAwareTextRecord($assignid, $userid) {
		global $DB;
		$existingRecordSql = "SELECT id  FROM {plagiarism_plagaware} WHERE userid = ? AND filetype = ? AND assignid = ?";
		$existingRecord = $DB->get_record_sql($existingRecordSql, array($userid, "onlinetext", $assignid));
		return $existingRecord;
	}


	/**
	 * Submit a file or online text to PlagAware. Update record with error message in case of failure.
	 *
	 * @return bool true in case of success, false in case of failure
	 */
	private static function SubmitRecord($record, $testText = null, $fileinfo = null) {

		global $DB;
		$plagawareconfig = get_config('plagiarism_plagaware');

		// Submit the file to PlagAware and register the callback URL.
		$resultUrl = (new moodle_url('/plagiarism/plagaware/callback.php', [
			'recordid' => $record->id,
			'token' => self::get_callback_token($record->id),
		]))->out(false);
		$userCode = $plagawareconfig->usercode;
		$sendrequest = self::SubmitPlagAware($userCode, $resultUrl, $testText, null, null, null, $fileinfo);

		// In case of success, PlagAware returns a JSON object.
		$replyObject = $sendrequest ? json_decode($sendrequest) : null;
		// Otherwise treat the reply as error message and mark the record as failed.
		if (!$replyObject) {
			$record->status = "error";
			// The reporturl field holds the error message for failed records (max. 255 chars).
			$record->reporturl = core_text::substr($sendrequest ?: get_string('error', 'plagiarism_plagaware'), 0, 255);
			$DB->update_record('plagiarism_plagaware', $record);
			return false;
		}
		return true;
	}

	/**
	 * Manually submit a submission file to PlagAware.
	 *
	 * @param int $userid
	 * @param int $fid File id
	 * @param int $contextid Unused
	 * @param int $cmidd Assignment submission id (the file's itemid)
	 * @return bool
	 */
	public static function check_and_send_submission_file_to_plagaware($userid, $fid, $contextid, $cmidd)
	{
		global $DB;

		$plagawareconfig = get_config('plagiarism_plagaware');

		if (isset($plagawareconfig->enabled) && $plagawareconfig->enabled) {
			$submissionid = $cmidd;

			if ($assignid = $DB->get_field('assignsubmission_file', 'assignment', array('submission' => $submissionid))) {
				if ($DB->get_field('plagiarism_plagaware_assign', 'enabled', array('assignid' => $assignid))) {

					$params = array('fid' => $fid);
					$sql = "SELECT * FROM {files} ";
					$sql .= "WHERE id = :fid ";
					$fileinfos = $DB->get_records_sql($sql, $params);

					$transmissionSuccess = true;

					foreach ($fileinfos as $fileinfo) {
						$record = self::CreateNewPlagAwareFileRecord($assignid, $userid, $fileinfo);
						$existingRecord = self::GetExistingPlagAwareFileRecord($assignid, $userid, $fileinfo);

						// Create a new record if this was never sent to PlagAware before, otherwise reset the existing one.
						if (!$existingRecord) {
							$record->id = $DB->insert_record('plagiarism_plagaware', $record);
						} else {
							$record->id = $existingRecord->id;
							$DB->update_record('plagiarism_plagaware', $record);
						}
						$transmissionSuccess &= self::SubmitRecord($record, null, $fileinfo);
					}

					return (bool) $transmissionSuccess;
				}
			}
		}
		return false;
	}

	/**
	 * Manually submit the latest online text of a user in an assignment to PlagAware.
	 *
	 * @param int $userid
	 * @param int $assignmentid
	 * @return bool
	 */
	public static function check_and_send_submission_text_to_plagaware($userid, $assignmentid)
	{
		global $DB;

		$sqlz = "SELECT a.id, o.onlinetext,o.id as tid
			FROM {assignsubmission_onlinetext} o
			JOIN {assign_submission} a ON a.id = o.submission
			WHERE a.userid = ? AND o.assignment = ?
			ORDER BY a.id DESC";
		$moodletextsubmissions = $DB->get_record_sql($sqlz, array($userid, $assignmentid), IGNORE_MULTIPLE);
		if (!$moodletextsubmissions) {
			return false;
		}
		$plagawareconfig = get_config('plagiarism_plagaware');

		if (isset($plagawareconfig->enabled) && $plagawareconfig->enabled) {
			$submissionid = $moodletextsubmissions->tid;

			if ($assignsubmission = $DB->get_record('assignsubmission_onlinetext', array('id' => $submissionid))) {

				if ($DB->get_field('plagiarism_plagaware_assign', 'enabled', array('assignid' => $assignsubmission->assignment))) {

					$existingRecord = self::GetExistingPlagAwareTextRecord($assignmentid, $userid);
					$record = self::CreateNewPlagAwareTextRecord($assignsubmission, $userid);

					// Create a new record if this was never sent to PlagAware before, otherwise reset the existing one.
					if (!$existingRecord) {
						$record->id = $DB->insert_record('plagiarism_plagaware', $record);
					} else {
						$record->id = $existingRecord->id;
						$DB->update_record('plagiarism_plagaware', $record);
					}
					$testText = base64_encode($assignsubmission->onlinetext);
					return self::SubmitRecord($record, $testText, null);
				}
			}
		}
		return false;
	}

	/**
	 * Event observer: automatically submit newly uploaded files of a file submission.
	 *
	 * @param \assignsubmission_file\event\submission_created|\assignsubmission_file\event\submission_updated $event
	 */
	public static function auto_check_and_send_submission_file_to_plagaware($event)
	{
		global $DB;

		$userid = $event->userid;
		$plagawareconfig = get_config('plagiarism_plagaware');

		if (isset($plagawareconfig->enabled) && $plagawareconfig->enabled) {
			$filesubmission = $DB->get_record('assignsubmission_file', array('id' => $event->objectid));

			if ($filesubmission) {
				$assignid = $filesubmission->assignment;
				$assignconfig = $DB->get_record('plagiarism_plagaware_assign', array('assignid' => $assignid), '*', IGNORE_MULTIPLE);
				if ($assignconfig && $assignconfig->enabled && $assignconfig->autoenabled) {

					$params = array(
						'contextid' => $event->contextid,
						'component' => 'assignsubmission_file',
						'filearea' => 'submission_files',
						'itemid' => $filesubmission->submission,
						'userid' => $userid,
					);
					$sql = "SELECT * FROM {files}
						WHERE filename != '.'
						AND contextid = :contextid
						AND component = :component
						AND filearea = :filearea
						AND itemid = :itemid
						AND userid = :userid";
					$fileinfos = $DB->get_records_sql($sql, $params);

					foreach ($fileinfos as $fileinfo) {
						$existingRecord = self::GetExistingPlagAwareFileRecord($assignid, $userid, $fileinfo);

						// Only submit new files to prevent checking the same file twice.
						if (!$existingRecord) {
							$record = self::CreateNewPlagAwareFileRecord($assignid, $userid, $fileinfo);
							$record->id = $DB->insert_record('plagiarism_plagaware', $record);
							self::SubmitRecord($record, null, $fileinfo);
						}
					}
				}
			}
		}
	}

	/**
	 * Event observer: automatically submit an online text, if it has not been submitted before.
	 *
	 * @param \assignsubmission_onlinetext\event\submission_created|\assignsubmission_onlinetext\event\submission_updated $event
	 */
	public static function auto_check_and_send_submission_text_to_plagaware($event)
	{
		global $DB;

		$userid = $event->userid;
		$plagawareconfig = get_config('plagiarism_plagaware');

		if (isset($plagawareconfig->enabled) && $plagawareconfig->enabled) {
			if ($assignsubmission = $DB->get_record('assignsubmission_onlinetext', array('id' => $event->objectid))) {
				$assignmentid = $assignsubmission->assignment;
				$assignconfig = $DB->get_record('plagiarism_plagaware_assign', array('assignid' => $assignmentid), '*', IGNORE_MULTIPLE);

				if ($assignconfig && $assignconfig->enabled && $assignconfig->autoenabled) {
					$existingRecord = self::GetExistingPlagAwareTextRecord($assignmentid, $userid);

					// Only submit if the text has not been submitted before.
					if (!$existingRecord) {
						$record = self::CreateNewPlagAwareTextRecord($assignsubmission, $userid);
						$record->id = $DB->insert_record('plagiarism_plagaware', $record);
						$testText = base64_encode($assignsubmission->onlinetext);
						self::SubmitRecord($record, $testText, null);
					}
				}
			}
		}
	}

	/**
	 * Send a file or text to the PlagAware API.
	 *
	 * @param string $UserCode PlagAware API user code
	 * @param string $resultUrl Callback URL PlagAware reports the result to
	 * @param string|null $testText Base64 encoded text to check
	 * @param string|null $reportName
	 * @param string|null $reportComment
	 * @param int|null $projectId
	 * @param stdClass|null $filelocation Record from the files table of the file to check
	 * @param bool $dryRun
	 * @return string|false Raw response of the API, false if the request failed
	 */
	public static function SubmitPlagAware($UserCode, $resultUrl, $testText, $reportName = null, $reportComment = null, $projectId = null, $filelocation = null, $dryRun = false)
	{
		global $USER;
		$lang = explode("_", $USER->lang);
		$url = 'https://www.plagaware.com/service/api';
		$boundary = "---------------------" . substr(md5(rand(0, 32000)), 0, 10);
		$header = "Content-Type: multipart/form-data; boundary=" . $boundary;
		$content = "";
		$postdata = array(
			'UserCode' => $UserCode,
			'ResultUrl' => $resultUrl,
			'ReportName' => $reportName,
			'ReportComment' => $reportComment,
			'ProjectId' => $projectId,
			'DryRun' => $dryRun,
			'Lang' => $lang[0]
		);
		if ($testText) {
			$postdata['TestText'] = base64_decode($testText);
		}

		foreach ($postdata as $key => $val) {
			$content .= "--$boundary\n";
			$content .= "Content-Disposition: form-data; name=\"" . $key . "\"\n\n" . $val . "\n";
		}
		$content .= "--$boundary\n";

		// Add the file to check.
		if ($filelocation) {

			// Get the content of the file.
			$fcontent = "";
			$fs = get_file_storage();
			$file = $fs->get_file(
				$filelocation->contextid,
				$filelocation->component,
				$filelocation->filearea,
				$filelocation->itemid,
				$filelocation->filepath,
				$filelocation->filename
			);

			if ($file) {
				$fcontent = $file->get_content();
			}
			$filedata = array("TestFile", basename($filelocation->filename), $fcontent);
			$content .= "Content-Disposition: form-data; name=\"{$filedata[0]}\"; filename=\"{$filedata[1]}\"\n";
			$content .= "Content-Transfer-Encoding: binary\n\n";
			$content .= $filedata[2] . "\n";
			$content .= "--$boundary--\n";
		}

		$context = stream_context_create(
			array(
				'http' => array(
					'method' => 'POST',
					'header' => $header,
					'content' => $content
				)
			)
		);

		return file_get_contents($url, false, $context);
	}
}
