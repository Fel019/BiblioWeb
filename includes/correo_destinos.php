<?php
/** Resuelve el destino sin modificar el correo de acceso ni los permisos del usuario. */
function biblioResolverDestinoCorreo(string $ambiente): Closure {
    if ($ambiente === 'production') return static fn(string $correo): string => $correo;
    if (!in_array($ambiente, ['development','testing'], true)) {
        throw new RuntimeException('Ambiente de correo inválido.');
    }
    $config = getenv('MAIL_TEST_RECIPIENT_MAP');
    if ($config === false) {
        $buzon = getenv('MAIL_TEST_RECIPIENT') ?: '';
        if (!filter_var($buzon, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Configura MAIL_TEST_RECIPIENT para los envíos de pruebas.');
        }
        return static fn(string $correo): string => $buzon;
    }
    try { $valores = json_decode($config, false, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new RuntimeException('MAIL_TEST_RECIPIENT_MAP debe ser un objeto JSON válido.', 0, $e); }
    if (!$valores instanceof stdClass) {
        throw new RuntimeException('MAIL_TEST_RECIPIENT_MAP debe asociar correos de cuentas con destinos autorizados.');
    }
    $destinos = [];
    foreach ($valores as $origen => $destino) {
        $origen = strtolower(trim((string)$origen));
        if (!is_string($destino) || !filter_var($origen, FILTER_VALIDATE_EMAIL) ||
            !filter_var($destino, FILTER_VALIDATE_EMAIL) || array_key_exists($origen, $destinos)) {
            throw new RuntimeException('La configuración de destinos contiene una dirección inválida o una cuenta repetida.');
        }
        $destinos[$origen] = $destino;
    }
    // Las cuentas no seleccionadas conservan el aviso en la campana.
    return static fn(string $correo): ?string => $destinos[strtolower(trim($correo))] ?? null;
}
