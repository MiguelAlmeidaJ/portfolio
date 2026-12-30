<?php
declare(strict_types=1);

final class MigrationException extends RuntimeException {}

function migration_catalog(): array {
    $directory = __DIR__ . '/migrations';
    if (!is_dir($directory) || !is_readable($directory)) {
        throw new MigrationException('A pasta de migrações não está disponível na instalação.');
    }
    $files = glob($directory . '/*.php');
    if ($files === false) throw new MigrationException('Não foi possível listar as migrações.');
    sort($files, SORT_STRING);
    $catalog = [];
    foreach ($files as $path) {
        $version = basename($path, '.php');
        if (!preg_match('/^\d{14}_[a-z0-9_]+$/D', $version) || strlen($version) > 180) {
            throw new MigrationException('Existe uma migração com nome inválido na pasta versionada.');
        }
        $checksum = hash_file('sha256', $path);
        if ($checksum === false) throw new MigrationException('Não foi possível verificar a integridade de uma migração.');
        $definition = require $path;
        if (!is_array($definition) || !is_string($definition['description'] ?? null) || trim($definition['description']) === ''
            || !is_string($definition['sql'] ?? null) || trim($definition['sql']) === ''
            || (isset($definition['requires']) && !is_array($definition['requires']))) {
            throw new MigrationException('Existe uma migração com estrutura inválida: ' . $version . '.');
        }
        $catalog[$version] = [
            'version' => $version,
            'checksum' => $checksum,
            'description' => $definition['description'],
            'sql' => $definition['sql'],
            'requires' => $definition['requires'] ?? [],
        ];
    }
    return $catalog;
}

function migration_table_exists(PDO $pdo): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'');
    $stmt->execute(['portfolio_schema_migrations']);
    return (int)$stmt->fetchColumn() > 0;
}

function migration_history(PDO $pdo): array {
    if (!migration_table_exists($pdo)) return [];
    $result = $pdo->query('SELECT version,checksum,applied_at FROM portfolio_schema_migrations ORDER BY version ASC')->fetchAll();
    $history = [];
    foreach ($result as $row) $history[(string)$row['version']] = $row;
    return $history;
}

/** Read-only status. It does not create or modify any database table. */
function migration_status(PDO $pdo, ?array $catalog = null): array {
    $catalog = $catalog ?? migration_catalog();
    $history = migration_history($pdo);
    $rows = [];
    foreach ($catalog as $version => $definition) {
        $applied = $history[$version] ?? null;
        $state = $applied === null ? 'pending' :
            (hash_equals((string)$applied['checksum'], $definition['checksum']) ? 'applied' : 'modified');
        $rows[$version] = [
            'version' => $version,
            'description' => $definition['description'],
            'state' => $state,
            'applied_at' => $applied['applied_at'] ?? null,
        ];
    }
    foreach ($history as $version => $applied) {
        if (!isset($catalog[$version])) {
            $rows[$version] = [
                'version' => $version,
                'description' => 'Arquivo não encontrado no repositório instalado.',
                'state' => 'missing',
                'applied_at' => $applied['applied_at'],
            ];
        }
    }
    ksort($rows, SORT_STRING);
    return array_values($rows);
}

function migration_missing_columns(PDO $pdo, array $requirements): array {
    $missing = [];
    $stmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    foreach ($requirements as $table => $columns) {
        if (!is_string($table) || !is_array($columns)) throw new MigrationException('A validação de uma migração é inválida.');
        $stmt->execute([$table]);
        $found = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $difference = array_diff($columns, $found);
        if ($difference) $missing[$table] = array_values($difference);
    }
    return $missing;
}

/**
 * Only trusted, local, versioned migration definitions can execute.
 * MySQL DDL can auto-commit. Each migration should be idempotent.
 */
function migration_run_pending(PDO $pdo): int {
    $catalog = migration_catalog();
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName === '') throw new MigrationException('Nenhum banco MySQL está selecionado.');
    $lockName = 'portfolio:migrate:' . substr(hash('sha256', $dbName), 0, 46);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int)$lock->fetchColumn() !== 1) {
        throw new MigrationException('Outra execução de migrações está ativa, ou a hospedagem não autorizou o bloqueio. Tente novamente mais tarde.');
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS portfolio_schema_migrations (
          version VARCHAR(190) NOT NULL PRIMARY KEY,
          checksum CHAR(64) NOT NULL,
          applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $states = migration_status($pdo, $catalog);
        foreach ($states as $row) {
            if ($row['state'] === 'modified' || $row['state'] === 'missing') {
                throw new MigrationException('Há migrações já aplicadas que foram alteradas ou removidas. Restaure os arquivos originais antes de continuar.');
            }
        }
        $insert = $pdo->prepare('INSERT INTO portfolio_schema_migrations (version,checksum) VALUES (?,?)');
        $count = 0;
        foreach ($states as $row) {
            if ($row['state'] !== 'pending') continue;
            $definition = $catalog[$row['version']];
            try {
                $pdo->exec($definition['sql']);
                if (migration_missing_columns($pdo, $definition['requires'])) {
                    throw new RuntimeException('Colunas esperadas ausentes após a execução.');
                }
                $insert->execute([$row['version'], $definition['checksum']]);
                $count++;
            } catch (Throwable $ex) {
                error_log('Portfolio migration ' . $row['version'] . ': ' . $ex->getMessage());
                // DDL may already be committed. Do not lie about automatic rollback.
                throw new MigrationException(
                    'A execução parou na migração ' . $row['version'] . '. ' .
                    $count . ' migração(ões) concluída(s) nesta execução. Verifique o log e a estrutura antes de tentar novamente; o MySQL pode ter confirmado alterações DDL.'
                );
            }
        }
        return $count;
    } finally {
        try {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        } catch (Throwable $ex) {
            error_log('Portfolio migration lock release: ' . $ex->getMessage());
        }
    }
}

function database_expected_schema(): array {
    return [
        'portfolio_projects' => ['id','title','category','description','technologies','code_url','live_url','image_url','status','published','sort_order','created_at'],
        'portfolio_messages' => ['id','name','email','subject','message','is_read','created_at'],
        'portfolio_cms' => ['section','payload','revision','updated_at'],
        'portfolio_analytics_daily' => ['visit_date','page_views','daily_sessions'],
        'portfolio_project_images' => ['project_id','filename','created_at'],
    ];
}

function database_health(): array {
    $start = microtime(true);
    $pdo = database();
    $info = $pdo->query('SELECT DATABASE() AS db_name, VERSION() AS server_version, 1 AS test_value')->fetch();
    $elapsed = round((microtime(true) - $start) * 1000, 1);
    $tables = $pdo->query("SELECT TABLE_NAME AS table_name, ENGINE AS engine, TABLE_COLLATION AS collation
                          FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
                          ORDER BY TABLE_NAME")->fetchAll();
    $tableMap = [];
    foreach ($tables as $table) $tableMap[$table['table_name']] = $table;
    $requirements = database_expected_schema();
    $missing = migration_missing_columns($pdo, $requirements);
    $checks = [];
    foreach ($requirements as $name => $columns) {
        $exists = isset($tableMap[$name]);
        $checks[] = [
            'name' => $name,
            'state' => !$exists ? 'missing' : (isset($missing[$name]) ? 'incomplete' : 'ok'),
            'engine' => $tableMap[$name]['engine'] ?? null,
            'collation' => $tableMap[$name]['collation'] ?? null,
            'missing_columns' => $exists ? ($missing[$name] ?? []) : [],
        ];
    }
    return [
        'connected' => (int)($info['test_value'] ?? 0) === 1,
        'latency_ms' => $elapsed,
        'database' => (string)($info['db_name'] ?? ''),
        'version' => (string)($info['server_version'] ?? ''),
        'table_count' => count($tables),
        'required_tables' => $checks,
        'migration_registry' => isset($tableMap['portfolio_schema_migrations']),
        'schema_ok' => !$missing,
    ];
}
