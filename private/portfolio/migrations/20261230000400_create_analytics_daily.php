<?php
declare(strict_types=1);
return [
    'description' => 'Criar agregados diários de visualizações e sessões',
    'sql' => <<<'SQL'
CREATE TABLE IF NOT EXISTS portfolio_analytics_daily (
  visit_date DATE NOT NULL PRIMARY KEY,
  page_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
  daily_sessions BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    'requires' => ['portfolio_analytics_daily' => ['visit_date','page_views','daily_sessions']],
];
