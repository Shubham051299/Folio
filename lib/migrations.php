<?php

function run_migrations(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS schema_migrations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            filename TEXT NOT NULL UNIQUE,
            applied_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");

    $migrationDir = dirname(__DIR__) . '/migrations';

    if (!is_dir($migrationDir)) {
        return;
    }

    $files = glob($migrationDir . '/*.sql');
    sort($files);

    foreach ($files as $file) {
        $filename = basename($file);

        $stmt = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE filename = ?');
        $stmt->execute([$filename]);

        if ($stmt->fetch()) {
            continue;
        }

        $pdo->beginTransaction();

        try {
            $pdo->exec(file_get_contents($file));

            $stmt = $pdo->prepare('INSERT INTO schema_migrations (filename) VALUES (?)');
            $stmt->execute([$filename]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}