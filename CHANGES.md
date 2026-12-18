# Release notes – PlagAware plagiarism plugin for Moodle

## 2.25 (2026-12-18, version 2026121801)

2.25 is a security release and the first stable release since 2.23. It includes all changes from the
2.24 release candidates (2.24 RC1–RC3), which were not released as a stable version.

**All sites should upgrade.** Previous versions, including 2.24 RC3, contain a vulnerability that lets
unauthenticated users manipulate plagiarism results and inject scripts into the grading views.

### Requirements

- Moodle 4.1 (LTS) or later. Version 2.23 still supported older Moodle releases, so check your Moodle
  version before you upgrade.
- The web server must be able to reach `https://www.plagaware.com/service/api`, and PlagAware must be able to
  reach `/plagiarism/plagaware/callback.php` on your site.

### Security

- **Authenticated result callbacks.** Previously, anyone could call `callback.php` without logging in.
  Callers could overwrite the result, status and report link of any plagiarism check by guessing its
  record ID. Each callback URL is now signed with a secret of the site, and calls without a valid
  signature are rejected with HTTP 403.
- **Stored cross-site scripting (XSS) in the grading views fixed.** Report links, error messages,
  results and debug information are now escaped before they are shown to teachers.
- **Callback logging restricted.** `callback.php` no longer writes every request to
  `<dataroot>/callback.log`. A short log line is written only in debug mode, and only for authenticated
  callbacks.
- **"Send to PlagAware" / "Restart Plagiarism Check" protected.** The action requires a login, a valid
  session key and the capability `mod/assign:grade` in the assignment. Only files and online texts of
  that assignment can be sent.
- **Settings page.** It now uses Moodle's standard admin page handling, so the permission check and
  navigation are the same as on other admin pages.
- **Database queries.** All queries now use placeholders, including the assignment ID filters of the
  library synchronization.

### Fixes

- "Auto submit to PlagAware" can only be enabled together with "Enable PlagAware" in the assignment
  settings.
- Assignment settings are no longer reset when an assignment is saved while PlagAware is disabled
  globally.
- Saving another activity type (e.g. a quiz) no longer changes the PlagAware settings of an unrelated
  assignment with the same internal ID.
- If PlagAware is disabled globally, the assignment settings show a note instead of the PlagAware options.
- Auto submit only sends the files of the submission that was created or updated. Before, it could also
  pick up other files of the user in the same assignment.
- Long error messages from the PlagAware API no longer cause a database error. They are shortened to
  255 characters.
- Missing online text submissions no longer cause an error when a check is started manually.
- The library synchronization works on all database types supported by Moodle, not only MySQL/MariaDB.
- After starting a check from the submissions list, you are returned to the submissions list.
- Debug mode no longer prints internal data structures in the grading views.
- Fixed typos in the language strings.

### Privacy

- The privacy provider now declares the data sent to PlagAware: file content, online text, file name
  and report language for plagiarism checks, and file content, file name, user ID, assignment name and
  submission time for the optional library synchronization.

### Other changes

- New installations switch on Moodle's "Enable plagiarism plugins" setting (`enableplagiarism`).
  PlagAware itself stays disabled until you enable it in its settings.
- Support for Moodle versions older than 3.9 was removed.
- New documentation: `CONFIGURATION.md`.

### Upgrade notes

- The upgrade creates the secret for signing callbacks automatically. You don't need to configure
  anything.
- Checks started before the upgrade use the old, unsigned callback URL. Their results are still
  accepted if PlagAware delivers them within 3 hours of submission. After that, use **Restart Plagiarism
  Check** for the affected submissions.
- If your PlagAware API key is restricted to certain IP addresses, make sure the outgoing IP address of
  your Moodle server is allowed. Otherwise, PlagAware rejects every check with "Error: Invalid request.".
- Purge all caches after the upgrade (*Site administration → Development → Purge caches*).
