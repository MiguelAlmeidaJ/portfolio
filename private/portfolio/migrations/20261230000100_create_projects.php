<?php
declare(strict_types=1);

return [
    'description' => 'Criar ou reconhecer a tabela de projetos',
    'sql' => <<<'SQL'
CREATE TABLE IF NOT EXISTS portfolio_projects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(120) NOT NULL,
  category ENUM('web','sistemas','desktop') NOT NULL DEFAULT 'web',
  description TEXT NOT NULL,
  technologies VARCHAR(250) NOT NULL DEFAULT '',
  code_url VARCHAR(500) NOT NULL DEFAULT '',
  live_url VARCHAR(500) NOT NULL DEFAULT '',
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(100) NOT NULL DEFAULT '',
  published TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_public (published,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    'requires' => ['portfolio_projects' => ['id','title','category','description','technologies','code_url','live_url','image_url','status','published','sort_order','created_at']],
];
