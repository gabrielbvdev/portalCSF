<?php

function buscarProdutosLoja(PDO $pdo, ?int $idProduto = null, bool $bloquear = false): array
{
    $sql = 'SELECT p.id, p.nome_produto, p.descricao, p.preco, p.preco_demonstrativo, p.imagem_url,
                   s.id AS id_subcategoria, s.nome AS nome_subcategoria, s.colunas_vitrine,
                   s.codigo AS tipo_produto, c.codigo AS categoria, c.modalidade_cobranca,
                   cl.id AS id_classe, cl.nome AS nome_classe,
                   s.requer_dependentes, s.dependentes_minimos, s.dependentes_maximos,
                   s.requer_entrega, s.antecedencia_minima_entrega_minutos,
                   p.limite_idade_configurado, p.idade_maxima
            FROM produtos p
            INNER JOIN subcategorias_produtos s ON s.id = p.id_subcategoria
            INNER JOIN categorias_produtos c ON c.id = s.id_categoria
            LEFT JOIN classes_produtos cl ON cl.id = p.id_classe AND cl.id_subcategoria = s.id
            WHERE p.ativo = 1 AND p.exibir_loja = 1 AND p.preco > 0
              AND s.ativa = 1 AND c.ativa = 1';
    $parametros = [];

    if ($idProduto !== null) {
        $sql .= ' AND p.id = :id';
        $parametros['id'] = $idProduto;
    }

    $sql .= " ORDER BY c.ordem, c.nome, s.ordem, s.nome,
                    CASE WHEN c.codigo = 'planos' THEN p.preco END,
                    cl.ordem, cl.nome, p.nome_produto, p.id";
    if ($bloquear) {
        $sql .= ' FOR SHARE';
    }

    $consulta = $pdo->prepare($sql);
    $consulta->execute($parametros);

    return $consulta->fetchAll();
}
