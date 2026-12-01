<?php if ($resultado['itens'] === []): ?>
    <p class="text-secondary mb-0">Este usuário ainda não tem produtos cadastrados.</p>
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
