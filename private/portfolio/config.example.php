<?php
declare(strict_types=1);

/* Copie este arquivo para config.php e preencha somente no servidor.
 * Não coloque config.php dentro da pasta pública nem publique no Git. */
return [
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'SEU_BANCO',
    'db_user' => 'SEU_USUARIO',
    'db_pass' => 'SUA_SENHA',
    'admin_user' => 'miguel',
    // Gere com password_hash() conforme o README. Não use a senha em texto puro.
    'admin_password_hash' => '',
];
