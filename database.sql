-- Selecione o banco criado no painel de hospedagem antes de importar.
-- Compatível com MySQL 5.7+/8.x e MariaDB 10.2+.
SET NAMES utf8mb4;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portfolio_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  subject VARCHAR(80) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_unread (is_read,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados iniciais. Não recria projetos se a tabela já contém registros.
INSERT INTO portfolio_projects (title,category,description,technologies,code_url,live_url,image_url,status,published,sort_order)
SELECT seed.title,seed.category,seed.description,seed.technologies,seed.code_url,'','',seed.status,1,seed.sort_order
FROM (
  SELECT 'Quali-Bispo' AS title,'sistemas' AS category,'Sistema de gestão com módulos de atendimentos, serviços e rotinas operacionais.' AS description,'Aplicação web, Banco de dados' AS technologies,'https://github.com/MiguelAlmeidaJ/Quali-Bispo' AS code_url,'Projeto em desenvolvimento' AS status,10 AS sort_order
  UNION ALL SELECT 'Garcia Atacadista','web','Desenvolvimento de um site institucional com frontend e API integrados a um banco de dados MySQL.','Next.js, TypeScript, MySQL','','Projeto em desenvolvimento',20
  UNION ALL SELECT 'Pet Virtual','desktop','Protótipo de um companheiro virtual para desktop, com animações, estados autônomos e interação com a tela.','Desktop, Interatividade','','Protótipo',30
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM portfolio_projects);
