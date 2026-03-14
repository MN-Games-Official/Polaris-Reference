<?php
// Simple debug logger for Promotion-related actions.
// Writes newline-delimited JSON entries to public_html/logs/promotion_debug.log

function promotion_debug_log(string $tag, $data = null): void {
    $logDir = __DIR__ . '/../../public_html/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $file = $logDir . '/promotion_debug.log';
    $entry = [
        'ts' => gmdate('Y-m-d\TH:i:s.u\Z'),
        'pid' => getmypid(),
        'tag' => $tag,
        'data' => $data
    ];
    // Encode with JSON_UNESCAPED_SLASHES for readability
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    // Fallback: if encoding fails, stringify
    if ($line === false) {
        $line = json_encode(['ts'=>gmdate('c'),'tag'=>$tag,'data'=>print_r($data, true)]);
    }
    @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}
