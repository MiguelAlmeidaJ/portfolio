<?php
declare(strict_types=1);

return [
    'description' => 'Criar ou reconhecer a tabela de mensagens',
    'sql' => <<<'SQL'
CREATE TABLE IF NOT EXISTS portfolio_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  subject VARCHAR(80) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_unread (is_read,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    'requires' => ['portfolio_messages' => ['id','name','email','subject','message','is_read','created_at']],
];
