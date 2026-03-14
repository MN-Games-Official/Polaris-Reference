<?php
    // private/src/PromotionService.php
    // Replacement PromotionService that accepts an API key passed from rank.php
    class PromotionService {
        private $apiKey;

        public function __construct(string $apiKey) {
            if (empty($apiKey)) {
                throw new Exception('PromotionService requires a non-empty API key');
            }
            $this->apiKey = $apiKey;
            $this->log('construct', ['key_preview' => substr($this->apiKey,0,8) . '...' . substr($this->apiKey,-8), 'len' => strlen($this->apiKey)]);
        }

        private function log(string $tag, $data = null) {
            $payload = is_string($data) ? $data : (is_null($data) ? null : $data);
            // Mask apiKey preview when logging
            if (is_array($payload) && isset($payload['apiKey'])) $payload['apiKey'] = '***REDACTED***';
            // Existing error_log fallback
            $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);
            error_log('[PromotionService] ' . $tag . ' ' . json_encode($payload) . ' BT:' . json_encode(array_slice($bt,0,5)));
            // Write structured debug to promotion_debug.log if available
            if (file_exists(__DIR__ . '/logger.php')) {
                require_once __DIR__ . '/logger.php';
                promotion_debug_log($tag, ['payload'=>$payload, 'backtrace'=>array_slice($bt,0,6)]);
            }
        }

        public function promoteUser($groupId, $userId, $targetRank) {
            $this->log('promoteUser.start', ['groupId'=>$groupId,'userId'=>$userId,'targetRank'=>$targetRank]);

            $membership = $this->getMembership($groupId, $userId);
            if (!$membership || !isset($membership['path'])) {
                $this->log('promoteUser.no_membership', ['membership'=>$membership]);
                return ['success'=>false,'message'=>'User is not a member of the group','raw_response'=>null];
            }

            $rolesMap = $this->getRolesMap($groupId);
            $this->log('promoteUser.roles_map', ['roles_map_sample' => array_slice($rolesMap,0,10)]);

            // Normalize $targetRank: callers may pass a rank number (e.g., 218) or a role path
            // like "groups/<groupId>/roles/<n>" where <n> might be a rank (218) or a role id.
            $this->log('promoteUser.normalize_target_rank', ['raw_target' => $targetRank]);

            $targetRoleId = null;
            // If passed as a string path, try extract the trailing number
            if (is_string($targetRank) && preg_match('#/roles/(\d+)$#', $targetRank, $m)) {
                $num = intval($m[1]);
                // If the number corresponds to a rank -> map to role id
                if (isset($rolesMap[$num])) {
                    $targetRoleId = $rolesMap[$num];
                } elseif (in_array($num, $rolesMap, true)) {
                    // The caller supplied an actual role id in the path
                    $targetRoleId = $num;
                }
            }

            // If caller passed plain numeric (rank or role id)
            if ($targetRoleId === null && is_numeric($targetRank)) {
                $num = intval($targetRank);
                if (isset($rolesMap[$num])) {
                    $targetRoleId = $rolesMap[$num];
                } elseif (in_array($num, $rolesMap, true)) {
                    $targetRoleId = $num;
                }
            }

            // If still not found, maybe caller supplied the full role id as a string (not path)
            if ($targetRoleId === null && is_string($targetRank) && ctype_digit($targetRank)) {
                $num = intval($targetRank);
                if (in_array($num, $rolesMap, true)) $targetRoleId = $num;
            }

            if ($targetRoleId === null) {
                $this->log('promoteUser.target_rank_missing', ['targetRank'=>$targetRank, 'roles_map_keys' => array_keys($rolesMap)]);
                return ['success'=>false,'message'=>"Target rank {$targetRank} does not exist in the group"];
            }

            $this->log('promoteUser.chosen_role', ['targetRoleId' => $targetRoleId]);
            $result = $this->updateMembershipRole($groupId, $membership['path'], $targetRoleId);

            $this->log('promoteUser.result', ['attempted_role'=>$targetRoleId,'result'=>$result]);

            if (!$result['success'] && strpos($result['message'] ?? '', 'Cannot change the role') !== false) {
                $result['success'] = true;
                $result['message'] = 'User already has the target role';
            }

            return $result;
        }

        public function getMembership($groupId, $userId) {
            $this->log('getMembership.start', ['groupId'=>$groupId,'userId'=>$userId]);

            $filterRaw = "user=='users/{$userId}'";
            $filterEncoded = urlencode($filterRaw);
            $url = "https://apis.roblox.com/cloud/v2/groups/{$groupId}/memberships?maxPageSize=1&filter={$filterEncoded}";

            $this->log('getMembership.url', ['url'=>$url]);

            $ch = curl_init($url);
            $reqHeaders = ['x-api-key: ' . $this->apiKey];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $reqHeaders,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HEADER => true
            ]);

            $start = microtime(true);
            $response_raw = curl_exec($ch);
            $info = curl_getinfo($ch);
            $httpCode = $info['http_code'] ?? 0;
            $curlError = curl_error($ch);
            curl_close($ch);
            $elapsed = round((microtime(true) - $start) * 1000, 2);

            $header_size = isset($info['header_size']) ? (int)$info['header_size'] : 0;
            $response_headers = $header_size > 0 ? substr($response_raw, 0, $header_size) : '';
            $response = $header_size > 0 ? substr($response_raw, $header_size) : $response_raw;

            $this->log('getMembership.curl_info', ['httpCode'=>$httpCode,'elapsed_ms'=>$elapsed,'request_headers'=>$reqHeaders,'curl_info'=>$info,'response_headers'=>$response_headers,'response_body_preview'=>substr((string)$response,0,4096)]);
            if ($curlError) { $this->log('getMembership.curl_error', ['err'=>$curlError,'response_headers'=>$response_headers,'response_body'=>$response,'curl_info'=>$info]); return null; }
            if ($httpCode !== 200) { $this->log('getMembership.non200', ['http'=>$httpCode,'response_headers'=>$response_headers,'response_body'=>$response,'curl_info'=>$info]); return null; }

            $data = json_decode($response, true);
            if (!isset($data['groupMemberships'][0])) { $this->log('getMembership.not_found', ['resp'=>$response]); return null; }
            $membership = $data['groupMemberships'][0];
            $this->log('getMembership.found', ['membership'=>$membership]);
            return ['path'=>$membership['path'] ?? null, 'role'=>$membership['role'] ?? null];
        }

        // Expose roles map retrieval publicly so external callers (e.g., rank.php) can inspect
        public function getRolesMap($groupId) {
            $this->log('getRolesMap.start', ['groupId'=>$groupId]);
            $url = "https://groups.roblox.com/v1/groups/{$groupId}/roles";

            $ch = curl_init($url);
            $reqHeaders = [];
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HEADER => true]);
            $start = microtime(true);
            $response_raw = curl_exec($ch);
            $info = curl_getinfo($ch);
            curl_close($ch);
            $elapsed = round((microtime(true) - $start) * 1000, 2);

            $header_size = isset($info['header_size']) ? (int)$info['header_size'] : 0;
            $response_headers = $header_size > 0 ? substr($response_raw, 0, $header_size) : '';
            $response = $header_size > 0 ? substr($response_raw, $header_size) : $response_raw;

            $this->log('getRolesMap.curl_info', ['url'=>$url,'elapsed_ms'=>$elapsed,'request_headers'=>$reqHeaders,'curl_info'=>$info,'response_headers'=>$response_headers,'response_body_preview'=>substr((string)$response,0,4096)]);

            $data = json_decode($response, true);
            $map = [];
            $roles = $data['roles'] ?? ($data['groupRoles'] ?? []);
            foreach ($roles as $role) {
                if (isset($role['rank']) && isset($role['id'])) {
                    $map[intval($role['rank'])] = $role['id'];
                }
            }
            $this->log('getRolesMap.result', ['count'=>count($map),'sample'=>array_slice($map,0,10)]);
            return $map;
        }

        private function updateMembershipRole($groupId, $membershipPath, $targetRoleId) {
            $this->log('updateMembershipRole.start', ['groupId'=>$groupId,'membershipPath'=>$membershipPath,'targetRoleId'=>$targetRoleId]);
            $parts = explode('/', $membershipPath);
            $membershipId = end($parts);

            $url = "https://apis.roblox.com/cloud/v2/groups/{$groupId}/memberships/{$membershipId}";
            $payload = ['role' => "groups/{$groupId}/roles/{$targetRoleId}"];

            $this->log('updateMembershipRole.request', ['url'=>$url,'payload'=>$payload]);

            $ch = curl_init($url);
            $bodyJson = json_encode($payload);
            $reqHeaders = ['x-api-key: ' . $this->apiKey, 'Content-Type: application/json'];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'PATCH',
                CURLOPT_POSTFIELDS => $bodyJson,
                CURLOPT_HTTPHEADER => $reqHeaders,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HEADER => true
            ]);

            $start = microtime(true);
            $response_raw = curl_exec($ch);
            $info = curl_getinfo($ch);
            $httpCode = $info['http_code'] ?? 0;
            $curlErr = curl_error($ch);
            curl_close($ch);
            $elapsed = round((microtime(true) - $start) * 1000, 2);

            $header_size = isset($info['header_size']) ? (int)$info['header_size'] : 0;
            $response_headers = $header_size > 0 ? substr($response_raw, 0, $header_size) : '';
            $response = $header_size > 0 ? substr($response_raw, $header_size) : $response_raw;

            $this->log('updateMembershipRole.curl_info', ['http'=>$httpCode,'elapsed_ms'=>$elapsed,'request_headers'=>$reqHeaders,'request_body'=>$bodyJson,'curl_info'=>$info,'response_headers'=>$response_headers,'response_body_preview'=>substr((string)$response,0,4096),'curl_error'=>$curlErr]);

            if ($curlErr) {
                return ['success'=>false,'message'=>'Curl error: '.$curlErr,'raw_response'=>$response];
            }

            $success = ($httpCode === 200);
            $respData = json_decode($response, true);

            $message = $success ? 'User promoted successfully' : ("Promotion failed: HTTP {$httpCode} - " . ($respData['message'] ?? $response));
            return ['success'=>$success,'message'=>$message,'raw_response'=>$response];
        }

        public function createGamePass($universeId, $name, $description, $imageData, $isForSale, $price, $isRegionalPricingEnabled) {
            $this->log('createGamePass.start', ['universeId'=>$universeId,'name'=>$name,'description'=>$description,'isForSale'=>$isForSale,'price'=>$price,'isRegionalPricing'=>$isRegionalPricingEnabled]);

            $url = "https://apis.roblox.com/game-passes/v1/universes/{$universeId}/game-passes";
            $boundary = '----FormBoundary' . md5(time());

            $body = "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"name\"\r\n\r\n{$name}\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"description\"\r\n\r\n{$description}\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"imageFile\"; filename=\"image.png\"\r\n";
            $body .= "Content-Type: image/png\r\n\r\n";
            $body .= $imageData . "\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"isForSale\"\r\n\r\n" . ($isForSale ? 'true' : 'false') . "\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"price\"\r\n\r\n{$price}\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"isRegionalPricingEnabled\"\r\n\r\n" . ($isRegionalPricingEnabled ? 'true' : 'false') . "\r\n";
            $body .= "--{$boundary}--\r\n";

            $ch = curl_init($url);
            $reqHeaders = ['x-api-key: ' . $this->apiKey, 'Content-Type: multipart/form-data; boundary=' . $boundary];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $reqHeaders,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADER => true
            ]);

            $start = microtime(true);
            $response_raw = curl_exec($ch);
            $info = curl_getinfo($ch);
            $httpCode = $info['http_code'] ?? 0;
            $curlErr = curl_error($ch);
            curl_close($ch);
            $elapsed = round((microtime(true) - $start) * 1000, 2);

            $header_size = isset($info['header_size']) ? (int)$info['header_size'] : 0;
            $response_headers = $header_size > 0 ? substr($response_raw, 0, $header_size) : '';
            $response = $header_size > 0 ? substr($response_raw, $header_size) : $response_raw;

            $this->log('createGamePass.curl_info', ['http'=>$httpCode,'elapsed_ms'=>$elapsed,'request_headers'=>$reqHeaders,'request_body_size'=>strlen($body),'response_headers'=>$response_headers,'response_body_preview'=>substr((string)$response,0,4096),'curl_error'=>$curlErr]);

            if ($curlErr) {
                return ['success'=>false,'message'=>'Curl error: '.$curlErr];
            }

            $success = ($httpCode === 200);
            $respData = json_decode($response, true);
            $message = $success ? 'Game pass created' : ("Failed: HTTP {$httpCode} - " . ($respData['message'] ?? $response));
            return ['success'=>$success,'message'=>$message,'gamePassId'=>$respData['gamePassId'] ?? null,'raw_response'=>$response];
        }

        public function updateGamePass($universeId, $gamePassId, $name, $description, $imageData, $isForSale, $price, $isRegionalPricingEnabled) {
            $this->log('updateGamePass.start', ['universeId'=>$universeId,'gamePassId'=>$gamePassId,'name'=>$name,'description'=>$description,'isForSale'=>$isForSale,'price'=>$price,'isRegionalPricing'=>$isRegionalPricingEnabled]);

            $url = "https://apis.roblox.com/game-passes/v1/universes/{$universeId}/game-passes/{$gamePassId}";
            $boundary = '----FormBoundary' . md5(time());

            $body = "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"name\"\r\n\r\n{$name}\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"description\"\r\n\r\n{$description}\r\n";
            if ($imageData) {
                $body .= "--{$boundary}\r\n";
                $body .= "Content-Disposition: form-data; name=\"file\"; filename=\"image.png\"\r\n";
                $body .= "Content-Type: image/png\r\n\r\n";
                $body .= $imageData . "\r\n";
            }
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"isForSale\"\r\n\r\n" . ($isForSale ? 'true' : 'false') . "\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"price\"\r\n\r\n{$price}\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"isRegionalPricingEnabled\"\r\n\r\n" . ($isRegionalPricingEnabled ? 'true' : 'false') . "\r\n";
            $body .= "--{$boundary}--\r\n";

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'PATCH',
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['x-api-key: ' . $this->apiKey, 'Content-Type: multipart/form-data; boundary=' . $boundary],
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADER => true
            ]);

            $start = microtime(true);
            $response_raw = curl_exec($ch);
            $info = curl_getinfo($ch);
            $httpCode = $info['http_code'] ?? 0;
            $curlErr = curl_error($ch);
            curl_close($ch);
            $elapsed = round((microtime(true) - $start) * 1000, 2);

            $header_size = isset($info['header_size']) ? (int)$info['header_size'] : 0;
            $response_headers = $header_size > 0 ? substr($response_raw, 0, $header_size) : '';
            $response = $header_size > 0 ? substr($response_raw, $header_size) : $response_raw;

            $this->log('updateGamePass.curl_info', ['http'=>$httpCode,'elapsed_ms'=>$elapsed,'request_headers'=>['x-api-key: ' . $this->apiKey,'Content-Type: multipart/form-data; boundary=' . $boundary],'request_body_size'=>strlen($body),'response_headers'=>$response_headers,'response_body_preview'=>substr((string)$response,0,4096),'curl_error'=>$curlErr]);

            if ($curlErr) {
                return ['success'=>false,'message'=>'Curl error: '.$curlErr];
            }

            $success = ($httpCode === 200);
            $respData = json_decode($response, true);
            $message = $success ? 'Game pass updated' : ("Failed: HTTP {$httpCode} - " . ($respData['message'] ?? $response));
            return ['success'=>$success,'message'=>$message,'raw_response'=>$response];
        }
    }




