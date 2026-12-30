<?php
declare(strict_types=1);
return [
    'description' => 'Criar armazenamento de imagens enviadas para projetos',
    'sql' => <<<'SQL'
CREATE TABLE IF NOT EXISTS portfolio_project_images (
  project_id INT UNSIGNED NOT NULL PRIMARY KEY,
  filename VARCHAR(64) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_portfolio_project_image FOREIGN KEY (project_id) REFERENCES portfolio_projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    'requires' => ['portfolio_project_images' => ['project_id','filename','created_at']],
];
