<?php

require_once __DIR__ . '/../includes/autenticacao.php';
exigirLogin();

require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/conexao.php';
require_once __DIR__ . '/../includes/assistente_catalogo.php';

$administrador = ($_SESSION['usuario_perfil'] ?? '') === 'admin';
$chaveConversa = $administrador ? 'assistente_catalogo' : 'assistente_produtos_proprios';
$conversa = $_SESSION[$chaveConversa] ?? conversaCatalogoInicial($administrador);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenCsrf();
    $acao = $_POST['acao'] ?? '';
    $mensagem = is_string($_POST['mensagem'] ?? null) ? trim($_POST['mensagem']) : '';
    try {
        switch ($acao) {
            case 'reiniciar':
                $conversa = conversaCatalogoInicial($administrador);
                break;

            case 'alterar_ordem':
                if ($administrador && $conversa['etapa'] === 'resultado') {
                    $resposta = escolherCriadorCatalogo($conversa, $conversa['criador']);
                    adicionarMensagemCatalogo($conversa, 'assistente', $resposta);
                }
                break;

            case 'escolher':
                if (!$administrador) {
                    break;
                }
                $id = filter_input(INPUT_POST, 'criador_id', FILTER_VALIDATE_INT);
                foreach ($conversa['candidatos'] as $candidato) {
                    if ((int) $candidato['id'] === $id) {
                        adicionarMensagemCatalogo($conversa, 'usuario', $candidato['nome']);
                        $resposta = escolherCriadorCatalogo($conversa, $candidato);
                        adicionarMensagemCatalogo($conversa, 'assistente', $resposta);
                        break;
                    }
                }
                break;

            case 'mensagem':
                if ($mensagem === '' || !mb_check_encoding($mensagem, 'UTF-8') || mb_strlen($mensagem) > 500) {
                    throw new RuntimeException('Escreva uma mensagem de até 500 caracteres.');
                }
                $resposta = $administrador
                    ? interpretarMensagemCatalogo($pdo, $conversa, $mensagem)
                    : interpretarPesquisaPropria($conversa, $mensagem);
                adicionarMensagemCatalogo($conversa, 'usuario', $mensagem);
                adicionarMensagemCatalogo($conversa, 'assistente', $resposta);
                break;
        }
    } catch (PDOException $erro) {
        error_log($erro->getMessage());
        $_SESSION['assistente_aviso'] = 'Não foi possível consultar o catálogo. Tente novamente.';
    } catch (RuntimeException $erro) {
        $_SESSION['assistente_aviso'] = $erro->getMessage();
        $_SESSION['assistente_rascunho'] = mb_substr($mensagem, 0, 500);
    }
    $_SESSION[$chaveConversa] = $conversa;
    header('Location: assistente.php', true, 303);
    exit;
}

$token = gerarTokenCsrf();
$aviso = $_SESSION['assistente_aviso'] ?? '';
$rascunho = $_SESSION['assistente_rascunho'] ?? '';
unset($_SESSION['assistente_aviso'], $_SESSION['assistente_rascunho']);
$resultado = null;
$mostrarDetalhes = !$administrador;
$ordemResultado = ($conversa['ordem'] ?? null) === 'ASC' ? 'ASC' : 'DESC';
$detalheResultado = $administrador ? null : ($conversa['detalhe'] ?? null);
$tituloResultado = 'Produtos encontrados';
$linkHistorico = $administrador ? 'historico.php' : 'index.php';
if ($administrador && $conversa['etapa'] === 'resultado') {
    $criadorId = (int) $conversa['criador']['id'];
    $resultado = historicoProdutos($pdo, $criadorId, $conversa['ordem']);
    $linkHistorico .= '?' . http_build_query(['criador' => $criadorId, 'ordem' => $conversa['ordem']]);
} elseif (!$administrador && isset($conversa['pesquisa'])) {
    $pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT) ?: 1;
    $resultado = historicoProdutos($pdo, (int) $_SESSION['usuario_id'], $ordemResultado, $pagina, $conversa['pesquisa']);
    if ($resultado['total'] === 1) {
        $tituloResultado = match ($detalheResultado) {
            'preco' => 'Preço do produto',
            'descricao' => 'Descrição do produto',
            default => $tituloResultado,
        };
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assistente | Sistema Catálogo</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .conversa-mensagens {
            max-height: min(34rem, 60vh);
            min-height: 10rem;
            overflow-y: auto;
        }

        .conversa-mensagens > li { flex: 0 0 auto; min-width: 0; }
        .conversa-fala { max-width: min(100%, 44rem); }
        .conversa-produtos { max-height: 14rem; overflow: auto; }

        @media (max-width: 575.98px) {
            .conversa-mensagens { max-height: 49vh; }
            .conversa-produtos .table { table-layout: fixed; }
            .conversa-produtos th { font-size: .875rem; }
            .conversa-produtos :is(th, td) { overflow-wrap: anywhere; white-space: normal !important; }
        }
    </style>
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-primary">
    <div class="container">
        <a href="../dashboard.php" class="navbar-brand">Sistema Catálogo</a>
        <a href="../logout.php" class="btn btn-outline-light">Sair</a>
    </div>
</nav>
<main class="container py-4 py-md-5">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Assistente do catálogo</h1>
            <p class="text-secondary mb-0"><?= $administrador
                ? 'Consulte os produtos cadastrados por uma pessoa, em ordem de criação.'
                : 'Busque um produto, faça uma pergunta sobre ele ou mude a ordem dos resultados.' ?></p>
        </div>
        <a class="btn btn-outline-secondary" href="<?= $administrador ? 'historico.php' : 'index.php' ?>"><?= $administrador ? 'Abrir histórico manual' : 'Meus produtos' ?></a>
    </div>

    <section class="card border-0 shadow-sm" aria-label="Conversa com o assistente">
        <div class="card-body p-3 p-md-4">
            <ul id="mensagens" class="conversa-mensagens list-unstyled mb-3 d-flex flex-column gap-3" aria-label="Mensagens" tabindex="0">
                <?php foreach ($conversa['mensagens'] as $fala): ?>
                    <?php $enviada = $fala['origem'] === 'usuario'; ?>
                    <li class="conversa-fala <?= $enviada ? 'align-self-end bg-primary-subtle text-primary-emphasis' : 'align-self-start bg-body-tertiary' ?> rounded-3 px-3 py-2 text-break">
                        <strong class="small d-block"><?= $enviada ? 'Você' : 'Assistente' ?></strong>
                        <?= htmlspecialchars($fala['texto'], ENT_QUOTES, 'UTF-8') ?>
                    </li>
                <?php endforeach; ?>

                <?php if ($conversa['candidatos'] !== []): ?>
                    <li>
                        <form method="post" class="d-flex flex-wrap gap-2" aria-label="Escolher o criador">
                            <input type="hidden" name="csrf_token" value="<?= $token ?>">
                            <input type="hidden" name="acao" value="escolher">
                            <?php foreach ($conversa['candidatos'] as $candidato): ?>
                                <button class="btn btn-sm btn-outline-primary" name="criador_id" value="<?= (int) $candidato['id'] ?>">
                                    <?= htmlspecialchars($candidato['nome'], ENT_QUOTES, 'UTF-8') ?> <small>#<?= (int) $candidato['id'] ?></small>
                                </button>
                            <?php endforeach; ?>
                        </form>
                    </li>
                <?php endif; ?>

                <?php if ($resultado === null && (($administrador && in_array($conversa['etapa'], ['assunto', 'ordem'], true))
                    || (!$administrador && count($conversa['mensagens']) === 1))): ?>
                    <li>
                        <form method="post" class="d-flex flex-wrap gap-2" data-enviar-mensagem>
                            <input type="hidden" name="csrf_token" value="<?= $token ?>">
                            <input type="hidden" name="acao" value="mensagem">
                            <?php if (!$administrador): ?>
                                <button class="btn btn-sm btn-outline-primary" name="mensagem" value="Liste os meus produtos">Listar meus produtos</button>
                            <?php elseif ($conversa['etapa'] === 'assunto'): ?>
                                <button class="btn btn-sm btn-outline-primary" name="mensagem" value="Quero ver o histórico de produtos">Ver histórico de produtos</button>
                            <?php else: ?>
                                <button class="btn btn-sm btn-outline-primary" name="mensagem" value="Mais antigos primeiro">Mais antigos primeiro</button>
                                <button class="btn btn-sm btn-outline-primary" name="mensagem" value="Mais recentes primeiro">Mais recentes primeiro</button>
                            <?php endif; ?>
                        </form>
                    </li>
                <?php endif; ?>

                <?php if ($resultado !== null): ?>
                    <li>
                        <section aria-labelledby="titulo-resultado" class="border rounded-3 p-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                                <div>
                                    <h2 class="h5 mb-1" id="titulo-resultado"><?= $tituloResultado ?></h2>
                                    <p class="small text-secondary mb-0"><?= $resultado['total'] ?> no total · <?= $ordemResultado === 'ASC' ? 'Mais antigos primeiro' : 'Mais recentes primeiro' ?></p>
                                </div>
                                <a class="btn btn-outline-primary btn-sm" href="<?= htmlspecialchars($linkHistorico, ENT_QUOTES, 'UTF-8') ?>"><?= $administrador ? 'Abrir listagem completa' : 'Gerenciar meus produtos' ?></a>
                            </div>
                            <div class="conversa-produtos" aria-label="Produtos da resposta" tabindex="0">
                                <?php require __DIR__ . '/../includes/tabela_historico.php'; ?>
                            </div>
                            <?php if (!$administrador && $resultado['paginas'] > 1): ?>
                                <nav class="d-flex flex-wrap align-items-center gap-2 mt-3" aria-label="Paginação dos produtos">
                                    <?php if ($resultado['pagina'] > 1): ?>
                                        <a class="btn btn-sm btn-outline-secondary" href="?pagina=<?= $resultado['pagina'] - 1 ?>#titulo-resultado">Anterior</a>
                                    <?php endif; ?>
                                    <span class="small">Página <?= $resultado['pagina'] ?> de <?= $resultado['paginas'] ?></span>
                                    <?php if ($resultado['pagina'] < $resultado['paginas']): ?>
                                        <a class="btn btn-sm btn-outline-secondary" href="?pagina=<?= $resultado['pagina'] + 1 ?>#titulo-resultado">Próxima</a>
                                    <?php endif; ?>
                                </nav>
                            <?php endif; ?>
                            <?php if (!$administrador && $resultado['total'] > 0): ?>
                                <form method="post" class="d-flex flex-wrap gap-2 mt-3" aria-label="Continuar consulta" data-enviar-mensagem>
                                    <input type="hidden" name="csrf_token" value="<?= $token ?>">
                                    <input type="hidden" name="acao" value="mensagem">
                                    <?php if ($conversa['pesquisa'] !== ''): ?>
                                        <?php if ($detalheResultado !== 'preco'): ?>
                                            <button class="btn btn-sm btn-outline-primary" name="mensagem" value="E o preço?">Ver preço</button>
                                        <?php endif; ?>
                                        <?php if ($detalheResultado !== 'descricao'): ?>
                                            <button class="btn btn-sm btn-outline-primary" name="mensagem" value="Qual é a descrição?">Ver descrição</button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php $outraOrdem = $ordemResultado === 'ASC' ? 'Mais recentes primeiro' : 'Mais antigos primeiro'; ?>
                                    <button class="btn btn-sm btn-outline-primary" name="mensagem" value="<?= $outraOrdem ?>"><?= $outraOrdem ?></button>
                                </form>
                            <?php endif; ?>
                        </section>
                    </li>
                <?php endif; ?>
            </ul>

            <?php if ($aviso !== ''): ?>
                <p class="alert alert-warning" role="alert"><?= htmlspecialchars($aviso, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <?php if (!$administrador || $resultado === null): ?>
                <form method="post" data-enviar-mensagem>
                    <input type="hidden" name="csrf_token" value="<?= $token ?>">
                    <input type="hidden" name="acao" value="mensagem">
                    <label for="mensagem" class="visually-hidden">Sua mensagem</label>
                    <div class="d-flex flex-wrap flex-sm-nowrap gap-2">
                        <input type="text" id="mensagem" name="mensagem" class="form-control" maxlength="500" required
                            placeholder="Digite sua mensagem" value="<?= htmlspecialchars($rascunho, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="btn btn-primary" type="submit">Enviar</button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if (count($conversa['mensagens']) > 1): ?>
                <form method="post" class="mt-3 d-flex gap-2 flex-wrap">
                    <input type="hidden" name="csrf_token" value="<?= $token ?>">
                    <button class="btn btn-sm btn-outline-secondary" name="acao" value="reiniciar">Nova consulta</button>
                    <?php if ($administrador && $resultado !== null): ?>
                        <button class="btn btn-sm btn-outline-secondary" name="acao" value="alterar_ordem">Alterar ordem</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </section>
</main>
<script>
    const mensagens = document.getElementById('mensagens');
    mensagens.scrollTop = mensagens.scrollHeight;

    for (const formulario of document.querySelectorAll('[data-enviar-mensagem]')) {
        formulario.addEventListener('submit', (evento) => {
            const botao = evento.submitter;
            if (!botao) return;
            botao.textContent = 'Consultando…';
            formulario.setAttribute('aria-busy', 'true');
        });
    }
</script>
</body>
</html>
