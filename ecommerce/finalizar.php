<?php
require_once dirname(__DIR__) . '/includes/database.php';
require_once __DIR__ . '/catalogo.php';
require_once __DIR__ . '/fluxos.php';

header('Content-Type: application/json; charset=utf-8');

function responderCheckout(int $codigoHttp, array $dados): void
{
    http_response_code($codigoHttp);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderCheckout(405, ['sucesso' => false, 'mensagem' => 'Método não permitido.']);
}

$csrf = (string) ($_POST['csrf'] ?? '');
if ($csrf === '' || !hash_equals((string) ($_SESSION['ecommerce_csrf'] ?? ''), $csrf)) {
    responderCheckout(403, ['sucesso' => false, 'mensagem' => 'Sua sessão expirou. Atualize a página e tente novamente.']);
}

$idProduto = filter_var($_POST['id_produto'] ?? null, FILTER_VALIDATE_INT);
$nome = trim((string) ($_POST['nome'] ?? ''));
$cpf = normalizarCpf((string) ($_POST['cpf'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$telefone = trim((string) ($_POST['telefone'] ?? ''));
$preferenciaContato = (string) ($_POST['aceita_contato_comercial'] ?? '');
$preferenciaContatoInformada = in_array($preferenciaContato, ['0', '1'], true);
$aceitaContato = $preferenciaContato === '1';

if (!$idProduto || $idProduto < 1) {
    responderCheckout(400, ['sucesso' => false, 'mensagem' => 'Selecione um produto para continuar.']);
}
if (!cpfCheckoutValido($cpf)) {
    responderCheckout(400, ['sucesso' => false, 'mensagem' => 'Informe um CPF válido.']);
}
$digitosTelefone = preg_replace('/\D/', '', $telefone) ?? '';
if (!isset($_SESSION['usuario_id'])) {
    if ($nome === '' || mb_strlen($nome) > 255) {
        responderCheckout(400, ['sucesso' => false, 'mensagem' => 'Informe um nome completo válido.']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
        responderCheckout(400, ['sucesso' => false, 'mensagem' => 'Informe um e-mail válido.']);
    }
    if (mb_strlen($telefone) > 25 || strlen($digitosTelefone) < 8) {
        responderCheckout(400, ['sucesso' => false, 'mensagem' => 'Informe um telefone válido.']);
    }
}

try {
    $pdo = obterPdo();
    $pdo->beginTransaction();
    $produto = buscarProdutosLoja($pdo, $idProduto, true)[0] ?? null;
    if (!$produto) {
        $pdo->rollBack();
        responderCheckout(404, ['sucesso' => false, 'mensagem' => 'Este produto não está disponível. Atualize a loja e tente novamente.']);
    }

    $clienteIdSessao = (int) ($_SESSION['usuario_id'] ?? 0);
    if ($clienteIdSessao > 0) {
        $clienteConsulta = $pdo->prepare(
            'SELECT id, cpf, nome_completo, email, telefone, data_nascimento, possui_login
             FROM adm_clientes WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $clienteConsulta->execute(['id' => $clienteIdSessao]);
        $cliente = $clienteConsulta->fetch();
        if (!$cliente || (int) $cliente['possui_login'] !== 1) {
            $pdo->rollBack();
            responderCheckout(401, ['sucesso' => false, 'mensagem' => 'Entre novamente no portal para continuar.']);
        }
        if (normalizarCpf((string) $cliente['cpf']) !== $cpf) {
            $pdo->rollBack();
            responderCheckout(409, ['sucesso' => false, 'mensagem' => 'Use o CPF vinculado à sua conta do portal.']);
        }
        $clienteId = (int) $cliente['id'];
    } else {
        $clienteConsulta = $pdo->prepare(
            'SELECT id, possui_login FROM adm_clientes WHERE cpf = :cpf LIMIT 1 FOR UPDATE'
        );
        $clienteConsulta->execute(['cpf' => $cpf]);
        $cliente = $clienteConsulta->fetch();

        if ($cliente && (int) $cliente['possui_login'] === 1) {
            $dependentesPendentes = $_POST['dependentes'] ?? [];
            if (!is_array($dependentesPendentes) || count($dependentesPendentes) > 9) {
                throw new DomainException('Revise os dados dos dependentes antes de continuar.');
            }
            $dadosPendentes = [];
            foreach (['nascimento_titular', 'endereco_entrega', 'data_velorio', 'hora_velorio', 'responsavel_financeiro'] as $campo) {
                $dadosPendentes[$campo] = textoCheckout($_POST[$campo] ?? null);
            }
            foreach ($dependentesPendentes as $indice => $dependente) {
                if (!is_array($dependente) || !ctype_digit((string) $indice)) {
                    throw new DomainException('Revise os dados dos dependentes antes de continuar.');
                }
                foreach (['nome', 'cpf', 'parentesco', 'data_nascimento'] as $campo) {
                    $dadosPendentes['dependentes'][$indice][$campo] = textoCheckout($dependente[$campo] ?? null);
                }
            }
            if (strlen(json_encode($dadosPendentes, JSON_THROW_ON_ERROR)) > 10000) {
                throw new DomainException('Os dados informados excedem o tamanho permitido.');
            }
            $_SESSION['ecommerce_produto_pendente'] = (int) $produto['id'];
            $_SESSION['ecommerce_dados_pendentes'] = ['cpf' => $cpf, 'dados' => $dadosPendentes];
            $pdo->rollBack();
            responderCheckout(409, [
                'sucesso' => false,
                'codigo' => 'login_requerido',
                'mensagem' => 'Este CPF já possui acesso ao portal. Entre para continuar a compra.',
            ]);
        }

        if ($cliente) {
            $clienteId = (int) $cliente['id'];
        } else {
            $clienteInsert = $pdo->prepare(
                'INSERT INTO adm_clientes
                    (cpf, nome_completo, email, telefone, senha_hash, possui_login, deve_trocar_senha, status,
                     aceita_contato_comercial, data_preferencia_comercial)
                 VALUES
                    (:cpf, :nome, :email, :telefone, NULL, 0, 1, :status, :aceita_contato, :data_preferencia)'
            );
            $clienteInsert->execute([
                'cpf' => $cpf,
                'nome' => $nome,
                'email' => $email,
                'telefone' => $telefone,
                'status' => 'ativo',
                'aceita_contato' => $preferenciaContatoInformada ? (int) $aceitaContato : null,
                'data_preferencia' => $preferenciaContatoInformada ? date('Y-m-d H:i:s') : null,
            ]);
            $clienteId = (int) $pdo->lastInsertId();
        }

        if ($cliente && $preferenciaContatoInformada) {
            $preferencia = $pdo->prepare(
                'UPDATE adm_clientes
                 SET aceita_contato_comercial = :aceita_contato, data_preferencia_comercial = NOW()
                 WHERE id = :id'
            );
            $preferencia->execute(['id' => $clienteId, 'aceita_contato' => (int) $aceitaContato]);
        }
    }

    $fluxo = validarFluxoCheckout(
        $produto,
        $_POST,
        $cpf,
        $clienteIdSessao > 0 ? ($cliente['data_nascimento'] ?? null) : null
    );

    $pedidoInsert = $pdo->prepare(
        "INSERT INTO pedidos (id_cliente, valor_total, status) VALUES (:id_cliente, :valor, 'simulado')"
    );
    $pedidoInsert->execute(['id_cliente' => $clienteId, 'valor' => $produto['preco']]);
    $pedidoId = (int) $pdo->lastInsertId();

    $itemInsert = $pdo->prepare(
        'INSERT INTO pedidos_itens
            (id_pedido, id_produto, nome_produto, tipo_produto, modalidade_cobranca, quantidade, valor_unitario, data_nascimento_titular)
         VALUES
            (:id_pedido, :id_produto, :nome, :tipo, :modalidade, 1, :valor, :nascimento_titular)'
    );
    $itemInsert->execute([
        'id_pedido' => $pedidoId,
        'id_produto' => (int) $produto['id'],
        'nome' => $produto['nome_produto'],
        'tipo' => $produto['tipo_produto'],
        'modalidade' => $produto['modalidade_cobranca'],
        'valor' => $produto['preco'],
        'nascimento_titular' => $fluxo['nascimento_titular'],
    ]);
    $itemId = (int) $pdo->lastInsertId();

    if ($fluxo['dependentes'] !== []) {
        $dependenteInsert = $pdo->prepare(
            'INSERT INTO pedidos_dependentes (id_pedido_item, nome, cpf, data_nascimento, parentesco, responsavel_financeiro)
             VALUES (:item, :nome, :cpf, :nascimento, :parentesco, :responsavel)'
        );
        foreach ($fluxo['dependentes'] as $dependente) {
            $dependenteInsert->execute([
                'item' => $itemId, 'nome' => $dependente['nome'], 'cpf' => $dependente['cpf'],
                'nascimento' => $dependente['data_nascimento'], 'parentesco' => $dependente['parentesco'],
                'responsavel' => $dependente['responsavel'],
            ]);
        }
    }

    if ($fluxo['entrega'] !== null) {
        $entregaInsert = $pdo->prepare(
            'INSERT INTO pedidos_entregas (id_pedido_item, endereco, data_hora_velorio)
             VALUES (:item, :endereco, :data_hora)'
        );
        $entregaInsert->execute([
            'item' => $itemId, 'endereco' => $fluxo['entrega']['endereco'],
            'data_hora' => $fluxo['entrega']['data_hora'],
        ]);
    }

    $pagamentoInsert = $pdo->prepare(
        "INSERT INTO pedidos_pagamentos (id_pedido, ambiente, status, valor)
         VALUES (:id_pedido, 'simulado', 'simulado', :valor)"
    );
    $pagamentoInsert->execute(['id_pedido' => $pedidoId, 'valor' => $produto['preco']]);

    $historicoInsert = $pdo->prepare(
        "INSERT INTO pedidos_historico_status (id_pedido, status_anterior, status_novo, motivo)
         VALUES (:id_pedido, NULL, 'simulado', :motivo)"
    );
    $historicoInsert->execute([
        'id_pedido' => $pedidoId,
        'motivo' => 'Registro de checkout simulado; sem cobrança ou contratação.',
    ]);

    $pdo->commit();
    $_SESSION['ecommerce_ultimo_pedido'] = $pedidoId;
    $_SESSION['ecommerce_ultimo_cliente'] = $clienteId;
    unset($_SESSION['ecommerce_produto_pendente'], $_SESSION['ecommerce_dados_pendentes']);
    $_SESSION['ecommerce_csrf'] = bin2hex(random_bytes(32));

    responderCheckout(201, [
        'sucesso' => true,
        'redirecionar' => APP_URL_BASE . '/ecommerce/?pedido=' . $pedidoId,
    ]);
} catch (DomainException $erro) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderCheckout(400, ['sucesso' => false, 'mensagem' => $erro->getMessage()]);
} catch (Throwable $erro) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Falha ao registrar checkout simulado: ' . $erro->getMessage());
    responderCheckout(500, ['sucesso' => false, 'mensagem' => 'Não foi possível registrar a simulação agora. Tente novamente.']);
}
