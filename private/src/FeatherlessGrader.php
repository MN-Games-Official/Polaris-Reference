<?php
/**
 * Featherless AI Grader
 * 
 * Uses Gemma-3-27B-IT through Featherless AI API to grade short answer questions.
 * 
 * Updates:
 * - Adds batch grading method gradeShortAnswersBatch to grade multiple short answers in one API call.
 * - Improves robustness of API calls and JSON extraction/parsing.
 * - Keeps single-question gradeShortAnswer for backwards compatibility.
 */

class FeatherlessGrader {
    // API Configuration constants
    const DEFAULT_MAX_TOKENS = 2000;
    const DEFAULT_TEMPERATURE = 0.7;
    
    private $apiKey;
    private $baseUrl;
    private $model;
    private $enabled = false;
    
    public function __construct() {
        // Ensure helper functions like debug_log are available
        if (file_exists(__DIR__ . '/Helpers.php')) {
            require_once __DIR__ . '/Helpers.php';
        }
        $this->apiKey = Env::get('FEATHERLESS_API_KEY');
        $this->baseUrl = Env::get('FEATHERLESS_BASE_URL', 'https://api.featherless.ai/v1');
        $this->model = Env::get('FEATHERLESS_MODEL', 'Qwen/Qwen3-8B');

        if (!$this->apiKey) {
            // Don't throw here; allow the application to function without the external grader.
            $this->enabled = false;
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] disabled: FEATHERLESS_API_KEY not configured');
        } else {
            $this->enabled = true;
        }
    }
    
    /**
     * Grade a single short answer question.
     *
     * @param string $questionText
     * @param string $answerText
     * @param string $gradingCriteria
     * @param int|float $maxScore
     * @return array ['score'=>float,'max_score'=>float,'feedback'=>string,'raw'=>string|null]
     */
    public function gradeShortAnswer($questionText, $answerText, $gradingCriteria, $maxScore) {
        $prompt = $this->buildGradingPrompt($questionText, $answerText, $gradingCriteria, $maxScore);
        if (empty($this->enabled)) {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] gradeShortAnswer: disabled, returning provisional score', ['max_score'=>$maxScore]);
            return ['score'=>round($maxScore/2,2),'max_score'=>$maxScore,'feedback'=>'Grading service unavailable','raw'=>null];
        }
        try {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] gradeShortAnswer: prompt built', ['question'=>$questionText,'answer'=>$answerText,'max_score'=>$maxScore]);
            $respText = $this->callApi($prompt, intval(Env::get('FEATHERLESS_MAX_TOKENS', self::DEFAULT_MAX_TOKENS)), floatval(Env::get('FEATHERLESS_TEMPERATURE', self::DEFAULT_TEMPERATURE)));
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] gradeShortAnswer: api response', $respText);
            $parsed = $this->parseGradingResponse($respText, $maxScore);
            $parsed['raw'] = $respText;
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] gradeShortAnswer: parsed', $parsed);
            return $parsed;
        } catch (Throwable $e) {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] gradeShortAnswer: exception', $e->getMessage());
            return ['score'=>round($maxScore/2,2),'max_score'=>$maxScore,'feedback'=>'Grading error; provisional','raw'=>null];
        }
    }

    /**
     * Batch-grade multiple short answer items in one API call.
     *
     * Input: array of items:
     *   [
     *     ['id'=> 'q1', 'question'=>'...', 'answer'=>'...', 'criteria'=>'...', 'max_score'=>10],
     *     ...
     *   ]
     *
     * Output: associative array keyed by id => ['score'=>float,'feedback'=>string,'max_score'=>float,'raw'=>string|null]
     */
    public function gradeShortAnswersBatch(array $items): array
    {
        if (empty($items)) return [];

        if (empty($this->enabled)) {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] batch: disabled, returning provisional results', ['count'=>count($items)]);
            $out = [];
            foreach ($items as $it) {
                $id = (string)($it['id'] ?? '');
                $out[$id] = ['score' => 0.0, 'feedback' => 'Grading service unavailable', 'max_score' => floatval($it['max_score'] ?? 0), 'raw' => null];
            }
            return $out;
        }

        $maxTokens = intval(Env::get('FEATHERLESS_MAX_TOKENS', self::DEFAULT_MAX_TOKENS));
        $temperature = floatval(Env::get('FEATHERLESS_TEMPERATURE', self::DEFAULT_TEMPERATURE));

        // Build prompt instructing strict JSON output
        $lines = [];
        $lines[] = "You are an objective grader for Roblox group application short-answer questions.";
        $lines[] = "You will be provided multiple items. For each item return an object with keys:";
        $lines[] = "  id   -> question id";
        $lines[] = "  score -> numeric score between 0 and the provided max_score";
        $lines[] = "  feedback -> short feedback string";
        $lines[] = "";
        $lines[] = "Return ONLY a single JSON object with key \"results\" whose value is an array of objects:";
        $lines[] = '{ "results": [ {"id":"q1","score":7,"feedback":"..."} , ... ] }';
        $lines[] = "Do NOT include extra text before or after the JSON.";
        $lines[] = "";
        foreach ($items as $i => $it) {
            $qid = $it['id'] ?? ("item" . $i);
            $qtext = $it['question'] ?? '';
            $ans = $it['answer'] ?? '';
            $crit = $it['criteria'] ?? '';
            $max = isset($it['max_score']) ? $it['max_score'] : ($it['max_score'] ?? 10);
            $lines[] = "ITEM {$i} (id={$qid})";
            $lines[] = "Max score: {$max}";
            $lines[] = "Question: {$qtext}";
            $lines[] = "Answer: {$ans}";
            if ($crit !== '') $lines[] = "Criteria: {$crit}";
            $lines[] = "";
        }
        $lines[] = "Return the JSON now.";
        $prompt = implode("\n", $lines);

        try {
            $resp = $this->callApi($prompt, $maxTokens, 0.0);
        } catch (Throwable $e) {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] batch: API call failed', $e->getMessage());
            $out = [];
            foreach ($items as $it) {
                $id = (string)($it['id'] ?? '');
                $out[$id] = ['score' => 0.0, 'feedback' => 'Grading failed (api error)', 'max_score' => floatval($it['max_score'] ?? 0), 'raw' => $e->getMessage()];
            }
            return $out;
        }

        // Try to extract JSON candidate
        $candidate = $this->extractJson($resp);
        if ($candidate === null) {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] batch: no JSON found in response', $resp);
            // fallback: return zero scores with message
            $out = [];
            foreach ($items as $it) {
                $id = (string)($it['id'] ?? '');
                $out[$id] = ['score' => 0.0, 'feedback' => 'Grading failed (no parse)', 'max_score' => floatval($it['max_score'] ?? 0), 'raw' => $resp];
            }
            return $out;
        }

        $decoded = json_decode($candidate, true);
        if ($decoded === null) {
            if (function_exists('debug_log')) debug_log('[FeatherlessGrader] batch: JSON decode failed for candidate', $candidate);
            $out = [];
            foreach ($items as $it) {
                $id = (string)($it['id'] ?? '');
                $out[$id] = ['score' => 0.0, 'feedback' => 'Grading decode error', 'max_score' => floatval($it['max_score'] ?? 0), 'raw' => $resp];
            }
            return $out;
        }

        // Accept either top-level results or decoded['results']
        $results = null;
        if (isset($decoded['results']) && is_array($decoded['results'])) {
            $results = $decoded['results'];
        } elseif (is_array($decoded) && array_keys($decoded) === range(0, count($decoded)-1) && isset($decoded[0]['id'])) {
            // top-level array
            $results = $decoded;
        } else {
            // try to locate array inside
            foreach ($decoded as $v) {
                if (is_array($v) && isset($v[0]) && isset($v[0]['id'])) {
                    $results = $v;
                    break;
                }
            }
        }

        $out = [];
        if (is_array($results)) {
            foreach ($results as $r) {
                $id = isset($r['id']) ? (string)$r['id'] : null;
                if ($id === null) continue;
                $score = isset($r['score']) ? floatval($r['score']) : 0.0;
                $feedback = isset($r['feedback']) ? (string)$r['feedback'] : '';
                $out[$id] = ['score' => $score, 'feedback' => $feedback, 'max_score' => isset($r['max_score']) ? floatval($r['max_score']) : 0.0, 'raw' => $resp];
            }
        }

        // Ensure every requested id has an entry
        foreach ($items as $it) {
            $id = (string)($it['id'] ?? '');
            if (!isset($out[$id])) {
                $out[$id] = ['score' => 0.0, 'feedback' => 'No result returned', 'max_score' => floatval($it['max_score'] ?? 0), 'raw' => $resp];
            }
        }

        return $out;
    }
    
    /**
     * Build single-question grading prompt
     */
    private function buildGradingPrompt($questionText, $answerText, $gradingCriteria, $maxScore) {
        return <<<PROMPT
You are an unbiased grader for a Roblox group application system.

Question: {$questionText}
Applicant Answer: {$answerText}
Grading Criteria: {$gradingCriteria}
Maximum Score: {$maxScore}

Please grade this answer fairly and objectively. Consider:
- Relevance to the question
- Quality and depth of the response
- Adherence to the grading criteria
- Completeness of the answer

Respond ONLY in valid JSON format with this exact structure:
{
  "score": [number between 0 and {$maxScore}],
  "max_score": {$maxScore},
  "feedback": "[brief explanation of the score]"
}

Do not include any text before or after the JSON object.
PROMPT;
    }
    
    /**
     * Call Featherless AI API.
     * Returns raw text (string) from model (first choice text or full response as string).
     *
     * @param string $prompt
     * @param int $maxTokens
     * @param float $temperature
     * @return string
     * @throws Exception on HTTP/curl failure
     */
    private function callApi(string $prompt, int $maxTokens = self::DEFAULT_MAX_TOKENS, float $temperature = self::DEFAULT_TEMPERATURE): string
    {
        $payload = [
            'model' => $this->model,
            'prompt' => $prompt,
            'max_tokens' => $maxTokens,
            'temperature' => $temperature
        ];
        $ch = curl_init(rtrim($this->baseUrl, '/') . '/completions');
        $jsonPayload = json_encode($payload);
        if (function_exists('debug_log')) debug_log('[FeatherlessGrader] callApi.request', ['url' => rtrim($this->baseUrl, '/') . '/completions', 'payload' => $payload]);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json'
            ],
            CURLOPT_TIMEOUT => 60
        ]);

        $start = microtime(true);
        $response = curl_exec($ch);
        $info = curl_getinfo($ch);
        $httpCode = $info['http_code'] ?? 0;
        $err = curl_error($ch);
        curl_close($ch);
        $elapsed = round((microtime(true) - $start) * 1000, 2);

        if (function_exists('debug_log')) debug_log('[FeatherlessGrader] callApi.response', ['http_code' => $httpCode, 'elapsed_ms' => $elapsed, 'curl_info' => $info, 'error' => $err, 'response' => $response]);

        if ($err) {
            throw new Exception("API request failed: " . $err);
        }
        if ($httpCode >= 400) {
            // include full response when available
            throw new Exception("API returned HTTP {$httpCode}: " . ($response ?? ''));
        }

        // Response format may vary; try to extract text field if present
        $decoded = json_decode($response, true);
        if (is_array($decoded)) {
            // Common formats: choices[0].text or output/choices/... or simply text
            if (isset($decoded['choices'][0]['text'])) return $decoded['choices'][0]['text'];
            if (isset($decoded['output'][0]['content'])) return is_string($decoded['output'][0]['content']) ? $decoded['output'][0]['content'] : json_encode($decoded['output'][0]['content']);
            // fallback to JSON-encoded response
            return json_encode($decoded);
        }

        // If response wasn't JSON, return raw string
        return (string)$response;
    }
    
    /**
     * Parse grading response (single-question)
     * Returns ['score'=>float,'max_score'=>float,'feedback'=>string]
     */
    private function parseGradingResponse($responseText, $maxScore) {
        $responseText = trim($responseText);

        // Attempt to find JSON object containing "score"
        $json = $this->extractJson($responseText);
        if ($json !== null) {
            $decoded = json_decode($json, true);
            if (is_array($decoded) && isset($decoded['score'])) {
                $score = max(0, min($maxScore, floatval($decoded['score'])));
                return ['score' => $score, 'max_score' => $maxScore, 'feedback' => $decoded['feedback'] ?? ''];
            }
        }

        // Try to parse if entire response is JSON
        $attempt = json_decode($responseText, true);
        if (is_array($attempt) && isset($attempt['score'])) {
            $score = max(0, min($maxScore, floatval($attempt['score'])));
            return ['score' => $score, 'max_score' => $maxScore, 'feedback' => $attempt['feedback'] ?? ''];
        }

        // Try to find numbers like "7/10" or "7 out of 10"
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*(?:\/|out of)\s*([0-9]+(?:\.[0-9]+)?)/i', $responseText, $m)) {
            $num = floatval($m[1]);
            $den = floatval($m[2]) ?: $maxScore;
            $scaled = max(0, min($maxScore, ($num / $den) * $maxScore));
            return ['score' => round($scaled, 2), 'max_score' => $maxScore, 'feedback' => $responseText];
        }

        // Try to extract "score": 7 pattern
        if (preg_match('/"score"\s*:\s*([0-9]+(?:\.[0-9]+)?)/i', $responseText, $m2)) {
            $score = max(0, min($maxScore, floatval($m2[1])));
            return ['score' => $score, 'max_score' => $maxScore, 'feedback' => $responseText];
        }

        // Unparseable -> provisional half score
        return ['score' => round($maxScore / 2, 2), 'max_score' => $maxScore, 'feedback' => 'Unable to parse grading response'];
    }

    /**
     * Extract first JSON object from a block of text (robust)
     * Returns JSON string or null
     */
    private function extractJson(string $text): ?string
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) return null;
        $candidate = substr($text, $start, $end - $start + 1);
        // Validate
        if (json_decode($candidate, true) !== null) return $candidate;

        // Try to find a more precise object containing "score"
        if (preg_match('/\{[^}]*"score"[^}]*\}/s', $text, $m)) {
            if (json_decode($m[0], true) !== null) return $m[0];
        }

        return null;
    }
}


