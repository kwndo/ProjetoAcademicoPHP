<?php

function buscarCriadores(PDO $pdo, string $nome): array
{
    $nome = strtr($nome, ['!' => '!!', '%' => '!%', '_' => '!_']);
    $consulta = $pdo->prepare(
        "SELECT id, nome FROM usuarios WHERE nome LIKE :nome ESCAPE '!' ORDER BY nome, id LIMIT 21"
    );
    $consulta->execute(['nome' => '%' . $nome . '%']);
    return $consulta->fetchAll();
}

function obterCriador(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare('SELECT id, nome FROM usuarios WHERE id = :id');
    $consulta->execute(['id' => $id]);
    return $consulta->fetch() ?: null;
}

function historicoProdutos(PDO $pdo, int $criadorId, string $ordem, int $pagina = 1): array
{
    $ordem = $ordem === 'ASC' ? 'ASC' : 'DESC';
    $porPagina = 50;
    $contagem = $pdo->prepare('SELECT COUNT(*) FROM produtos WHERE usuario_id = :id');
    $contagem->execute(['id' => $criadorId]);
    $total = (int) $contagem->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($paginas, max(1, $pagina));
    $consulta = $pdo->prepare(
        "SELECT p.id, p.nome, u.nome AS criador, p.criado_em
         FROM produtos p JOIN usuarios u ON u.id = p.usuario_id
         WHERE p.usuario_id = :id
         ORDER BY p.criado_em $ordem, p.id $ordem
         LIMIT :limite OFFSET :inicio"
    );
    $consulta->bindValue(':id', $criadorId, PDO::PARAM_INT);
    $consulta->bindValue(':limite', $porPagina, PDO::PARAM_INT);
    $consulta->bindValue(':inicio', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
    $consulta->execute();

    return [
        'itens' => $consulta->fetchAll(),
        'total' => $total,
        'pagina' => $pagina,
        'paginas' => $paginas,
    ];
}
