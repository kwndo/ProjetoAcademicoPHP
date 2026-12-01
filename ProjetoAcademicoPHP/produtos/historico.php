<?php

require_once __DIR__ . '/../includes/autenticacao.php';
exigirAdmin();

require_once __DIR__ . '/../config/conexao.php';
require_once __DIR__ . '/../includes/historico_produtos.php';

$nome = is_string($_GET['nome'] ?? null) ? mb_substr(trim($_GET['nome']), 0, 100) : '';
$id = filter_input(INPUT_GET, 'criador', FILTER_VALIDATE_INT);
$criador = $id ? obterCriador($pdo, $id) : null;
$ordem = ($_GET['ordem'] ?? '') === 'ASC' ? 'ASC' : 'DESC';
$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT) ?: 1;
$candidatos = $nome !== '' ? buscarCriadores($pdo, $nome) : [];
$resultado = $criador ? historicoProdutos($pdo, (int) $criador['id'], $ordem, $pagina) : null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico | Sistema Catálogo</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-primary">
    <div class="container">
        <a href="../dashboard.php" class="navbar-brand">Sistema Catálogo</a>
        <a href="../logout.php" class="btn btn-outline-light">Sair</a>
    </div>
</nav>
<main class="container py-4 py-md-5">
    <div class="d-flex justify-content-between flex-wrap gap-3 mb-4">
        <h1 class="h3 mb-0">Histórico por criador</h1>
        <a class="btn btn-outline-secondary" href="assistente.php">Abrir assistente</a>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3 p-md-4">
            <?php if (!$criador): ?>
                <form method="get">
                    <label for="nome" class="form-label fw-semibold">Nome do criador</label>
                    <div class="d-flex flex-wrap flex-sm-nowrap gap-2">
                        <input id="nome" name="nome" class="form-control" maxlength="100" required
                            value="<?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="btn btn-primary">Buscar</button>
                    </div>
                </form>
                <?php if ($nome !== ''): ?>
                    <?php if ($candidatos === []): ?>
                        <p class="text-secondary mt-3 mb-0">Não encontramos usuários com esse nome.</p>
                    <?php elseif (count($candidatos) > 20): ?>
                        <p class="text-secondary mt-3 mb-0">Encontramos mais de 20 pessoas. Busque pelo sobrenome para refinar.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush mt-3">
                            <?php foreach ($candidatos as $candidato): ?>
                                <li class="list-group-item px-0">
                                    <a href="?criador=<?= (int) $candidato['id'] ?>"><?= htmlspecialchars($candidato['nome'], ENT_QUOTES, 'UTF-8') ?></a>
                                    <span class="small text-secondary">#<?= (int) $candidato['id'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php endif; ?>
            <?php else: ?>
                <p class="mb-3"><strong>Criador</strong> <?= htmlspecialchars($criador['nome'], ENT_QUOTES, 'UTF-8') ?></p>
                <form method="get" class="d-flex flex-wrap align-items-end gap-2">
                    <input type="hidden" name="criador" value="<?= (int) $criador['id'] ?>">
                    <div>
                        <label class="form-label" for="ordem">Ordem de criação</label>
                        <select class="form-select" id="ordem" name="ordem">
                            <option value="DESC"<?= $ordem === 'DESC' ? ' selected' : '' ?>>Mais recentes primeiro</option>
                            <option value="ASC"<?= $ordem === 'ASC' ? ' selected' : '' ?>>Mais antigos primeiro</option>
                        </select>
                    </div>
                    <button class="btn btn-primary">Aplicar</button>
                    <a class="btn btn-outline-secondary" href="historico.php">Trocar criador</a>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($resultado !== null): ?>
        <section class="card border-0 shadow-sm" aria-labelledby="titulo-resultado">
            <div class="card-body p-3 p-md-4">
                <h2 class="h5" id="titulo-resultado">Produtos encontrados</h2>
                <p class="text-secondary small"><?= $resultado['total'] ?> no total</p>
                <?php require __DIR__ . '/../includes/tabela_historico.php'; ?>
                <?php if ($resultado['paginas'] > 1): ?>
                    <?php $filtro = ['criador' => (int) $criador['id'], 'ordem' => $ordem]; ?>
                    <nav class="d-flex flex-wrap align-items-center gap-2 mt-3" aria-label="Paginação dos produtos">
                        <?php if ($resultado['pagina'] > 1): ?>
                            <a class="btn btn-sm btn-outline-secondary" href="?<?= htmlspecialchars(http_build_query($filtro + ['pagina' => $resultado['pagina'] - 1]), ENT_QUOTES, 'UTF-8') ?>">Anterior</a>
                        <?php endif; ?>
                        <span class="small">Página <?= $resultado['pagina'] ?> de <?= $resultado['paginas'] ?></span>
                        <?php if ($resultado['pagina'] < $resultado['paginas']): ?>
                            <a class="btn btn-sm btn-outline-secondary" href="?<?= htmlspecialchars(http_build_query($filtro + ['pagina' => $resultado['pagina'] + 1]), ENT_QUOTES, 'UTF-8') ?>">Próxima</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
