<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    // Override config array to have tight timeout so it doesn't hang forever
    config(['filesystems.disks.supabase.http' => ['connect_timeout' => 3, 'timeout' => 5]]);

    $start = time();
    $result = \Illuminate\Support\Facades\Storage::disk('supabase')->put('debug_test.txt', 'diagnosing');

    file_put_contents('debug_s3.txt', "Result: " . json_encode($result) . "\nTime: " . (time() - $start) . "s");
} catch (\Throwable $e) {
    file_put_contents('debug_s3.txt', 'Exception: ' . get_class($e) . "\nMessage: " . $e->getMessage());
}
echo "DIAGNOSTIC FINISHED\n";
