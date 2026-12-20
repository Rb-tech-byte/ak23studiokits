<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - Automated Database Migration Runner (CLI Only)
 *
 * Safely evolves the production or local MySQL database during CI/CD deploys
 * without wiping existing customer, order, or settings data.
 *
 * Usage:
 *   php database/migrate.php                 # Run pending migrations
 *   php database/migrate.php --backup        # Backup DB to storage/backups/ first, then migrate
 *   php database/migrate.php --dry-run       # Show pending migrations without executing
 *   php database/migrate.php --status        # Show applied & pending migration status
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI execution only.\n");
}

$args = array_slice($argv, 1);
$doBackup = in_array('--backup', $args, true);
$dryRun   = in_array('--dry-run', $args, true);
$showStatus = in_array('--status', $args, true);

$rootDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$migrationsDir = __DIR__ . DIRECTORY_SEPARATOR . 'migrations';

require_once $rootDir . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fwrite(STDERR, "[ERR] Database connection (\$pdo) unavailable. Check .env credentials.\n");
    exit(1);
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/**
 * Optional pre-migration mysqldump backup (keeps latest 5 backups).
 */
function runPreMigrationBackup(string $rootDir): void
{
    $dbHost = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
    $dbPort = $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '3306';
    $dbName = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: '';
    $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: '';
    $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';

    if ($dbName === '' || $dbUser === '') {
        echo "[WARN] Skipping DB backup (DB_NAME or DB_USER empty).\n";
        return;
    }

    $backupDir = $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }

    $stamp = date('Ymd_His');
    $outFile = $backupDir . DIRECTORY_SEPARATOR . "db_{$dbName}_{$stamp}.sql";

    $mysqldump = trim((string)@shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where mysqldump 2>NUL' : 'command -v mysqldump 2>/dev/null'));
    if ($mysqldump === '') {
        echo "[WARN] mysqldump not found on PATH; skipping pre-migration backup.\n";
        return;
    }
    $mysqldumpBin = preg_split('/\r?\n/', $mysqldump)[0];

    // Pass password via MYSQL_PWD env var so it does not appear in process args
    $env = array_merge($_ENV, ['MYSQL_PWD' => $dbPass]);
    $cmd = sprintf(
        '%s --single-transaction --quick --host=%s --port=%s --user=%s %s',
        escapeshellarg($mysqldumpBin),
        escapeshellarg($dbHost),
        escapeshellarg((string)$dbPort),
        escapeshellarg($dbUser),
        escapeshellarg($dbName)
    );

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $outFile, 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = @proc_open($cmd, $descriptors, $pipes, $rootDir, $env);
    if (!is_resource($proc)) {
        echo "[WARN] Could not launch mysqldump; skipping backup.\n";
        return;
    }
    fclose($pipes[0]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    if ($exitCode !== 0 || !is_file($outFile) || filesize($outFile) === 0) {
        @unlink($outFile);
        echo "[WARN] mysqldump failed (exit {$exitCode}): " . trim((string)$stderr) . "\n";
        return;
    }

    // Compress if gzencode is available
    $finalPath = $outFile;
    if (function_exists('gzopen')) {
        $gzPath = $outFile . '.gz';
        $in = fopen($outFile, 'rb');
        $gz = gzopen($gzPath, 'wb6');
        if ($in && $gz) {
            while (!feof($in)) {
                gzwrite($gz, (string)fread($in, 1024 * 512));
            }
            fclose($in);
            gzclose($gz);
            @unlink($outFile);
            $finalPath = $gzPath;
        }
    }

    echo sprintf("[BACKUP] Saved %s (%.2f KB)\n", basename($finalPath), filesize($finalPath) / 1024);

    // Prune older backups, keeping the 5 most recent
    $files = glob($backupDir . DIRECTORY_SEPARATOR . 'db_*.sql*') ?: [];
    usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, 5) as $old) {
        @unlink($old);
    }
}

/**
 * Split a SQL script into individual statements, respecting quoted strings and comments.
 *
 * @return string[]
 */
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
            }
            continue;
        }

        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingle && !$inDouble && !$inBacktick) {
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
                $inLineComment = true;
                $i++;
                continue;
            }
            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            if ($inSingle && $next === "'") {
                $buffer .= "''";
                $i++;
                continue;
            }
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inDouble = !$inDouble;
            }
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

// 1. Ensure schema_migrations tracking table exists
$pdo->exec("
    CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `migration` VARCHAR(255) NOT NULL,
        `batch` INT UNSIGNED NOT NULL DEFAULT 1,
        `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_schema_migrations_name` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 2. Discover migration files
if (!is_dir($migrationsDir)) {
    echo "[INFO] No database/migrations directory found. Nothing to run.\n";
    exit(0);
}

$files = array_merge(
    glob($migrationsDir . DIRECTORY_SEPARATOR . '*.sql') ?: [],
    glob($migrationsDir . DIRECTORY_SEPARATOR . '*.php') ?: []
);
usort($files, static fn(string $a, string $b): int => strcmp(basename($a), basename($b)));

// 3. Load already-applied migrations
$appliedStmt = $pdo->query("SELECT migration, batch, executed_at FROM schema_migrations ORDER BY id ASC");
$appliedMap = [];
$maxBatch = 0;
foreach ($appliedStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $appliedMap[$row['migration']] = $row;
    $maxBatch = max($maxBatch, (int)$row['batch']);
}

if ($showStatus) {
    echo "=== AK23 Database Migration Status ===\n";
    foreach ($files as $file) {
        $name = basename($file);
        if (isset($appliedMap[$name])) {
            echo sprintf("  [APPLIED]  %-45s (batch %d, %s)\n", $name, $appliedMap[$name]['batch'], $appliedMap[$name]['executed_at']);
        } else {
            echo sprintf("  [PENDING]  %s\n", $name);
        }
    }
    exit(0);
}

$pending = array_values(array_filter(
    $files,
    static fn(string $f): bool => !isset($appliedMap[basename($f)])
));

if (empty($pending)) {
    echo "[OK] Database is up to date (0 pending migrations).\n";
    exit(0);
}

echo sprintf("[INFO] Found %d pending migration(s).\n", count($pending));

if ($dryRun) {
    foreach ($pending as $file) {
        echo "  [DRY-RUN] Would apply: " . basename($file) . "\n";
    }
    exit(0);
}

if ($doBackup) {
    runPreMigrationBackup($rootDir);
}

$nextBatch = $maxBatch + 1;
$insertStmt = $pdo->prepare("INSERT INTO schema_migrations (migration, batch) VALUES (?, ?)");

foreach ($pending as $file) {
    $name = basename($file);
    $ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    echo "[APPLY] {$name} ... ";

    try {
        if ($ext === 'sql') {
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Unable to read SQL file {$file}");
            }
            $statements = splitSqlStatements($sql);
            foreach ($statements as $stmtSql) {
                $pdo->exec($stmtSql);
            }
        } elseif ($ext === 'php') {
            $migrationFn = require $file;
            if (is_callable($migrationFn)) {
                $migrationFn($pdo);
            }
        }

        $insertStmt->execute([$name, $nextBatch]);
        echo "OK\n";
    } catch (Throwable $e) {
        echo "FAILED\n";
        fwrite(STDERR, "[ERR] Migration {$name} failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo sprintf("[DONE] Applied %d migration(s) in batch %d.\n", count($pending), $nextBatch);
exit(0);

