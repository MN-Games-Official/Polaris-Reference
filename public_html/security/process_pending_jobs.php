<?php
declare(strict_types=1);
// process_pending_jobs.php
// Scans for pending_* files and runs the job processor for each (intended for cron)
$jobsDir = __DIR__ . '/jobs/';
$pendingFiles = glob($jobsDir . 'pending_*');
if (!$pendingFiles) {
    echo "No pending jobs\n";
    exit(0);
}
require __DIR__ . '/process_estimate.php';
foreach ($pendingFiles as $pf) {
    $bn = basename($pf);
    $jobId = substr($bn, strlen('pending_'));
    echo "Processing job: $jobId\n";
    try {
        process_job($jobId);
    } catch (Throwable $e) {
        echo "Error processing $jobId: " . $e->getMessage() . "\n";
        // leave the pending file so it can be retried later
        continue;
    }
    // remove pending marker on success
    @unlink($pf);
}
echo "Done\n";
