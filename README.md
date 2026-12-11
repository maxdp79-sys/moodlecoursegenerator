# Moodle Course Generator (`local_coursegenerator`)

**Version:** `0.2.0` (Beta) · **License:** GNU GPL v3.0 or later · **Component:** `local_coursegenerator`

A Moodle local plugin that automates creating and updating courses directly from a server filesystem repository. Administrators can either follow a fast **Standard** folder structure or use **Discovery (Custom)** mode to scan arbitrary directory trees, map homogeneous file groups to active Moodle modules, fine-tune individual items manually, and execute course generation asynchronously in the background.

> **Disclaimer:** This plugin was developed for a specific personal workflow and as a hobby project. It is provided **"AS IS" without warranty of any kind** (under the terms of the GNU GPLv3). **Always take a full backup of your Moodle database and `moodledata` directory — and test on a staging instance first — before creating or modifying courses on a production platform.**

---

## Requirements & Tested Environment

* **Moodle:** `5.1+` required (`4.x` is not supported)
* **PHP:** `8.3+` recommended
* **Tested environment:** Moodle `5.3` with PHP `8.4`
* **Tested course formats:** Custom sections (`topics`) and Focus Journey (`focusjourney`). Any other enabled course format can be selected in the UI and plugin settings, though only `topics` and `focusjourney` have been directly tested.
* **Moodle Cron:** Required for executing background ad-hoc tasks (`\local_coursegenerator\task\generate_course_task`).

---

## Key Features

1. **Two Repository Reading Modes (selected before browsing):**
   * **Standard Mode:** Optimized for the standard directory convention below, with multilingual filename recognition (e.g. `dispensa`, `handout`, `brochure`, `notes`, `workbook`, `dossier`, `guia`, `slides`, `presentation`, `diapositivas`, `test`, `quiz`, `exam`). When non-standard/unexpected files are detected in a folder, the plugin alerts you and lets you ignore all unexpected files in one click or map them by group.
   * **Discovery (Custom) Mode:** Recursively inspects arbitrary folder structures, estimates the folder role (*Full course / Subject / Single module / Flat folder*), groups homogeneous files across subfolders (by normalized filename pattern and extension), and suggests suitable active Moodle modules.
2. **Automatic (Group) & Manual (Per-File) Control:**
   * **Automatic (Group) Rules:** Configure *Use / Ignore*, Moodle activity type, *Linked (repository reference) vs Embedded (copied)*, and title rule per group.
   * **Manual Mode:** Expand any module in the preview list to override individual files (enable/disable, activity title, Moodle activity type, linked vs embedded).
3. **Smart Moodle Component Detection:**
   * Automatically detects installed and visible Moodle modules (`label`, `resource`, `page`, `folder`, `h5pactivity`, `pdfannotator`, `scorm`, `imscp`) and suggests appropriate defaults per file type.
4. **Create New Courses or Update Existing Courses:**
   * **Create New Course:** Select name, optional shortname, category, and course format (automatically configuring 1 section per page where supported by the format).
   * **Update Existing Course:** Pick an existing course, inspect its current sections and subsections (`mod_subsection`), and append new subjects (sections), new modules (subsections), or individual activities (e.g., extra dialogue videos) inside existing sections/modules without deleting or altering existing content.
5. **Automatic Module Title Generation (Local & AI):**
   * **Local heuristic (`⚡ Auto` / `⚡ Titoli auto`):** Reads headings directly from `dispensa` PDFs (pure-PHP stream + CMap decoder, falling back to `.vtt` subtitles and subfolder names) with zero external API calls.
   * **LLM / AI (`✨ AI` / `✨ Titoli AI`):** Sends subfolder topics and first-line excerpts from module handouts/subtitles to either Moodle's configured `core_ai` text provider or an external OpenAI-compatible / Google Gemini / Anthropic API configured in plugin settings.
6. **MoodleData Scan Cache & Partial Draft Saving:**
   * Folder scans are cached under `$CFG->dataroot/local_coursegenerator/cache/` with directory modification-time freshness checks (plus a *Force rescan* option).
   * Work-in-progress configurations can be saved to `$CFG->dataroot/local_coursegenerator/drafts/` and restored later with automatic verification of repository folder changes.
7. **Asynchronous Background Execution:**
   * Course creation and updates run via Moodle ad-hoc background tasks with live progress polling in a collapsible jobs panel at the bottom of the page, preventing browser/HTTP timeouts on large courses.

---

## Standard Mode Directory Structure

In **Standard Mode**, the filesystem repository (e.g. `/var/moodledata/repository/...`) is expected to follow this layout (numeric year directories such as `01`, `02`, `04` are stripped from subject names):

```text
repository_root/
├── [SubjectFolder]/              (e.g., "mat", "ita", "spa", "afm/eco_azi")
│   └── [YearFolder]/             (optional, e.g., "01", "02", "04")
│       └── [ModuleFolder]/       (e.g., "modulo 1", "M01_...")
│           └── [PartFolder]/     (optional, e.g., "M01_..._p1")
│               ├── video.mp4
│               ├── dispensa.pdf  (or handout/brochure/notes/workbook...)
│               ├── slides.pdf    (or slide/presentation/diapositivas...)
│               └── test.h5p      (or quiz/exam/evaluacion...)
```

### Standard File Mapping Rules

| File Type / Synonyms | Moodle Activity | Default Storage | Default Title |
| :--- | :--- | :--- | :--- |
| `video.mp4` (`lesson`, `lezione`, `lecture`, `clase`, `cours`, `clip`) | Label (`mod_label`, HTML5 `<video>`) | Linked | `parte X` |
| `dispensa.pdf` (`dispense`, `appunti`, `riassunto`/`riassunti`, `sintesi`, `scheda`/`schede`, `scheda_didattica`/`schede_didattiche`, `spiegazione`/`spiegazioni`, `manuale`/`manuali`, `guida`, `compendio`, `teoria`, `approfondimento`/`approfondimenti`, `fascicolo`, `materiale`/`materiale_didattico`, `lettura`/`letture`, `note`, `testo`, `lezione_scritta`, `testo_lezione`, plus EN/FR/ES: `handout`, `brochure`, `notes`, `workbook`, `manual`, `dossier`, `guia`, `summary`, `study_guide`, `reading`, `text`, `syllabus`, `fiche`, `apuntes`, `resumen`) | Resource (`mod_resource`) | Linked | `dispensa` |
| `slides.pdf` / `slide.pdf` (`presentation`, `presentazione`, `diapositivas`, `diapos`) | Resource (`mod_resource`) | Linked | `slides` |
| `test.h5p` / `quiz.h5p` (`exam`, `esame`, `examen`, `evaluacion`, `verifica`) | H5P Activity (`mod_h5pactivity`, 70% pass grade) | Embedded | `test <subject> modulo X parte Y` |

Other files found inside folders (such as `lezione.pdf`, `.vtt` subtitles, `.png` images, `.zip` packages, or custom-named videos like `spagnolo_a1_m1.mp4`) are grouped and flagged as **unexpected/non-standard files** so you can either ignore them all in one click or map them to Moodle modules.

### Custom Title Placeholders

When choosing the **Custom (`Personalizzato...`)** title rule in Discovery Mode or for unexpected file groups, you can use these placeholders:

* `{materia}` — Subject name
* `{modulo}` — Module number
* `{parte}` — Part number
* `{file}` — Clean filename without extension
* `{cartella}` — Parent folder name

Example: `Dialoghi Modulo {modulo}` produces `Dialoghi Modulo 1`, `Dialoghi Modulo 2`, etc.

---

## Linked vs Embedded Files

* **Linked (Repository Reference):** Stores only a reference in `mdl_files_reference` instead of duplicating large videos/PDFs in Moodle's filepool. This requires an enabled Moodle **File system** repository instance pointing to the exact same directory configured in Course Generator's settings. If no matching File system repository instance is found, the plugin automatically falls back to copying files.
* **Embedded (Copied):** Copies the file into Moodle's internal filepool. Recommended (and automatically suggested) for `h5pactivity`, `scorm`, `imscp`, and `page` resources.

---

## Installation & Setup

1. Place the plugin folder into `<moodle_root>/public/local/coursegenerator` (or `<moodle_root>/local/coursegenerator` depending on your Moodle directory layout).
2. Navigate to **Site Administration > Notifications** (or run `php admin/cli/upgrade.php --non-interactive`) to install/upgrade the `local_coursegenerator_jobs` table and the `local/coursegenerator:manage` capability.
3. Ensure the web server and cron user (e.g. `www-data`) has read permissions on the repository directory and write permissions on `$CFG->dataroot`.
4. Ensure Moodle **cron** runs regularly so background course generation tasks execute promptly.
5. Configure defaults at **Site Administration > Plugins > Local plugins > Course Generator** (repository path, default category, default course format, and optional LLM provider/endpoint/model/API key for `✨ AI` module title generation).
6. Access the tool at **Site Administration > Courses > Course Generator** (`/local/coursegenerator/index.php`) — restricted to administrators/managers with `local/coursegenerator:manage`.

### CLI Cleanup Utility (`cli/cleanup_lezione_pdf.php`)

To safely locate and optionally delete legacy/unused `lezione.pdf` files from the repository after verifying no Moodle course references them in `mdl_files_reference` or `mdl_files`:

```bash
# Dry-run scan (default, deletes nothing)
php local/coursegenerator/cli/cleanup_lezione_pdf.php --verbose

# Delete unreferenced files (skips any file with active Moodle DB references)
php local/coursegenerator/cli/cleanup_lezione_pdf.php --delete --force
```

---

## License & Copyright

* Copyright (C) 2026 `maxdp79-sys`
* Licensed under the **GNU General Public License v3.0 or later** (see `LICENSE`). Any distributed modifications must also be released under the GNU GPLv3+.
