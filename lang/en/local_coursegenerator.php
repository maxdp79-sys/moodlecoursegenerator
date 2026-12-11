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
 * English language strings for local_coursegenerator.
 *
 * @package    local_coursegenerator
 * @copyright  2026 maxdp79-sys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Course Generator';
$string['coursegenerator:manage'] = 'Manage and generate courses from repository';
$string['repository_path'] = 'Repository path';
$string['repository_path_desc'] = 'Absolute path on disk to the Moodle filesystem repository directory (e.g. /var/moodledata/repository/courses)';
$string['coursecategory'] = 'Default course category';
$string['coursecategory_desc'] = 'Default category for generated courses';
$string['defaultformat'] = 'Default course format';
$string['defaultformat_desc'] = 'Default course format for generated courses. Note: this plugin has only been tested with topics (Custom sections) and focusjourney.';
$string['generate_course'] = 'Generate course';
$string['not_admin'] = 'Access restricted to administrators.';
$string['llm_heading'] = 'Automatic Module Title Generation (LLM)';
$string['llm_heading_desc'] = 'Optional settings for AI-powered module title generation from handout PDF excerpts. Local heuristic title generation works without any API key.';
$string['llm_provider'] = 'LLM provider';
$string['llm_provider_none'] = 'None (disabled — local generation only)';
$string['llm_provider_desc'] = 'Choose how AI module titles are generated. Defaults to None (disabled) to avoid accidentally consuming tokens from Moodle\'s default AI provider. Other options: Auto (uses plugin key if set, otherwise Moodle AI subsystem), Moodle core_ai, OpenAI-compatible, Google Gemini, or Anthropic.';
$string['llm_endpoint'] = 'LLM API endpoint (optional)';
$string['llm_endpoint_desc'] = 'Leave empty to use the provider default, or enter a custom endpoint (e.g. Ollama http://localhost:11434/v1/chat/completions, OpenRouter, Groq).';
$string['llm_model'] = 'LLM model (optional)';
$string['llm_model_desc'] = 'Model identifier (e.g. gpt-4o-mini, gemini-2.5-flash, claude-haiku-4-5, llama3.1). Leave empty for provider default.';
$string['llm_apikey'] = 'LLM API key';
$string['llm_apikey_desc'] = 'API key for the selected external LLM provider (stored in Moodle configuration; not needed for Moodle core_ai or unauthenticated local endpoints).';
