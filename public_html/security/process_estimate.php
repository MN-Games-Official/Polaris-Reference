<?php
declare(strict_types=1);
// process_estimate.php
// Background processor for age estimation jobs

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jobId = $_POST['job_id'] ?? '';
    if (!$jobId) exit;
    process_job($jobId);
    exit;
}

function process_job($jobId) {

$jobDir = __DIR__ . '/jobs/';
$jobFile = $jobDir . $jobId . '.json';

if (!file_exists($jobFile)) {
    exit(1);
}

$jobData = json_decode(file_get_contents($jobFile), true);
if (!$jobData) {
    exit(1);
}

// Update status to processing
$jobData['status'] = 'processing';
file_put_contents($jobFile, json_encode($jobData));

// Now, perform the API call
$apiKey = $jobData['api_key'];
$imageBaseUrl = $jobData['image_base_url'] ?? null;
$imageUrls = $jobData['image_urls'] ?? ($jobData['image_url'] ? [$jobData['image_url']] : []);
$tempFiles = $jobData['temp_files'] ?? ($jobData['temp_file'] ? [$jobData['temp_file']] : []);

$promptText = "Task: Estimate the person's EXACT chronological age as accurately as possible from the facial image. You must provide the closest possible estimate to their true age.

CRITICAL ACCURACY REQUIREMENTS:
- For teenagers (13-19 years old), you MUST bias estimates DOWNWARD, not upward
- Facial age estimation models systematically overestimate by 1-3 years for teens
- If the face shows any teenage characteristics, subtract 1-2 years from your initial estimate
- Prioritize: skin smoothness > facial structure > perceived maturity
- DO NOT assume adulthood unless you see clear adult facial features

TEENAGE CORRECTION FACTOR:
- Ages 13-15: Subtract 1.5-2 years from visual estimate
- Ages 16-18: Subtract 0.5-1.5 years from visual estimate
- Ages 19-21: Subtract 0-1 year from visual estimate

ANALYZE THESE FACIAL CUES CAREFULLY:
1. Skin texture: Smooth = younger, textured = older
2. Facial fat distribution: Round cheeks = younger
3. Jawline definition: Soft = younger, sharp = older
4. Eye area: No crow's feet = younger
5. Overall facial proportions: Childlike = younger

IMPORTANT: The subject is likely a teenager. Do NOT overestimate. When in doubt, estimate younger rather than older.

Output ONLY a JSON object with:
- \"age_range\": \"X-Y\" (where Y = X+2, e.g. \"14-16\")
- \"confidence\": 0.XX (realistic confidence level)";

// Combine multiple images into a single composite image (horizontal strip)
$combinedUrl = null;
if (count($tempFiles) > 1) {
    $imgs = [];
    foreach ($tempFiles as $tf) {
        if (!file_exists($tf)) continue;
        $data = @file_get_contents($tf);
        if ($data === false) continue;
        $im = @imagecreatefromstring($data);
        if ($im !== false) $imgs[] = $im;
    }
    if (count($imgs) > 0) {
        $widths = [];
        $heights = [];
        foreach ($imgs as $im) {
            $widths[] = imagesx($im);
            $heights[] = imagesy($im);
        }
        $totalW = array_sum($widths);
        $maxH = max($heights);
        $combined = imagecreatetruecolor($totalW, $maxH);
        $white = imagecolorallocate($combined, 255, 255, 255);
        imagefill($combined, 0, 0, $white);
        $x = 0;
        foreach ($imgs as $im) {
            $w = imagesx($im);
            $h = imagesy($im);
            imagecopyresampled($combined, $im, $x, 0, 0, 0, $w, $h, $w, $h);
            $x += $w;
            imagedestroy($im);
        }
        $combinedFilename = 'combined_' . $jobId . '.png';
        $combinedPath = __DIR__ . '/temp_images/' . $combinedFilename;
        imagepng($combined, $combinedPath, 9);
        imagedestroy($combined);
        // ensure combined file is cleaned up later
        $tempFiles[] = $combinedPath;
        // Use a public HTTP URL for the combined image (same base as originals)
        $combinedUrl = $imageBaseUrl
            ? $imageBaseUrl . $combinedFilename
            : 'data:image/png;base64,' . base64_encode(file_get_contents($combinedPath));
    }
}

// If unable to combine (single image), use the stored public URL for the first image
if ($combinedUrl === null) {
    $combinedUrl = $imageUrls[0] ?? null;
}

// Build message content with a single image_url referencing the combined image
$content = [ ['type' => 'text', 'text' => $promptText], ['type' => 'image_url', 'image_url' => ['url' => $combinedUrl]] ];

$payload = [
    'model' => 'gemini-3-flash-preview',
    'messages' => [ [ 'role' => 'user', 'content' => $content ] ],
    'temperature' => 0.0,
    'max_tokens' => 64
];

// cURL call to Abacus.ai API
$ch = curl_init('https://routellm.abacus.ai/v1/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $apiKey
]);
curl_setopt($ch, CURLOPT_TIMEOUT, 120); // longer timeout for image processing

$response = curl_exec($ch);
$curlErr = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// Cleanup temp files
if (is_array($tempFiles)) {
    foreach ($tempFiles as $tf) {
        if ($tf && file_exists($tf)) {
            @unlink($tf);
        }
    }
}

if ($response === false || $curlErr) {
    $jobData['status'] = 'error';
    $jobData['error'] = 'cURL error: ' . $curlErr;
    file_put_contents($jobFile, json_encode($jobData));
    exit(0);
}

$respJson = json_decode($response, true);
if ($respJson === null) {
    $jobData['status'] = 'error';
    $jobData['error'] = 'Non-JSON response';
    file_put_contents($jobFile, json_encode($jobData));
    exit(0);
}

// Extract text
$rawText = '';
if (isset($respJson['choices'][0]['message']['content'])) {
    $content = $respJson['choices'][0]['message']['content'];
    if (is_string($content)) {
        $rawText = $content;
    } elseif (is_array($content)) {
        foreach ($content as $part) {
            if (is_array($part) && isset($part['type']) && $part['type'] === 'text' && isset($part['text'])) {
                $rawText .= $part['text'];
            } elseif (is_string($part)) {
                $rawText .= $part;
            }
        }
    } else {
        $rawText = json_encode($content);
    }
} elseif (isset($respJson['text'])) {
    $rawText = $respJson['text'];
} else {
    $rawText = json_encode($respJson);
}
$rawText = trim($rawText);

// Parse structured JSON response first, fallback to patterns
$parsed = null;
$trimmed = trim($rawText);
// Attempt to decode JSON
if (($maybe = json_decode($trimmed, true)) !== null && is_array($maybe)) {
    $parsed = $maybe;
}

$ageRange = null;
$confidence = null;

if (is_array($parsed)) {
    if (!empty($parsed['age_range']) && is_string($parsed['age_range'])) {
        $ageRange = $parsed['age_range'];
    }
    if (isset($parsed['confidence'])) {
        $c = $parsed['confidence'];
        if (is_numeric($c)) {
            $confidence = floatval($c);
        }
    }
}

// Fallback: extract age_range like 14-18 anywhere in text
if ($ageRange === null) {
    if (preg_match('/(\d{1,2})\s*-\s*(\d{1,2})/', $trimmed, $m)) {
        $ageRange = $m[1] . '-' . $m[2];
    }
}

// Now, ensure age_range is exactly 2 years
if ($ageRange !== null && preg_match('/(\d{1,2})\s*-\s*(\d{1,2})/', $ageRange, $m)) {
    $min = intval($m[1]);
    $max = intval($m[2]);
    $midpoint = ($min + $max) / 2;
    $newMin = max(0, floor($midpoint - 1));
    $newMax = $newMin + 2;
    $ageRange = $newMin . '-' . $newMax;
}

// Fallback: extract confidence as decimal or percent
if ($confidence === null) {
    if (preg_match('/\b(0?\.\d+|1(?:\.0+)?)\b/', $trimmed, $m2)) {
        $confidence = floatval($m2[1]);
    } elseif (preg_match('/(\d{1,3})%/', $trimmed, $m3)) {
        $confidence = min(1.0, floatval($m3[1]) / 100.0);
    }
}

// Validate age range is within acceptable bounds (9-24)
if ($ageRange !== null && preg_match('/(\d{1,2})\s*-\s*(\d{1,2})/', $ageRange, $m)) {
    $minAge = intval($m[1]);
    $maxAge = intval($m[2]);
    
    if ($minAge < 9) {
        // Age too young - fail verification
        $jobData['status'] = 'completed';
        $jobData['result'] = [
            'age_range' => $ageRange,
            'confidence' => $confidence,
            'raw' => $rawText,
            'verification_status' => 'rejected',
            'rejection_reason' => 'Age appears to be below minimum threshold (under 9)'
        ];
        file_put_contents($jobFile, json_encode($jobData));
        return;
    }
    
    if ($minAge > 24) {
        // Age too old - fail verification
        $jobData['status'] = 'completed';
        $jobData['result'] = [
            'age_range' => $ageRange,
            'confidence' => $confidence,
            'raw' => $rawText,
            'verification_status' => 'rejected',
            'rejection_reason' => 'Age appears to be above maximum threshold (over 24)'
        ];
        file_put_contents($jobFile, json_encode($jobData));
        return;
    }
}

$jobData['status'] = 'completed';
$jobData['result'] = [
    'age_range' => $ageRange,
    'confidence' => $confidence,
    'raw' => $rawText,
    'verification_status' => 'approved'
];

file_put_contents($jobFile, json_encode($jobData));
}

?>