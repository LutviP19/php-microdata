<?php


/**
 *  @author Lutvip19 <lutvip19@gmail.com>
 */

if (!defined('BASEPATH')) {
    // define('BASEPATH', __DIR__ );
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

// Require Worker Bootstrap File.
require_once BASEPATH . 'cron/bootstrap.php';

// dd(BASEPATH);
// dd(env('DB_CONNECTION'));

use PHPStreamServer\Core\Server;
use PHPStreamServer\Plugin\Scheduler\SchedulerPlugin;
use PHPStreamServer\Plugin\Scheduler\Worker\ScheduledWorker;

$server = new Server();

$server->addPlugin(
    new SchedulerPlugin(),
);

$server->addWorker(
    new ScheduledWorker(
        name: 'Periodic process 1',
        schedule: '*/1 * * * *',
        onStart: function (ScheduledWorker $worker): void {
            // process include file php

            // Logger
            $worker->logger->info('Scheduler 1 is running', ['at' => date('d-m-Y H:i:s')]);
            $worker->logger->info('Scheduler 1', ['pid' => \posix_getpid()]);

            // Run included php file
            include BASEPATH . 'cron/sample.php';
        },
    ),
    new ScheduledWorker(
        name: 'Periodic process 2',
        schedule: '*/2 * * * *',
        onStart: function (ScheduledWorker $worker): void {
            // process execute file php-
            $schedulName = "Scheduler 2";

            // Logger
            $worker->logger->info("{$schedulName} is running", ['at' => date('d-m-Y H:i:s')]);
            $worker->logger->info($schedulName, ['pid' => \posix_getpid()]);

            // Execute the command (Linux/macOS) or (Windows)
            $source_path = BASEPATH . 'cron/test.php';

            // append the output directly to the log file (opsi 1)
            // $logFile = BASEPATH . '/cron_log.txt';
            $logFile = logs_path('cron_log.txt');
            // system("php " . escapeshellarg($source_path) . " --iscron >> " . escapeshellarg($logFile) . " 2>&1", $return_code);
            $cmd = sprintf("php %s --iscron >> %s 2>&1", escapeshellarg($source_path), escapeshellarg($logFile));
            system($cmd, $return_code);

            // // or display the output directly to the console||browser (opsi 2)
            // // $last_line = system("php " . escapeshellarg($source_path), $return_code);
            // $cmd = sprintf("php %s", escapeshellarg($source_path));
            // $last_line = system($cmd, $return_code);
            // echo "Last line of output: $last_line" . PHP_EOL;

            echo "Return code process {$schedulName}: {$return_code}" . PHP_EOL;
        },
    ),
    new ScheduledWorker(
        name: 'Periodic process 3',
        schedule: '*/3 * * * *',
        onStart: function (ScheduledWorker $worker): void {
            // process execute event worker
            $schedulName = "Scheduler 3";

            // Logger
            $worker->logger->info("{$schedulName} is running", ['at' => date('d-m-Y H:i:s')]);
            $worker->logger->info($schedulName, ['pid' => \posix_getpid()]);

            // Execute the command (Linux/macOS) or (Windows)
            $source_path = BASEPATH . 'worker-event.php';

            // append the output directly to the log file (opsi 1)
            $logFile = logs_path('cron_log.txt');
            // system("php " . escapeshellarg($source_path) . " --iscron >> " . escapeshellarg($logFile) . " 2>&1", $return_code);
            $cmd = sprintf("php %s --iscron >> %s 2>&1", escapeshellarg($source_path), escapeshellarg($logFile));
            system($cmd, $return_code);

            // // or display the output directly to the console||browser (opsi 2)
            // // $last_line = system("php " . escapeshellarg($source_path), $return_code);
            // $cmd = sprintf("php %s", escapeshellarg($source_path));
            // $last_line = system($cmd, $return_code);
            // echo "Last line of output: $last_line" . PHP_EOL;

            echo "Return code process {$schedulName}: {$return_code}" . PHP_EOL;
        },
    ),
    new ScheduledWorker(
        name: 'Periodic process 4',
        schedule: '*/5 * * * *',
        onStart: function (ScheduledWorker $worker): void {
            // process execute event worker
            $schedulName = "Scheduler 4";

            // Logger
            $worker->logger->info("{$schedulName} is running", ['at' => date('d-m-Y H:i:s')]);
            $worker->logger->info($schedulName, ['pid' => \posix_getpid()]);

            // Execute the command (Linux/macOS) or (Windows)
            $source_path = BASEPATH . 'cron/meiliserach.php';

            // append the output directly to the log file (opsi 1)
            $logFile = logs_path('cron_log.txt');
            // system("php " . escapeshellarg($source_path) . " --iscron >> " . escapeshellarg($logFile) . " 2>&1", $return_code);
            $cmd = sprintf("php %s --iscron >> %s 2>&1", escapeshellarg($source_path), escapeshellarg($logFile));
            system($cmd, $return_code);

            // // or display the output directly to the console||browser (opsi 2)
            // // $last_line = system("php " . escapeshellarg($source_path), $return_code);
            // $cmd = sprintf("php %s", escapeshellarg($source_path));
            // $last_line = system($cmd, $return_code);
            // echo "Last line of output: $last_line" . PHP_EOL;

            echo "Return code process {$schedulName}: {$return_code}" . PHP_EOL;
        },
    ),
    new ScheduledWorker(
        name: 'Periodic process 5',
        schedule: '*/15 * * * *',
        onStart: function (ScheduledWorker $worker): void {
            // process execute event worker
            $schedulName = "Scheduler 5";

            // Logger
            $worker->logger->info("{$schedulName} is running", ['at' => date('d-m-Y H:i:s')]);
            $worker->logger->info($schedulName, ['pid' => \posix_getpid()]);

            // Execute the command (Linux/macOS) or (Windows)
            $source_path = BASEPATH . 'cron/queue.php';

            // append the output directly to the log file (opsi 1)
            $logFile = logs_path('cron_log.txt');
            // system("php " . escapeshellarg($source_path) . " --iscron >> " . escapeshellarg($logFile) . " 2>&1", $return_code);
            $cmd = sprintf("php %s --iscron >> %s 2>&1", escapeshellarg($source_path), escapeshellarg($logFile));
            system($cmd, $return_code);

            // // or display the output directly to the console||browser (opsi 2)
            // // $last_line = system("php " . escapeshellarg($source_path), $return_code);
            // $cmd = sprintf("php %s", escapeshellarg($source_path));
            // $last_line = system($cmd, $return_code);
            // echo "Last line of output: $last_line" . PHP_EOL;

            echo "Return code process {$schedulName}: {$return_code}" . PHP_EOL;
        },
    ),
);

exit($server->run());
