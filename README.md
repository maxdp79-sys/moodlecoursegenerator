# Moodle Course Generator

A Moodle local plugin that automates course creation by reading a predefined directory structure from a filesystem repository. It allows administrators to selectively import modules, customize titles, and generate full course structures in the background, preventing timeouts.

## Features

*   **Selective Generation:** Browse the entire repository tree and select only the modules or activities you need.
*   **Customizable Titles:** Modify module names on the fly before generating the course.
*   **Background Processing:** Course creation runs as an ad-hoc background task, preventing browser timeouts for large structures.
*   **Auto-Mapping:** Automatically maps file types to Moodle activities:
    *   `video.mp4` → Video activity ("Parte X")
    *   `dispensa.pdf` → Resource link ("Dispensa")
    *   `slide.pdf` / `slides.pdf` → Resource link ("Slides")
    *   `test.h5p` / `quiz.h5p` → H5P activity (Auto-named)
*   **Flexible Structure:** Supports multi-subject and multi-year repositories, allowing you to combine modules from different paths easily.

## Directory Structure Requirements

For the plugin to correctly parse and organize your content, the repository folder (`/var/moodledata/repository/amcr/` by default) must follow a hierarchical structure.

### Expected Hierarchy
The generator expects the following nesting:

```text
repository_root/
├── [SubjectFolder]/           (e.g., "mat", "ita", "afm")
│   └── [YearFolder]/          (e.g., "01", "02", "04")
│       └── [ModuleFolder]/    (e.g., "Modulo 1", "M01_...")
│           └── [PartFolder]/  (Optional, e.g., "M01_..._p1")
│               ├── video.mp4
│               ├── dispensa.pdf
│               ├── slides.pdf
│               └── test.h5p
```

### File Mapping Rules
The plugin scans the final leaf folders and applies the following naming and activity conventions:

| File Name | Moodle Activity Type | Resulting Title |
| :--- | :--- | :--- |
| `video.mp4` | Label (HTML5 Video) | "Parte X" (extracted from folder name) |
| `dispensa.pdf` | Resource (URL) | "Dispensa" |
| `slides.pdf` / `slide.pdf` | Resource (URL) | "Slides" |
| `test.h5p` / `quiz.h5p` | H5P Activity | "Test [Subject] [Module] [Part]" |

*Note: Files like `lezione.pdf` or `.vtt` subtitle files are ignored by the generator.*

## Setup & Configuration

1.  **Capability:** Ensure the administrator role (or any role assigned to use this tool) has the `local/coursegenerator:manage` capability.
2.  **Settings:**
    *   Navigate to **Site Administration > Plugins > Local > Course Generator** to configure:
        *   **Repository Path:** The absolute path to your filesystem repository.
        *   **Default Category:** The category where new courses will be placed.
3.  **Usage:**
    *   Navigate to **Site Administration > Courses > Course Generator**.
    *   Enter the course name and settings.
    *   Browse the interactive tree to select folders/modules.
    *   Customize titles if needed.
    *   Click **Start Background Generation**.

## Installation

1.  Place the `coursegenerator` folder in your Moodle `local/` directory.
2.  Navigate to **Site Administration > Notifications** to trigger the database installation.
3.  Ensure the web server user (e.g., `www-data`) has read permissions on the repository directory.
