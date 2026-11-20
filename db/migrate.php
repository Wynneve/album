#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$dir = dirname(__DIR__) . '/db/migrations';
$pdo = Capsule::connection()->getPdo();

// Flat tracking table: no batches, just which migrations are applied
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        migration VARCHAR(255) PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

// Helper to get all applied migration identifiers
$getApplied = function () use ($pdo): array {
    return $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
};

// Helper to find all available base migration names (e.g., "001_create_members")
$getAllMigrations = function () use ($dir): array {
    $files = glob($dir . '/*.up.sql') ?: [];
    $names = array_map(fn($f) => basename($f, '.up.sql'), $files);
    sort($names);
    return $names;
};

// Resolve a CLI argument (like "001" or full "001_create_members") to the full name
$resolveMigration = function (?string $query) use ($getAllMigrations): string {
    if (!$query) {
        fwrite(STDERR, "Error: You must specify a migration name or prefix (e.g. '001').\n");
        exit(1);
    }
    $all = $getAllMigrations();
    $matches = array_filter($all, fn($m) => $m === $query || str_starts_with($m, $query));

    if (count($matches) === 0) {
        fwrite(STDERR, "Error: No migration found matching '{$query}'.\n");
        exit(1);
    }
    if (count($matches) > 1) {
        fwrite(STDERR, "Error: Ambiguous prefix '{$query}'. Matches: " . implode(', ', $matches) . "\n");
        exit(1);
    }
    return reset($matches);
};

$action = $argv[1] ?? 'status';
$target = $argv[2] ?? null;

switch ($action) {
    case 'status':
        $applied = $getApplied();
        $all = $getAllMigrations();

        echo "\nMigration status:\n";
        foreach ($all as $name) {
            $isApplied = in_array($name, $applied, true);
            printf("  [%s] %s\n", $isApplied ? 'x' : ' ', $name);
        }
        echo "\n";
        break;

    case 'up':
        $applied = $getApplied();

        // If a specific migration was provided, run just that one
        if ($target !== null) {
            $name = $resolveMigration($target);
            if (in_array($name, $applied, true)) {
                echo "Migration '{$name}' is already applied.\n";
                exit(0);
            }
            $toRun = [$name];
        } else {
            // Otherwise run all pending migrations in order
            $all = $getAllMigrations();
            $toRun = array_values(array_diff($all, $applied));
            if (empty($toRun)) {
                echo "Nothing to migrate. Database is up to date.\n";
                exit(0);
            }
        }

        foreach ($toRun as $name) {
            $file = "{$dir}/{$name}.up.sql";
            echo "Applying {$name} ... ";
            $pdo->exec(file_get_contents($file));
            
            $stmt = $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)');
            $stmt->execute([$name]);
            echo "OK\n";
        }
        break;

    case 'down':
        $name = $resolveMigration($target);
        $applied = $getApplied();

        if (!in_array($name, $applied, true)) {
            echo "Migration '{$name}' is not currently applied.\n";
            exit(0);
        }

        $file = "{$dir}/{$name}.down.sql";
        if (!file_exists($file)) {
            fwrite(STDERR, "Error: File '{$file}' not found.\n");
            exit(1);
        }

        echo "Reverting {$name} ... ";
        $pdo->exec(file_get_contents($file));

        $stmt = $pdo->prepare('DELETE FROM migrations WHERE migration = ?');
        $stmt->execute([$name]);
        echo "OK\n";
        break;

    case 'create':
        if (!$target) {
            fwrite(STDERR, "Usage: php bin/migrate.php create <migration_name>\n");
            exit(1);
        }
        $existing = $getAllMigrations();
        $nextNum = sprintf('%03d', count($existing) + 1);
        $slug = preg_replace('/[^a-z0-9_]+/i', '_', strtolower($target));
        $base = "{$nextNum}_{$slug}";

        file_put_contents("{$dir}/{$base}.up.sql", "-- Up migration\n");
        file_put_contents("{$dir}/{$base}.down.sql", "-- Down migration\n");
        echo "Created:\n  db/migrations/{$base}.up.sql\n  db/migrations/{$base}.down.sql\n";
        break;

    default:
        echo "Usage: php bin/migrate.php [status|up [name]|down <name>|create <name>]\n";
        exit(1);
}