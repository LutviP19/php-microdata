<?php

declare(strict_types=1);


/**
 * Require Worker Bootstrap File.
 */
require_once 'bootstrap.php';

if (!function_exists('cleanTmpFiles')) {
    function cleanTmpFiles($tmpDir, int $daysOld = 3, int $hoursOld = 0, int $minutesOld = 0)
    {
        // // Calculate the timestamp for the threshold
        // $thresholdTimestamp = strtotime("-$daysOld days");

        // Calculate total duration in seconds (supports combination of days, hours and minutes)
        $maxAgeSeconds = ($daysOld * 86400) + ($hoursOld * 3600) + ($minutesOld * 60);
        
        if ($maxAgeSeconds < 0) {
            echo "Error: Age threshold cannot be negative.\n";
            die;
        }

        $thresholdTimestamp = time() - (int) $maxAgeSeconds;

        // Check if the directory exists and is readable
        if (!is_dir($tmpDir) || !is_readable($tmpDir)) {
            $message = "Error: Temporary directory '$tmpDir' does not exist or is not readable.\n";
            throw new Exception($message);
        }

        // Open the directory
        if ($handle = opendir($tmpDir)) {
            $message = "";
            while (false !== ($file = readdir($handle))) {
                // Skip '.' and '..'
                if ($file != "." && $file != ".." && $file != ".gitignore") {
                    $filePath = $tmpDir . "/" . $file;

                    // clearstatcache so that filmtime() doesn't use the old file state cache in the worker/loop
                    clearstatcache(true, $filePath);

                    // Check if it's a file and get its modification time
                    if (is_file($filePath) && file_exists($filePath)) {
                        $fileModTime = filemtime($filePath);

                        // If the file's modification time is older than the threshold, delete it
                        if ($fileModTime < $thresholdTimestamp) {
                            if (@unlink($filePath)) {
                                $message .= "Deleted old temporary file: $filePath\n";
                            } else {
                                $message .= "Failed to delete file: $filePath\n";
                            }
                        }
                    }
                }
            }

            // Logging
            if (config("app.debug") && $message !== "") {
                write_log($message, "InjectHelper.cleanTmpFiles", "info", "cleanTmp_" . date("d-m-Y") . ".log");
            }

            closedir($handle);
        } else {
            $message = "Error: Could not open temporary directory '$tmpDir'.\n";
            throw new Exception($message);
        }
    }
}

// Clean tmp-rate_limits
$tmpDir = storage_path('framework/tmp/rate_limits');
if (file_exists($tmpDir)) {
    cleanTmpFiles($tmpDir, 1);
}

// Clean Session
$tmpDir = storage_path('framework/sessions');
cleanTmpFiles($tmpDir, 0, 24);

// Clean Cache
$tmpDir = storage_path('framework/cache');
cleanTmpFiles($tmpDir, 0, 24);

// Clean Crawler
$tmpDir = logs_path('crawler');
cleanTmpFiles($tmpDir, 0, 0, 10);


// // $path = BASEPATH . '/storage/logs/crawler/crawler20261202-163001.json';
// $path = logs_path('crawler/crawler20261202-163001.json');
// clearstatcache(true, $path);


// $daysOld = 0;
// $hoursOld = 0;
// $minutesOld = 5;

// $now = time();
// $mtime = filemtime($path);
// $maxAgeSeconds = ($daysOld * 86400) + ($hoursOld * 3600) + ($minutesOld * 60);
// $threshold = $now - (int) $maxAgeSeconds; // 1 hour 30 minutes ago

// dd([
//     'now' => date('Y-m-d H:i:s', $now),
//     'mtime' => $mtime !== false ? date('Y-m-d H:i:s', $mtime) : null,
//     'threshold' => date('Y-m-d H:i:s', $threshold),
//     'age_seconds' => $mtime !== false ? ($now - $mtime) : null,
//     'would_delete' => $mtime !== false ? ($mtime < $threshold) : false,
// ], true);