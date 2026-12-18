# PlagAware Plagiarism Checker – Configuration

This document describes how to configure and use the regular plagiarism checking functionality of
`plagiarism_plagaware`. The optional library synchronization (*Synchronization with the library*,
PlagAware LibCrawler) requires additional infrastructure and is not covered here.

## How it works

1. A teacher (or, with auto submit, the student's submission itself) sends a file or online text of an
   assignment submission to the PlagAware API (`https://www.plagaware.com/service/api`).
2. PlagAware checks the document asynchronously and calls back the Moodle site at
   `/plagiarism/plagaware/callback.php` with the result.
3. The similarity score and a link to the full report are shown next to the submission in the
   assignment's grading views.

Only the **Assignment** activity (`mod_assign`) with **file submissions** and **online text** submissions is
supported.

## Requirements

| Requirement | Why |
| --- | --- |
| PlagAware account with available credits | Checks are billed to the account identified by the user code. |
| Outbound HTTPS from the web server to `www.plagaware.com` | Submissions are sent from the Moodle server. The plugin uses PHP's `file_get_contents()`, so `allow_url_fopen` must be enabled and Moodle's proxy settings are **not** used. |
| Moodle site reachable from the internet | PlagAware delivers results by calling `https://<your-site>/plagiarism/plagaware/callback.php`. Without this, checks stay in *Waiting for PlagAware...* and eventually time out. |

## 1. Site level

### Enable plagiarism plugins (Moodle core)

*Site administration → General → Advanced features → Enable plagiarism plugins* (`enableplagiarism`)

The plugin switches this on automatically during installation. If it is off, the PlagAware settings page
and all plagiarism features are hidden.

### PlagAware settings

*Site administration → Plugins → Plagiarism → PlagAware Plagiarism Checker*
(`/plagiarism/plagaware/settings.php`, requires `moodle/site:config`)

#### General Settings

| Setting | Config name | Default | Description |
| --- | --- | --- | --- |
| Enable PlagAware globally in this Moodle instance | `enabled` | Off | Master switch. When off, no files or texts are sent (manually or automatically), no results are shown, and the assignment settings only show *"PlagAware is switched off globally in this Moodle instance."* |
| User Code for PlagAware API | `usercode` | empty | Your API user code from your PlagAware user profile. Letters and digits only. All checks of this Moodle site are submitted and billed under this code. |

#### Expert settings and debugging

| Setting | Config name | Default | Description |
| --- | --- | --- | --- |
| Debug-Mode | `debugmode` | Off | Shows technical details (user id, file id, assignment id, creation time, status, report id) above each PlagAware status in the grading views, and logs every received callback as one line to `<dataroot>/callback.log`. Use for troubleshooting only. |

All other settings on this page belong to the library synchronization and can be left at their defaults.

#### Setting values from the command line

```bash
php admin/cli/cfg.php --component=plagiarism_plagaware --name=enabled --set=1
php admin/cli/cfg.php --component=plagiarism_plagaware --name=usercode --set=YOURUSERCODE
```

## 2. Assignment level

*Assignment → Settings → section "PlagAware Plagiarism Checker"*

The section is only added to assignments. It is shown to anyone who can edit the assignment settings.

| Setting | Default | Description |
| --- | --- | --- |
| Enable PlagAware | Off | Enables PlagAware for this assignment. Teachers can then send submissions manually and see results. |
| Auto submit to PlagAware | Off | Sends submissions to PlagAware automatically when a student creates or updates a submission. Only takes effect if *Enable PlagAware* is also checked for the assignment; otherwise it is switched off on save. |

Both settings default to off for new and existing assignments, so PlagAware has to be enabled per assignment.
While PlagAware is switched off globally, the settings are hidden and saving an assignment keeps its existing
PlagAware settings.

### Auto submit behavior

- **Files:** on every file submission create/update, the files of that submission that have **not been
  sent before** are submitted. Files already sent (same Moodle file id) are not resubmitted.
- **Online text:** only the **first** online text submission of a student in an assignment is submitted
  automatically. Later edits of the text are **not** resubmitted automatically; use *Restart Plagiarism
  Check...* to check the updated text.
- The submission to PlagAware happens during the student's save request.

## 3. Using it in the grading views

Users with the `mod/assign:grade` capability (teachers) see a PlagAware status below each submitted file
and online text in *View all submissions* and the grader.

| Display | Meaning | Action |
| --- | --- | --- |
| *Plagiarism Check...* | Not sent yet. | Click to send the file/text to PlagAware. |
| *Waiting for PlagAware...* | Sent, waiting for the result callback. | None; reload the page later. |
| *Timeout* + *Restart Plagiarism Check...* | No result received within 3 hours. | Click restart to send again. |
| *Plagiarism check failed* (or an error message from PlagAware) + *Restart Plagiarism Check...* | Submission was rejected (e.g. invalid user code, no credits) or PlagAware reported an error. | Fix the cause, then click restart. |
| *PlagAware: NN%* | Check completed with similarity score NN %. | Click to open the full report on `my.plagaware.com` in a new tab. |

Notes:

- Students never see PlagAware results.
- The report language is taken from the Moodle language of the user who triggers the submission (the
  teacher for manual checks, the student for auto submit).
- Each send or restart creates a new check in PlagAware and uses credits.

## 4. Quick start

1. Make sure the requirements above are met.
2. *Site administration → Plugins → Plagiarism → PlagAware Plagiarism Checker*: enable PlagAware globally and
   enter the user code.
3. Edit an assignment: in *PlagAware Plagiarism Checker* check *Enable PlagAware* (and optionally *Auto submit
   to PlagAware*).
4. Open *View all submissions* and click *Plagiarism Check...* next to a submission, or let auto submit do it.

## Privacy

Submitted files and online texts are transferred to PlagAware for checking. The plugin stores, per check,
the user id, assignment id, file id, status, similarity score and the PlagAware report id in the table
`plagiarism_plagaware`. Inform your users accordingly in your site's privacy policy.
