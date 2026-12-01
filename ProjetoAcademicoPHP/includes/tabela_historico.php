<?php if ($resultado['itens'] === []): ?>
    <p class="text-secondary mb-0"><?= !empty($mostrarDetalhes) ? 'Nenhum produto da sua conta corresponde à consulta.' : 'Este usuário ainda não tem produtos cadastrados.' ?></p>
<?php elseif (!empty($mostrarDetalhes)): ?>
    <ul class="list-group list-group-flush" aria-label="Produtos encontrados">
        <?php foreach ($resultado['itens'] as $item): ?>
            <li class="list-group-item px-0">
                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                    <h3 class="h6 mb-0 text-break"><?= htmlspecialchars($item['nome'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p class="mb-0 fw-semibold<?= $detalheResultado === 'preco' ? ' text-primary-emphasis' : '' ?>">R$ <?= number_format((float) $item['preco'], 2, ',', '.') ?></p>
                </div>
                <?php if (!empty($item['descricao'])): ?>
                    <p class="text-break mt-1 mb-1<?= $detalheResultado === 'descricao' ? ' fw-semibold' : '' ?>"><?= htmlspecialchars($item['descricao'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php elseif ($detalheResultado === 'descricao'): ?>
                    <p class="text-secondary mt-1 mb-1">Produto sem descrição cadastrada.</p>
                <?php endif; ?>
                <p class="small text-secondary mb-0">Criado em <?= htmlspecialchars($item['criado_em'], ENT_QUOTES, 'UTF-8') ?></p>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">Produtos, criadores e datas de criação</caption>
            <thead>
                <tr>
                    <th scope="col">Produto</th>
                    <th scope="col">Criador</th>
                    <th scope="col" class="text-nowrap">Criado em</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($resultado['itens'] as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($item['criador'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="text-nowrap font-monospace"><small><?= htmlspecialchars($item['criado_em'], ENT_QUOTES, 'UTF-8') ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
