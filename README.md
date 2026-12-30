# Portfólio Miguel Almeida

Site responsivo, feito com HTML, CSS e JavaScript puro. PHP 8.1+ é utilizado para a API, o painel administrativo e a conexão PDO com MySQL. Não exige npm, Composer, build ou dependências externas.

## Conteúdo

- Home, projetos com filtro, tecnologias, sobre, experiência e contato.
- Projetos cadastrados no banco MySQL e exibidos na home.
- Administração em /admin/ com login, criação, edição, publicação e exclusão de projetos.
- Caixa de mensagens do formulário; leia, marque e exclua contatos no painel. Não há envio automático de e-mail nesta versão.
- Dados iniciais e cards ilustrativos; revise os textos, estados dos projetos e links antes de divulgar o site. A imagem de cada card pode ser substituída por uma captura real usando uma URL HTTPS no painel.
- Conteúdo, experiências, grupos de habilidades, currículo e certificados são gerenciados no CMS. A página HTML original permanece como fallback até a API responder.

## Requisitos

- Hospedagem com Apache/LiteSpeed ou equivalente com PHP 8.1+ e a extensão pdo_mysql.
- Banco MySQL 5.7+/8.x ou MariaDB 10.2+ com usuário autorizado a selecionar, inserir, atualizar e excluir registros das tabelas.
- HTTPS ativo (certificado SSL) antes de usar o painel em produção.
- A pasta privada deve ficar **fora da raiz pública do domínio**.

## 1. Criar o banco

No DirectAdmin, cPanel ou painel semelhante, crie um banco de dados e um usuário MySQL com senha forte. Associe o usuário ao banco. O nome real pode incluir o prefixo da conta de hospedagem.

Abra o phpMyAdmin, selecione esse banco e importe database.sql. Não publique esse arquivo SQL no diretório público.

## 2. Organizar arquivos no servidor

Exemplo de estrutura em hospedagem DirectAdmin:

    ~/domains/seu-dominio.com.br/
        public_html/
            index.html
            .htaccess
            robots.txt
            assets/
            api/
            admin/
        private/
            portfolio/
                bootstrap.php
                config.example.php
                config.php   (crie no próximo passo)

Envie o conteúdo de public_html/ para a pasta pública do domínio. Envie private/portfolio/ para a pasta privada irmã de public_html/. Não coloque private/ ou database.sql dentro de public_html.

Se sua raiz pública tiver outro nome, a estrutura também funciona desde que a pasta private/ fique no mesmo nível da raiz pública. Caso não tenha permissão para criar uma pasta irmã de public_html, solicite ao provedor um caminho privado, ou ajuste os dois require em public_html/api/index.php e public_html/admin/index.php para o caminho privado autorizado.

Se o domínio já hospeda outro site, faça backup e use um domínio/subdomínio próprio; não sobrescreva arquivos de outros projetos.

## 3. Configurar as credenciais

Pelo gerenciador de arquivos, copie private/portfolio/config.example.php para private/portfolio/config.php. Preencha db_host, db_port, db_name, db_user e db_pass. Use aspas e escape caracteres especiais conforme a sintaxe de strings PHP (em aspas simples, escape apóstrofo e barra invertida).

Para o acesso administrativo, escolha um admin_user e uma senha forte e exclusiva. Gere um hash usando SSH no servidor:

    read -rs -p "Senha do painel: " ADMIN_PASS; echo
    printf '%s' "$ADMIN_PASS" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
    unset ADMIN_PASS

Cole o hash retornado em admin_password_hash, dentro das aspas simples do config.php. Não insira a senha em texto puro. Não existe senha padrão. Se não possui acesso SSH, gere o hash em um ambiente PHP local confiável com o mesmo comando, ou solicite ajuda ao provedor.

Limite as permissões do config.php ao usuário do processo PHP (por exemplo, chmod 600 quando compatível com a hospedagem). Nunca inclua config.php em repositórios ou diretórios públicos.

## 4. Publicar e testar

- Abra https://seu-dominio.com.br/ e confirme a home.
- Acesse https://seu-dominio.com.br/api/index.php?action=init no navegador, usando HTTPS. Deve retornar JSON com ok:true, projects e csrf.
- Entre em https://seu-dominio.com.br/admin/ com a conta configurada.
- Edite os dados dos projetos e substitua as ilustrações pelas imagens reais quando estiverem disponíveis.
- Faça um envio de teste no formulário e confirme se aparece em Mensagens no painel.
- Se a API estiver indisponível, a home mostra projetos iniciais de fallback; o formulário informa indisponibilidade em vez de fingir o envio.

## Desenvolvimento local (opcional)

Com PHP e MySQL instalados, importe o SQL em um banco local, configure o arquivo privado e, na pasta do projeto, execute:

    php -S 127.0.0.1:8000 -t public_html

Abra http://127.0.0.1:8000. O servidor embutido serve apenas para desenvolvimento. Em produção, use HTTPS e o servidor de hospedagem.

## Personalização

- public_html/index.html: estrutura e conteúdo inicial de fallback; use Admin → Conteúdo para gerenciar os dados dinâmicos. O título e a descrição editados são aplicados em JavaScript e podem não aparecer para robôs que não executam JS.
- public_html/assets/style.css: cores, tipografia, layout, responsividade.
- public_html/assets/main.js: renderização dos projetos, menu, filtros e formulário. Ajuste fallbackProjects se alterar os projetos iniciais.
- public_html/assets/favicon.png: ícone da aba.
- /admin/: projetos publicados, ocultos e mensagens recebidas.

## Segurança e manutenção

Consultas PDO parametrizadas, validação no servidor, escape de HTML, tokens CSRF, sessão HttpOnly/SameSite, hash de senha, política de conteúdo e limitação básica de envio por sessão.
Para publicação pública: ative HTTPS e configure no provedor proteção contra força bruta e spam em /admin/ e /api/. O limite por sessão é básico e não substitui rate limiting no servidor. Faça backups do banco regularmente, limite o acesso a mensagens e exclua dados de contato desnecessários. Revise a política de privacidade e práticas de retenção aplicáveis ao seu uso. Garanta que a pasta privada não é alcançável via URL. Não use o PHP embutido em produção.

## Versionamento e atualização pelo GitHub

Em uma instalação existente, conecte a pasta do domínio (a que contém `public_html/` e `private/`), e não apenas `public_html/`, ao repositório. Faça backup fora da raiz pública e verifique se a pasta ainda não é um repo Git. Em uma instalação sem Git, inicialize com `git init -b main`, adicione `origin` com `git remote add origin https://github.com/MiguelAlmeidaJ/portfolio.git`, faça `git fetch origin` e use `git reset --mixed origin/main` para alinhar o histórico sem sobrescrever os arquivos existentes. Defina o upstream com `git branch --set-upstream-to=origin/main main`. Instale a `.gitignore` do repositório antes de adicionar arquivos e revise `git status --short`. Preserve `private/portfolio/config.php` e backups de configuração fora da raiz pública e do Git. Depois de revisar as diferenças e deixar a árvore de trabalho limpa, atualize com `git pull --ff-only origin main`. Não execute `git add .` indiscriminadamente na hospedagem. O Git não atualiza o MySQL; migrações futuras devem ser avaliadas separadamente.

## Configurações administrativas

Acesse `/admin/` e abra Configurações. Há duas abas:

- **Identidade Visual:** envie e visualize a logo e o favicon, ou restaure os padrões. Logo PNG/JPG/WebP (até 4 MB); favicon quadrado PNG/ICO (até 1 MB e 1024 px). Os arquivos ficam em `private/portfolio/branding/` e são publicados por uma rota PHP que valida o formato. Nunca coloque os uploads na pasta pública. A pasta é ignorada pelo Git; faça backup dela separadamente. O usuário do processo PHP precisa conseguir criar e gravar a pasta, sem permissões abertas a todos. Ajuste os limites `upload_max_filesize` e `post_max_size` da hospedagem se necessário. O ícone pode permanecer temporariamente em cache no navegador.
- **Database:** consulte conexão, tempo de resposta do teste, versão e tabela/colunas essenciais; veja o histórico e execute migrações pendentes. Trata-se de diagnóstico somente leitura, não de verificação física ou reparo das tabelas. Faça backup de produção antes de executar. O usuário MySQL precisa de acesso de leitura ao esquema do próprio banco, permissões de INSERT na tabela de controle e CREATE para as migrações iniciais; futuras alterações podem exigir ALTER ou outros privilégios estritamente necessários.

### Novas migrações

Adicione à pasta `private/portfolio/migrations/` um arquivo PHP versionado no formato `AAAAMMDDHHMMSS_nome_da_migracao.php`. Use o mesmo formato das migrações iniciais: um array com `description` e `sql` (uma instrução SQL por arquivo); opcionalmente `requires` mapeia uma tabela às colunas esperadas depois da execução. Mantenha a instrução idempotente e revise em desenvolvimento antes de aplicar em produção.

As duas migrações iniciais usam CREATE TABLE IF NOT EXISTS para reconhecer instalações já existentes sem alterar os dados. Na primeira execução, o controle `portfolio_schema_migrations` será criado. O executor registra versão, checksum SHA-256 e data, usa um bloqueio MySQL para impedir concorrência e bloqueia históricos com arquivos modificados ou removidos. Nunca edite migrações aplicadas; crie novas versões. Não há rollback automático de DDL no MySQL. Se uma migração falhar, revise os logs e a estrutura antes de executar novamente.


## CMS e Analytics

Após atualizar por Git, faça um backup do banco e da pasta privada e acesse **Admin → Configurações → Database**. Execute as migrações pendentes. As novas migrações criam apenas as tabelas `portfolio_cms` e `portfolio_analytics_daily`. Não reimporte o SQL em uma instalação existente. O conteúdo original funciona como padrão até ser salvo no CMS. Uma lista salva vazia é mantida vazia; não recria os registros apagados.

- **Conteúdo:** edite textos e links, experiências, grupos de habilidades e tecnologias, currículo e certificados. A ordem e a visibilidade dos registros são configuráveis. As alterações são protegidas por revisão otimista, para não sobrescrever edições simultâneas de outras abas. Os padrões iniciais refletem a home existente.
- **Documentos:** PDFs de até 8 MB (sujeitos a `upload_max_filesize` e `post_max_size`). O PHP precisa da extensão fileinfo e permissão de escrita na pasta privada `private/portfolio/documents/`; os arquivos nunca são versionados nem ficam na raiz pública. O download é autorizado conforme a publicação atual ou a sessão administrativa. Para substituir/remover PDFs, salve o formulário. Faça backup dos arquivos com o banco. Evite divulgar dados pessoais desnecessários. Certificados podem ter também link de validação.
- **Analytics:** agrega visualizações e sessões diárias no fuso de Brasília. Conta somente após a ativação, com JavaScript e sessão existente, no máximo a cada dez segundos por sessão. Exclui acessos administrativos autenticados, preferências DNT/GPC e agentes reconhecidos como robôs por uma heurística simples. Não identifica pessoas únicas e não é um sistema antifraude. Não registra IPs, agentes ou IDs de sessão na tabela de analytics. O usuário da hospedagem ainda deve considerar os logs de acesso do servidor e a política de privacidade.
- As novas telas são opcionais antes das migrations: se o banco ainda não tem as tabelas, o site mantém o conteúdo estático e o painel orienta a atualização.

## Rotas amigáveis e imagens de projetos

O painel usa URLs sem extensão: `/admin/`, `/admin/projetos`, `/admin/novo-projeto`, `/admin/editar-projeto?edit=ID`, `/admin/mensagens`, `/admin/conteudo`, `/admin/analytics` e `/admin/configuracoes`. O Apache/LiteSpeed precisa aceitar as regras de `mod_rewrite` do arquivo `public_html/.htaccess` (AllowOverride FileInfo ou All no Apache). As rotas da API ficam sob `/api/portfolio`, `/api/branding`, `/api/documento` e `/api/imagem-projeto`. Os GET antigos do painel redirecionam para as rotas amigáveis; POSTs antigos e endpoints PHP antigos da API permanecem compatíveis.

Depois do `git pull --ff-only origin main`, faça backup e execute a migration pendente em Configurações → Database. Ela cria `portfolio_project_images` sem alterar os links existentes. Na edição de projetos, escolha **Upload**, **Link externo** ou **Sem imagem**. Upload aceita JPG, PNG e WebP de até 5 MB e 4096 × 4096 px, validados no servidor (extensão PHP fileinfo). Ajuste `upload_max_filesize` (pelo menos 5M) e `post_max_size` (maior que 5M) se necessário. A pasta privada `private/portfolio/project-images/` precisa ser gravável pelo usuário PHP, fica fora da raiz pública, ignorada pelo Git, e deve ser incluída nos backups. O upload aparece no site apenas se o projeto estiver publicado; o administrador pode visualizar rascunhos. Substituir, remover a imagem ou excluir um projeto remove o arquivo anterior após a confirmação no banco. Não é necessário reimportar database.sql.
