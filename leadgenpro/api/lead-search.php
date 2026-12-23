<?php
/**
 * LeadGen Pro - live lead search
 * GET /api/lead-search.php?type=status
 * GET /api/lead-search.php?type=businesses&q=dentists+in+St.+Louis,+MO
 * GET /api/lead-search.php?type=emails&domain=example.com[&name=Jane+Doe]
 *
 * Results come straight from the provider. Nothing here is made up; when a
 * provider isn't configured the request fails with 503 and says which key is
 * missing.
 */

require_once 'config.php';
require_once 'providers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}
$user_id = validateApiKey($pdo);
$type = $_GET['type'] ?? '';

if ($type === 'status') {
    jsonResponse(['success' => true, 'data' => providerStatus()]);
}

if ($type === 'businesses') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q === '') {
        jsonResponse(['success' => false, 'error' => 'Enter what to search for, e.g. "dentists in St. Louis, MO"'], 400);
    }
    $out = searchBusinesses($q, intval($_GET['limit'] ?? 20));
} elseif ($type === 'emails') {
    $domain = trim((string) ($_GET['domain'] ?? ''));
    if ($domain === '' || strpos($domain, '.') === false) {
        jsonResponse(['success' => false, 'error' => 'Enter a company website domain, e.g. example.com'], 400);
    }
    $out = searchEmails($domain, trim((string) ($_GET['name'] ?? '')), intval($_GET['limit'] ?? 10));
} else {
    jsonResponse(['success' => false, 'error' => 'Unknown search type'], 400);
}

if (isset($out['error'])) {
    jsonResponse(['success' => false, 'error' => $out['message'], 'code' => $out['error']],
        $out['error'] === 'not_configured' ? 503 : 502);
}
jsonResponse(['success' => true, 'data' => $out]);
