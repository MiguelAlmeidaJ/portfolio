<?php
declare(strict_types=1);
return [
    'description' => 'Criar armazenamento versionado do conteúdo, experiências, tecnologias e documentos',
    'sql' => <<<'SQL'
CREATE TABLE IF NOT EXISTS portfolio_cms (
  section VARCHAR(40) NOT NULL PRIMARY KEY,
  payload MEDIUMTEXT NOT NULL,
  revision INT UNSIGNED NOT NULL DEFAULT 1,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    'requires' => ['portfolio_cms' => ['section','payload','revision','updated_at']],
];
