<?php
/**
 * Runs once at container start (docker-entrypoint.sh), never from the web.
 * - Waits for MySQL, then loads database.sql if the database is still empty.
 * - If ADMIN_PASSWORD is set, replaces the seeded admin password (admin123),
 *   so a fresh install is never reachable with the default login.
 * Any failure is logged and the web server starts anyway.
 */
$host = getenv('DB_HOST');
$name = getenv('DB_NAME');
if (!$host || !$name) {
    fwrite(STDERR, "[init-db] DB_HOST/DB_NAME not set, skipping.\n");
    exit(0);
}

$pdo = null;
for ($i = 0; $i < 30 && !$pdo; $i++) {
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    } catch (PDOException $e) {
        fwrite(STDERR, "[init-db] waiting for MySQL ({$e->getMessage()})\n");
        sleep(2);
    }
}
if (!$pdo) {
    fwrite(STDERR, "[init-db] could not reach MySQL, starting without it.\n");
    exit(0);
}

$hasUsers = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
if (!$hasUsers) {
    fwrite(STDERR, "[init-db] empty database, loading database.sql\n");
    $statements = [];
    $delimiter = ';';
    $buffer = '';
    $schema = is_file(__DIR__ . '/database.sql') ? __DIR__ . '/database.sql' : __DIR__ . '/../database.sql';
    foreach (file($schema) as $line) {
        if (preg_match('/^\s*DELIMITER\s+(\S+)/i', $line, $m)) {
            $delimiter = $m[1];
            continue;
        }
        if ($buffer === '' && preg_match('/^\s*(--|$)/', $line)) {
            continue;
        }
        $buffer .= $line;
        if (substr(rtrim($buffer), -strlen($delimiter)) === $delimiter) {
            $statements[] = substr(rtrim($buffer), 0, -strlen($delimiter));
            $buffer = '';
        }
    }
    foreach ($statements as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // Procedures/triggers can need extra MySQL privileges; the app runs without them.
            fwrite(STDERR, '[init-db] skipped: ' . strtok(trim($sql), "\n") . ' (' . $e->getMessage() . ")\n");
        }
    }
    fwrite(STDERR, '[init-db] ran ' . count($statements) . " statements\n");
}

// Repairs a bug in earlier installs: generateApiKey() in api/auth.php returns
// 'lgp_' + 64 hex chars (68 chars), but this column was VARCHAR(64), so every
// registration failed with a truncation error. Safe to run on every start.
try {
    $pdo->exec("ALTER TABLE users MODIFY COLUMN api_key VARCHAR(80) DEFAULT NULL");
} catch (PDOException $e) {
    fwrite(STDERR, '[init-db] could not widen users.api_key: ' . $e->getMessage() . "\n");
}

$adminPassword = getenv('ADMIN_PASSWORD');
if ($adminPassword) {
    $row = $pdo->query("SELECT id, password_hash FROM users WHERE email = 'admin@leadgenpro.com'")->fetch(PDO::FETCH_ASSOC);
    if ($row && password_verify('admin123', $row['password_hash'])) {
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($adminPassword, PASSWORD_BCRYPT), $row['id']]);
        fwrite(STDERR, "[init-db] replaced the default admin password with ADMIN_PASSWORD\n");
    }
}
