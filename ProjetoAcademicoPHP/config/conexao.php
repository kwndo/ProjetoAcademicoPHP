<?php

$arquivoConfiguracao = getenv('CATALOGO_DB_CONFIG');

try {
    if ($arquivoConfiguracao === false) {
        // Configuração padrão do XAMPP local.
        $config = [
            'host' => 'localhost',
            'banco' => 'sistema_catalogo',
            'usuario' => 'root',
            'senha' => '',
        ];
    } else {
        if (!is_readable($arquivoConfiguracao)) {
            throw new RuntimeException('Configuração do banco indisponível.');
        }

        $config = require $arquivoConfiguracao;
        foreach (['host', 'banco', 'usuario', 'senha'] as $campo) {
            if (!is_string($config[$campo] ?? null) || $config[$campo] === '') {
                throw new RuntimeException('Configuração do banco inválida.');
            }
        }
        if ($config['usuario'] === 'root') {
            throw new RuntimeException('Configuração do banco inválida.');
        }
    }

    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['banco']};charset=utf8mb4",
        $config['usuario'],
        $config['senha'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (RuntimeException $e) {
    error_log($e->getMessage());
    http_response_code(503);
    exit('Não foi possível conectar ao banco de dados.');
}
