<?php

function configuracaoGroq(): array
{
    $arquivo = getenv('CATALOGO_ENV_FILE');
    $raiz = dirname(__DIR__, 2);
    if ($arquivo === false && file_exists($raiz . '/.git')) {
        $arquivo = $raiz . '/.env';
    }

    $config = is_string($arquivo) && is_readable($arquivo)
        ? @parse_ini_file($arquivo, false, INI_SCANNER_RAW)
        : [];
    $chave = trim(getenv('GROQ_API_KEY') ?: ($config['GROQ_API_KEY'] ?? ''));
    $modelo = trim(getenv('GROQ_MODEL') ?: ($config['GROQ_MODEL'] ?? 'openai/gpt-oss-20b'));
    return ['chave' => $chave, 'modelo' => $modelo];
}

function chamarFerramentaGroq(string $mensagem, array $ferramenta, string $instrucao): array
{
    $config = configuracaoGroq();
    if ($config['chave'] === '' || !extension_loaded('curl')) {
        throw new RuntimeException('O assistente precisa de uma chave da Groq e da extensão cURL no servidor.');
    }

    $instrucao = 'Chame exatamente uma vez a função ' . $ferramenta['name']
        . '. Preencha seus argumentos e não responda com texto. ' . $instrucao;
    $chamada = curl_init('https://api.groq.com/openai/v1/chat/completions');
    curl_setopt_array($chamada, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $config['chave'],
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'model' => $config['modelo'],
            'messages' => [
                ['role' => 'system', 'content' => $instrucao],
                ['role' => 'user', 'content' => $mensagem],
            ],
            'tools' => [['type' => 'function', 'function' => $ferramenta]],
            'tool_choice' => 'required',
            'parallel_tool_calls' => false,
            'temperature' => 0,
            'max_completion_tokens' => 512,
        ], JSON_THROW_ON_ERROR),
    ]);
    $resposta = curl_exec($chamada);
    $status = curl_getinfo($chamada, CURLINFO_RESPONSE_CODE);
    if (!is_string($resposta) || $status !== 200) {
        error_log('Falha de comunicação com a Groq (' . $status . ', cURL ' . curl_errno($chamada) . ').');
        throw new RuntimeException('A Groq não respondeu à consulta. Tente enviar novamente.');
    }

    $dados = json_decode($resposta, true);
    $chamadas = $dados['choices'][0]['message']['tool_calls'] ?? [];
    $funcao = $chamadas[0]['function'] ?? [];
    if (!is_array($chamadas) || count($chamadas) !== 1 || ($funcao['name'] ?? null) !== $ferramenta['name']) {
        throw new RuntimeException('Não consegui interpretar essa mensagem. Tente reformular.');
    }
    $argumentos = json_decode($funcao['arguments'] ?? '', true);
    if (!is_array($argumentos)) {
        throw new RuntimeException('Não consegui interpretar essa mensagem. Tente reformular.');
    }
    return $argumentos;
}
