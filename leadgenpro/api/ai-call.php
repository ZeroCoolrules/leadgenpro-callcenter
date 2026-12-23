<?php
/**
 * LeadGen Pro - AI Voice Calling API
 * POST /api/ai-call.php - Trigger AI call
 * GET /api/ai-call.php?campaign_id=123 - Get call status
 */

require_once 'config.php';
require_once 'providers.php';
$method = $_SERVER['REQUEST_METHOD'];
$user_id = validateApiKey($pdo);

// Bland AI key: the server's BLAND_API_KEY first, then the user's saved integration.
$bland_key = providerKey('BLAND_API_KEY');
if ($bland_key === '') {
    $apiStmt = $pdo->prepare("SELECT api_key_encrypted FROM api_integrations WHERE user_id = ? AND service_name = 'bland_ai' AND is_active = true LIMIT 1");
    $apiStmt->execute([$user_id]);
    $bland_key = (string) ($apiStmt->fetchColumn() ?: '');
}

switch ($method) {
    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);

        $lead_id = intval($data['lead_id'] ?? 0);
        $campaign_id = intval($data['campaign_id'] ?? 0);
        $phone = sanitize($data['phone'] ?? '');
        $script = $data['script'] ?? '';

        if (empty($phone)) {
            jsonResponse(['success' => false, 'error' => 'Phone number required'], 400);
        }

        // No made-up calls: without a Bland AI key the request fails and says why.
        if ($bland_key === '') {
            jsonResponse([
                'success' => false,
                'error' => 'AI calling is not set up. Add BLAND_API_KEY on the server to place real calls.',
                'code' => 'not_configured'
            ], 503);
        }

        $callData = [
            'phone_number' => $phone,
            'task' => $script,
            'voice' => $data['voice'] ?? 'maya',
            'wait_for_greeting' => true,
            'record' => true,
            'amd' => true, // Answering machine detection
            'interruption_threshold' => 100,
            'temperature' => 0.7
        ];

        $ch = curl_init('https://api.bland.ai/call');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($callData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: ' . $bland_key,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200) {
            $result = json_decode($response, true);
            $call_id = $result['call_id'] ?? null;

            // Log to database
            if ($campaign_id && $lead_id && $call_id) {
                $stmt = $pdo->prepare("INSERT INTO campaign_leads 
                    (campaign_id, lead_id, ai_call_id, status, sent_at) 
                    VALUES (?, ?, ?, 'contacted', NOW())
                    ON DUPLICATE KEY UPDATE 
                    ai_call_id = VALUES(ai_call_id), 
                    status = VALUES(status)");
                $stmt->execute([$campaign_id, $lead_id, $call_id]);
            }

            jsonResponse([
                'success' => true,
                'message' => 'AI call initiated',
                'data' => $result
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'error' => 'Failed to initiate call',
                'details' => json_decode($response, true)
            ], 500);
        }
        break;

    case 'GET':
        // Get call status or campaign stats
        $campaign_id = intval($_GET['campaign_id'] ?? 0);
        $call_id = sanitize($_GET['call_id'] ?? '');

        if ($call_id) {
            // Get specific call status from Bland AI
            $ch = curl_init("https://api.bland.ai/call/$call_id");
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: ' . $bland_key]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $response = curl_exec($ch);
            curl_close($ch);

            jsonResponse([
                'success' => true,
                'data' => json_decode($response, true)
            ]);
        }

        if ($campaign_id) {
            // Get campaign call stats
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'contacted' THEN 1 ELSE 0 END) as contacted,
                    SUM(CASE WHEN status = 'responded' THEN 1 ELSE 0 END) as responded,
                    SUM(CASE WHEN ai_outcome = 'meeting_booked' THEN 1 ELSE 0 END) as meetings,
                    AVG(ai_call_duration) as avg_duration
                FROM campaign_leads 
                WHERE campaign_id = ?
            ");
            $stmt->execute([$campaign_id]);
            $stats = $stmt->fetch();

            jsonResponse(['success' => true, 'data' => $stats]);
        }

        jsonResponse(['success' => false, 'error' => 'Campaign ID or Call ID required'], 400);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}
?>
