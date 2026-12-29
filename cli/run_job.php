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
 * Command line script: list the jobs, show the precheck of a job, or run a job.
 *
 * Running a job here is the same as "Run now" on the job list: the job runs
 * regardless of its schedule, also when it is inactive, and does not run if
 * the precheck finds errors. The run is logged with the origin "Command line".
 * Archived jobs cannot run.
 *
 * Usage, see the option --help:
 *     php public/admin/tool/capscheduler/cli/run_job.php --list
 *     php public/admin/tool/capscheduler/cli/run_job.php --id=5 --precheck
 *     php public/admin/tool/capscheduler/cli/run_job.php --id=5 --run
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\local\cli;
use tool_capscheduler\local\executor;
use tool_capscheduler\local\job;
use tool_capscheduler\local\precheck;
use tool_capscheduler\local\run;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params([
    'list' => false,
    'id' => 0,
    'precheck' => false,
    'all' => false,
    'run' => false,
    'non-interactive' => false,
    'help' => false,
], [
    'l' => 'list',
    'i' => 'id',
    'p' => 'precheck',
    'a' => 'all',
    'r' => 'run',
    'n' => 'non-interactive',
    'h' => 'help',
]);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'core_admin', implode("\n  ", $unrecognised)), cli::EXIT_INVALID);
}
if ($options['help'] || (!$options['list'] && !$options['precheck'] && !$options['run'])) {
    cli_writeln(get_string('cli_help', 'tool_capscheduler'));
    exit(cli::EXIT_OK);
}

// The script acts as the main administrator, as the pages are only for site administrators.
\core\session\manager::set_user(get_admin());

// List of the jobs.
if ($options['list']) {
    cli_writeln(cli::get_job_list());
    exit(cli::EXIT_OK);
}

// Precheck and run need an existing job that is not archived.
$id = (int) $options['id'];
if ($id <= 0) {
    cli_error(get_string('cli_idrequired', 'tool_capscheduler'), cli::EXIT_INVALID);
}
if (!job::record_exists($id)) {
    cli_error(get_string('error_jobinvalid', 'tool_capscheduler'), cli::EXIT_INVALID);
}
$job = new job($id);
if ($job->get('archived')) {
    cli_error(get_string('error_jobarchived', 'tool_capscheduler'), cli::EXIT_INVALID);
}

// Result of the precheck: shown for --precheck, and before a run.
$precheck = new precheck($job);
cli_writeln(cli::get_precheck_report($precheck, (bool) $options['all']));
cli_writeln('');
if (!$options['run']) {
    exit($precheck->has_errors() ? cli::EXIT_FAILED : cli::EXIT_OK);
}

// Run: not with errors; with warnings only after confirmation, unless non-interactive.
if ($precheck->has_errors()) {
    cli_error(get_string('run_errors', 'tool_capscheduler'), cli::EXIT_FAILED);
}
if ($precheck->has_warnings()) {
    cli_writeln(get_string('run_warnings', 'tool_capscheduler'));
}
if (!$options['non-interactive']) {
    // The answer "yes" depends on the language of the site, e.g. "y" or "j".
    $yes = core_text::strtolower(get_string('cliansweryes', 'core_admin'));
    $prompt = get_string('cli_confirm', 'tool_capscheduler', cli::text(format_string($job->get('name')))) . ' ' .
        get_string('cliyesnoprompt', 'core_admin');
    if (core_text::strtolower(trim(cli_input($prompt))) !== $yes) {
        cli_writeln(get_string('cli_cancelled', 'tool_capscheduler'));
        exit(cli::EXIT_OK);
    }
}

// A job with many targets and rules can take a while.
core_php_time_limit::raise();
try {
    $run = executor::run($job, run::ORIGIN_CLI);
} catch (moodle_exception $exception) {
    cli_error($exception->getMessage(), cli::EXIT_FAILED);
}
$message = cli::text($run->get_result_message());
if ((int) $run->get('status') !== run::STATUS_SUCCESS) {
    cli_error($message, cli::EXIT_FAILED);
}
cli_writeln($message);
exit(cli::EXIT_OK);
