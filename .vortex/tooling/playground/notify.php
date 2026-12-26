#!/usr/bin/env php
<?php

/**
 * @file
 * Manual runner for 'vortex notify'.
 *
 * Sends real messages about a made-up deployment: 1 before the deployment and
 * 1 after it. Channels that only send after a deployment skip the first one.
 *
 * Usage:
 *   ./playground/notify.php <channel>[,<channel>...]
 *
 * Nothing is sent without channels. Each channel reads its settings from the
 * environment:
 *   email     VORTEX_NOTIFY_EMAIL_FROM, VORTEX_NOTIFY_EMAIL_RECIPIENTS and
 *             a working 'sendmail_path' of PHP
 *   slack     VORTEX_NOTIFY_SLACK_WEBHOOK
 *   jira      VORTEX_NOTIFY_JIRA_USER_EMAIL, VORTEX_NOTIFY_JIRA_TOKEN,
 *             VORTEX_NOTIFY_JIRA_ENDPOINT and VORTEX_NOTIFY_BRANCH with the
 *             number of a real issue
 *   github    VORTEX_NOTIFY_GITHUB_TOKEN, VORTEX_NOTIFY_GITHUB_REPOSITORY and
 *             VORTEX_NOTIFY_BRANCH with a real branch
 *   newrelic  VORTEX_NOTIFY_NEWRELIC_ENABLED=1, VORTEX_NOTIFY_NEWRELIC_USER_KEY
 *             and VORTEX_NOTIFY_NEWRELIC_APPID
 *   diffy     VORTEX_NOTIFY_DIFFY_TOKEN and VORTEX_NOTIFY_DIFFY_REPOSITORY
 *   webhook   VORTEX_NOTIFY_WEBHOOK_URL
 */

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Process\Process;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * The command line.
 *
 * @var list<string> $arguments
 */
$arguments = $_SERVER['argv'] ?? [];
$channels = $arguments[1] ?? '';

if ($channels === '') {
  echo "Skipping: name the channels to send to, such as 'slack,webhook'.\n";
  echo "See the file header for the settings of each channel.\n";
  exit(0);
}

// The command reads '.env' of its working directory, so it runs in one that
// has none.
$scratch = dirname(__DIR__, 3) . '/.artifacts/tmp/playground-notify';
if (!is_dir($scratch)) {
  mkdir($scratch, 0755, TRUE);
}

$deployment = [
  'VORTEX_NOTIFY_PROJECT' => 'Test project',
  'VORTEX_NOTIFY_BRANCH' => 'main',
  'VORTEX_NOTIFY_SHA' => 'abc123def456',
  'VORTEX_NOTIFY_LABEL' => 'main',
  'VORTEX_NOTIFY_ENVIRONMENT_URL' => 'https://example.com',
];

$exit_code = 0;

foreach (['pre_deployment', 'post_deployment'] as $event) {
  echo sprintf("=== %s ===\n\n", $event);

  $process = new Process([PHP_BINARY, __DIR__ . '/../src/vortex', 'notify', $channels, '--event=' . $event], $scratch, getenv() + $deployment, timeout: NULL);
  $exit_code = max($exit_code, $process->run(function (string $type, string $data): void {
    echo $data;
  }));

  echo "\n";
}

exit($exit_code);
