<?php

function termoLikeCatalogo(string $termo): string
{
    return '%' . strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

function buscarCriadores(PDO $pdo, string $nome): array
{
    $consulta = $pdo->prepare(
        "SELECT id, nome FROM usuarios WHERE nome LIKE :nome ESCAPE '!' ORDER BY nome, id LIMIT 21"
    );
    $consulta->execute(['nome' => termoLikeCatalogo($nome)]);
    return $consulta->fetchAll();
}

function obterCriador(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare('SELECT id, nome FROM usuarios WHERE id = :id');
    $consulta->execute(['id' => $id]);
    return $consulta->fetch() ?: null;
}

function historicoProdutos(PDO $pdo, int $criadorId, string $ordem, int $pagina = 1, string $nomeProduto = ''): array
{
    $ordem = $ordem === 'ASC' ? 'ASC' : 'DESC';
    $porPagina = 50;
    $filtro = 'p.usuario_id = :id';
    $parametros = ['id' => $criadorId];
    if ($nomeProduto !== '') {
        $filtro .= " AND p.nome LIKE :nome ESCAPE '!'";
        $parametros['nome'] = termoLikeCatalogo($nomeProduto);
    }

    $contagem = $pdo->prepare("SELECT COUNT(*) FROM produtos p WHERE $filtro");
    $contagem->execute($parametros);
    $total = (int) $contagem->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($paginas, max(1, $pagina));
    $consulta = $pdo->prepare(
        "SELECT p.id, p.nome, p.preco, p.descricao, u.nome AS criador, p.criado_em
         FROM produtos p JOIN usuarios u ON u.id = p.usuario_id
         WHERE $filtro
         ORDER BY p.criado_em $ordem, p.id $ordem
         LIMIT :limite OFFSET :inicio"
    );
    foreach ($parametros as $campo => $valor) {
        $consulta->bindValue(':' . $campo, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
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
