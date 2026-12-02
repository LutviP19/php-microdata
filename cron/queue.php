<?php
declare(strict_types=1);

/**
 *  @author Lutvip19 <lutvip19@gmail.com>
 */

// file: cron/queue.php


/**
 * Require Worker Bootstrap File.
 */
require_once 'bootstrap.php';


use App\Core\Support\RabbitFFI;

echo "[" . date('Y-m-d H:i:s') . "] Run Queue RabbitFFI..." . PHP_EOL;

try {
    $queueName = 'crawler_queue';
    // $queueName = 'payment_queue'; // custom test event

    $mq = new RabbitFFI();

    $data = [
        'task_id' => uniqid(),
        'url_to_crawl' => 'https://lutvi-code.blogspot.com',
        'created_at' => date('Y-m-d H:i:s')
    ];
    // dd($data, true);

    // Set timeout PHP agar tidak hang jika FFI bermasalah
    set_time_limit(10); 
    
    $mq->send($queueName, $data);
    echo "Pesan '{$queueName}' berhasil masuk antrean!" . PHP_EOL;
} catch (\Throwable $e) { // Gunakan Throwable agar Fatal Error juga tertangkap
    echo "[!] Error Queue: " . $e->getMessage() . PHP_EOL;
    // echo "File: " . $e->getFile() . " Line: " . $e->getLine() . PHP_EOL;
    throw($e);
} finally {
    echo "End Queue RabbitFFI..." . PHP_EOL;
}
