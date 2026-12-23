<?php
/**
 * LeadGen Pro - live data providers
 *
 * Keys come from the server environment first (Docker/Dokploy/Render
 * "Environment" settings). On a classic cPanel/Bluehost install where you
 * can't set environment variables, copy api/keys.local.php.example to
 * api/keys.local.php and fill it in. That file is git-ignored and blocked
 * from the web by api/.htaccess.
 *
 *   GOOGLE_PLACES_API_KEY  business search (Lead Finder)
 *   HUNTER_API_KEY         email search and verification (Email Hunter)
 *   BLAND_API_KEY          AI voice calls (optional)
 */

if (!defined('LEADGEN_PRO')) {
    http_response_code(403);
    exit();
}

function providerKey($name) {
    $value = getenv($name);
    if ($value !== false && trim($value) !== '') {
        return trim($value);
    }
    static $local = null;
    if ($local === null) {
        $file = __DIR__ . '/keys.local.php';
        $local = is_file($file) ? (array) (include $file) : [];
    }
    $value = $local[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

function providerStatus() {
    return [
        'business_search' => providerKey('GOOGLE_PLACES_API_KEY') !== '',
        'email_search' => providerKey('HUNTER_API_KEY') !== '',
        'ai_calls' => providerKey('BLAND_API_KEY') !== '',
    ];
}

/** Small curl helper. Returns [httpCode, decodedJson|null, curlError]. */
function providerRequest($method, $url, $headers = [], $body = null) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $raw === false ? null : json_decode($raw, true), $error];
}

/**
 * Real business listings from Google Places API (New) Text Search.
 * https://developers.google.com/maps/documentation/places/web-service/text-search
 */
function searchBusinesses($query, $limit = 20) {
    $key = providerKey('GOOGLE_PLACES_API_KEY');
    if ($key === '') {
        return ['error' => 'not_configured', 'message' => 'Business search needs GOOGLE_PLACES_API_KEY on the server.'];
    }
    $fields = 'places.id,places.displayName,places.formattedAddress,places.addressComponents,'
        . 'places.nationalPhoneNumber,places.internationalPhoneNumber,places.websiteUri,'
        . 'places.primaryTypeDisplayName,places.businessStatus,places.rating,places.userRatingCount,places.googleMapsUri';
    [$code, $data, $err] = providerRequest('POST', 'https://places.googleapis.com/v1/places:searchText', [
        'Content-Type: application/json',
        'X-Goog-Api-Key: ' . $key,
        'X-Goog-FieldMask: ' . $fields,
    ], json_encode(['textQuery' => $query, 'pageSize' => max(1, min(20, (int) $limit))]));

    if ($code !== 200 || !is_array($data)) {
        $msg = $data['error']['message'] ?? ($err ?: 'Google Places returned HTTP ' . $code);
        return ['error' => 'provider_error', 'message' => $msg];
    }

    $results = [];
    foreach ($data['places'] ?? [] as $p) {
        if (($p['businessStatus'] ?? 'OPERATIONAL') !== 'OPERATIONAL') {
            continue; // skip closed businesses
        }
        $city = $state = $zip = '';
        foreach ($p['addressComponents'] ?? [] as $c) {
            $types = $c['types'] ?? [];
            if (in_array('locality', $types)) $city = $c['longText'] ?? '';
            if (in_array('administrative_area_level_1', $types)) $state = $c['shortText'] ?? '';
            if (in_array('postal_code', $types)) $zip = $c['longText'] ?? '';
        }
        $website = $p['websiteUri'] ?? '';
        $results[] = [
            'place_id' => $p['id'] ?? '',
            'company_name' => $p['displayName']['text'] ?? '',
            'phone' => $p['internationalPhoneNumber'] ?? ($p['nationalPhoneNumber'] ?? ''),
            'phone_display' => $p['nationalPhoneNumber'] ?? ($p['internationalPhoneNumber'] ?? ''),
            'website' => $website,
            'domain' => $website ? preg_replace('/^www\./', '', (string) parse_url($website, PHP_URL_HOST)) : '',
            'address' => $p['formattedAddress'] ?? '',
            'city' => $city,
            'state' => $state,
            'zip_code' => $zip,
            'industry' => $p['primaryTypeDisplayName']['text'] ?? '',
            'rating' => $p['rating'] ?? null,
            'reviews' => $p['userRatingCount'] ?? 0,
            'maps_url' => $p['googleMapsUri'] ?? '',
        ];
    }
    return ['results' => $results];
}

/**
 * Real email addresses from Hunter.io.
 * With a full name: Email Finder. Without: Domain Search.
 * https://hunter.io/api-documentation/v2
 */
function searchEmails($domain, $fullName = '', $limit = 10) {
    $key = providerKey('HUNTER_API_KEY');
    if ($key === '') {
        return ['error' => 'not_configured', 'message' => 'Email search needs HUNTER_API_KEY on the server.'];
    }
    $domain = strtolower(trim($domain));
    $domain = preg_replace('#^https?://#', '', $domain);
    $domain = preg_replace('#^www\.#', '', $domain);
    $domain = explode('/', $domain)[0];

    if ($fullName !== '') {
        $url = 'https://api.hunter.io/v2/email-finder?' . http_build_query([
            'domain' => $domain, 'full_name' => $fullName, 'api_key' => $key,
        ]);
    } else {
        $url = 'https://api.hunter.io/v2/domain-search?' . http_build_query([
            'domain' => $domain, 'limit' => max(1, min(100, (int) $limit)), 'api_key' => $key,
        ]);
    }
    [$code, $data, $err] = providerRequest('GET', $url);
    if ($code !== 200 || !is_array($data)) {
        $msg = $data['errors'][0]['details'] ?? ($err ?: 'Hunter returned HTTP ' . $code);
        return ['error' => 'provider_error', 'message' => $msg];
    }

    $d = $data['data'] ?? [];
    $rows = $fullName !== '' ? (empty($d['email']) ? [] : [[
        'value' => $d['email'],
        'first_name' => $d['first_name'] ?? '',
        'last_name' => $d['last_name'] ?? '',
        'position' => $d['position'] ?? '',
        'confidence' => $d['score'] ?? null,
        'verification' => ['status' => $d['verification']['status'] ?? null],
        'linkedin' => $d['linkedin_url'] ?? '',
        'phone_number' => $d['phone_number'] ?? '',
    ]]) : ($d['emails'] ?? []);

    $results = [];
    foreach ($rows as $e) {
        $results[] = [
            'email' => $e['value'] ?? '',
            'first_name' => $e['first_name'] ?? '',
            'last_name' => $e['last_name'] ?? '',
            'job_title' => $e['position'] ?? '',
            'confidence' => $e['confidence'] ?? null,
            'verification' => $e['verification']['status'] ?? null,
            'linkedin_url' => $e['linkedin'] ?? '',
            'phone' => $e['phone_number'] ?? '',
            'type' => $e['type'] ?? '',
        ];
    }
    return [
        'results' => $results,
        'company_name' => $d['organization'] ?? ($d['company'] ?? ''),
        'domain' => $domain,
    ];
}
