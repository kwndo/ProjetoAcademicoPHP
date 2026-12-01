<?php if ($resultado['itens'] === []): ?>
    <p class="text-secondary mb-0"><?= !empty($mostrarDetalhes) ? 'Nenhum produto da sua conta corresponde à consulta.' : 'Este usuário ainda não tem produtos cadastrados.' ?></p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">Produtos, criadores e datas de criação</caption>
            <thead>
                <tr>
                    <th scope="col">Produto</th>
                    <?php if (!empty($mostrarDetalhes)): ?>
                        <th scope="col">Preço</th>
                        <th scope="col">Descrição</th>
                    <?php else: ?>
                        <th scope="col">Criador</th>
                    <?php endif; ?>
                    <th scope="col" class="text-nowrap">Criado em</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($resultado['itens'] as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <?php if (!empty($mostrarDetalhes)): ?>
                        <td class="text-nowrap">R$ <?= number_format((float) $item['preco'], 2, ',', '.') ?></td>
                        <td><?= htmlspecialchars((string) $item['descricao'], ENT_QUOTES, 'UTF-8') ?></td>
                    <?php else: ?>
                        <td><?= htmlspecialchars($item['criador'], ENT_QUOTES, 'UTF-8') ?></td>
                    <?php endif; ?>
                    <td class="text-nowrap font-monospace"><small><?= htmlspecialchars($item['criado_em'], ENT_QUOTES, 'UTF-8') ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
