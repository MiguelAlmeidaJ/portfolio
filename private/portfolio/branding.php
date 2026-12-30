<?php
declare(strict_types=1);

final class BrandingException extends RuntimeException {}

function branding_directory(): string {
    return __DIR__ . '/branding';
}

function branding_path(string $asset): string {
    if (!in_array($asset, ['logo', 'favicon'], true)) {
        throw new BrandingException('Tipo de arquivo não permitido.');
    }
    return branding_directory() . '/' . $asset . '.bin';
}

/** Inspect real image bytes. Never use the filename or MIME supplied by the browser. */
function branding_inspect(string $path, string $asset): array {
    if (!is_file($path) || !is_readable($path)) {
        throw new BrandingException('O arquivo de imagem não está disponível.');
    }
    if (!in_array($asset, ['logo','favicon'], true)) {
        throw new BrandingException('Tipo de arquivo inválido.');
    }
    $size = filesize($path);
    $maximum = $asset === 'favicon' ? 1024 * 1024 : 4 * 1024 * 1024;
    if ($size === false || $size < 1 || $size > $maximum) {
        throw new BrandingException($asset === 'favicon' ? 'O favicon deve ter até 1 MB.' : 'A logo deve ter até 4 MB.');
    }
    $info = @getimagesize($path);
    if ($info === false) throw new BrandingException('A imagem é inválida ou não é suportada.');

    $allowed = [IMAGETYPE_PNG => 'image/png'];
    if ($asset === 'logo') {
        $allowed[IMAGETYPE_JPEG] = 'image/jpeg';
        $allowed[IMAGETYPE_WEBP] = 'image/webp';
    } else {
        if (defined('IMAGETYPE_ICO')) $allowed[(int)constant('IMAGETYPE_ICO')] = 'image/x-icon';
    }

    $type = (int)($info[2] ?? 0);
    $width = (int)($info[0] ?? 0);
    $height = (int)($info[1] ?? 0);
    if (!isset($allowed[$type])) {
        throw new BrandingException($asset === 'favicon' ? 'Use PNG ou ICO para o favicon.' : 'Use PNG, JPG ou WebP para a logo.');
    }
    if ($width < 1 || $height < 1 || $width > 4096 || $height > 4096) {
        throw new BrandingException('A imagem deve ter dimensões válidas de até 4096 × 4096 pixels.');
    }
    if ($asset === 'favicon' && ($width !== $height || $width > 1024)) {
        throw new BrandingException('O favicon deve ser quadrado e ter até 1024 × 1024 pixels.');
    }
    $hash = hash_file('sha256', $path);
    if ($hash === false) throw new BrandingException('Não foi possível validar a imagem.');
    return [
        'width' => $width,
        'height' => $height,
        'size' => $size,
        'mime' => $allowed[$type],
        'version' => substr($hash, 0, 24),
    ];
}

function branding_info(string $asset): ?array {
    $path = branding_path($asset);
    if (!is_file($path)) return null;
    try {
        return branding_inspect($path, $asset);
    } catch (BrandingException $ex) {
        error_log('Portfolio branding: ' . $ex->getMessage());
        return null;
    }
}

function branding_save(string $asset, array $upload): void {
    $destination = branding_path($asset);
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK) {
        throw new BrandingException($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            ? 'O arquivo excedeu o limite de upload do servidor.'
            : 'Selecione uma imagem válida e tente novamente.');
    }
    $temporary = $upload['tmp_name'] ?? null;
    if (!is_string($temporary) || !is_uploaded_file($temporary)) {
        throw new BrandingException('A origem do upload é inválida.');
    }
    branding_inspect($temporary, $asset);
    $directory = branding_directory();
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new BrandingException('Não foi possível criar a pasta privada de identidade visual. Verifique as permissões do PHP.');
    }
    if (!is_writable($directory)) {
        throw new BrandingException('A pasta privada de identidade visual não permite gravação pelo PHP.');
    }
    $new = tempnam($directory, 'upload-');
    if ($new === false || dirname($new) !== $directory) {
        if (is_string($new)) @unlink($new);
        throw new BrandingException('Não foi possível preparar o arquivo da imagem.');
    }
    try {
        if (!move_uploaded_file($temporary, $new)) {
            throw new BrandingException('Não foi possível armazenar a imagem.');
        }
        branding_inspect($new, $asset);
        @chmod($new, 0600);
        // Renomeação atômica na mesma pasta: preserva a imagem anterior se o upload falhar.
        if (!@rename($new, $destination)) {
            throw new BrandingException('Não foi possível substituir a imagem atual.');
        }
        clearstatcache(true, $destination);
    } finally {
        if (is_file($new)) @unlink($new);
    }
}

function branding_remove(string $asset): void {
    $path = branding_path($asset);
    if (is_file($path) && !@unlink($path)) {
        throw new BrandingException('Não foi possível remover a imagem.');
    }
    clearstatcache(true, $path);
}
