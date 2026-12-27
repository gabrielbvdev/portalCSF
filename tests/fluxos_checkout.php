<?php

require_once dirname(__DIR__) . '/ecommerce/fluxos.php';

function normalizarCpf(string $cpf): string
{
    return preg_replace('/\D/', '', $cpf);
}

function cpfFicticio(int $numero): string
{
    $cpf = str_pad((string) $numero, 9, '0', STR_PAD_LEFT);
    for ($posicao = 9; $posicao <= 10; $posicao++) {
        $soma = 0;
        for ($i = 0; $i < $posicao; $i++) {
            $soma += (int) $cpf[$i] * ($posicao + 1 - $i);
        }
        $digito = ($soma * 10) % 11;
        $cpf .= $digito === 10 ? '0' : (string) $digito;
    }
    return $cpf;
}

function verificar(bool $condicao, string $caso): void
{
    if (!$condicao) {
        throw new RuntimeException("Falha: {$caso}");
    }
}

function rejeitar(callable $acao, string $mensagem, string $caso): void
{
    try {
        $acao();
    } catch (DomainException $erro) {
        verificar(str_contains($erro->getMessage(), $mensagem), $caso . ': mensagem inesperada');
        return;
    }
    throw new RuntimeException("Falha: {$caso} não foi rejeitado");
}

date_default_timezone_set('America/Bahia');
$hoje = new DateTimeImmutable('today');
$nascimento = static fn (int $anos): string => $hoje->modify("-{$anos} years")->format('Y-m-d');
$produto = [
    'requer_dependentes' => 1, 'limite_idade_configurado' => 1, 'idade_maxima' => 60,
    'dependentes_minimos' => 1, 'dependentes_maximos' => 9,
    'requer_entrega' => 0, 'antecedencia_minima_entrega_minutos' => null,
];
$titular = cpfFicticio(100000001);
$dependente = [
    'nome' => 'Pessoa de teste', 'cpf' => cpfFicticio(100000002),
    'parentesco' => 'filho', 'data_nascimento' => $nascimento(60),
];
$dados = ['nascimento_titular' => $nascimento(60), 'dependentes' => [$dependente], 'responsavel_financeiro' => '0'];
$validar = static fn (array $p, array $d, ?string $cadastrado = null): array => validarFluxoCheckout($p, $d, $titular, $cadastrado);

$resultado = $validar($produto, $dados);
verificar($resultado['nascimento_titular'] === $nascimento(60) && $resultado['dependentes'][0]['responsavel'] === 1, 'limite exato e responsável');
rejeitar(fn () => $validar($produto, $dados, $nascimento(61)), 'titular ultrapassa', 'data cadastrada prevalece');
verificar($validar($produto, $dados, $nascimento(59))['nascimento_titular'] === $nascimento(59), 'data cadastrada é persistida');

$variante = $dados;
$variante['dependentes'] = [];
rejeitar(fn () => $validar($produto, $variante), 'de 1 a 9', 'nenhum dependente');
$variante = $dados;
for ($i = 1; $i < 10; $i++) {
    $variante['dependentes'][] = array_replace($dependente, ['cpf' => cpfFicticio(100000002 + $i)]);
}
$nove = $variante;
array_pop($nove['dependentes']);
verificar(count($validar($produto, $nove)['dependentes']) === 9, 'nove dependentes');
rejeitar(fn () => $validar($produto, $variante), 'de 1 a 9', 'dez dependentes');

foreach ([
    ['responsavel_financeiro', '', 'responsável financeiro'],
    ['responsavel_financeiro', '3', 'responsável financeiro'],
    ['nascimento_titular', '0000-01-01', 'data de nascimento'],
    ['nascimento_titular', $nascimento(61), 'titular ultrapassa'],
] as [$campo, $valor, $mensagem]) {
    $variante = $dados;
    $variante[$campo] = $valor;
    rejeitar(fn () => $validar($produto, $variante), $mensagem, $campo);
}
foreach ([
    ['cpf', '123', 'CPF válido'],
    ['cpf', $titular, 'CPF válido'],
    ['parentesco', 'primo', 'parentesco válido'],
    ['data_nascimento', '2025-02-30', 'data de nascimento'],
    ['data_nascimento', $hoje->modify('+1 day')->format('Y-m-d'), 'data de nascimento'],
    ['data_nascimento', $nascimento(61), 'idade máxima'],
] as [$campo, $valor, $mensagem]) {
    $variante = $dados;
    $variante['dependentes'][0][$campo] = $valor;
    rejeitar(fn () => $validar($produto, $variante), $mensagem, "dependente {$campo}");
}
$variante = $dados;
$variante['dependentes'][] = $dependente;
rejeitar(fn () => $validar($produto, $variante), 'CPF válido', 'CPF duplicado');
$variante = $dados;
$variante['dependentes'][0]['parentesco'] = 'irma';
$variante['dependentes'][0]['data_nascimento'] = $nascimento(50);
verificar(count($validar($produto, $variante)['dependentes']) === 1, 'irmã com 50 anos');
$variante['dependentes'][0]['data_nascimento'] = $nascimento(51);
rejeitar(fn () => $validar($produto, $variante), 'limite de 50 anos', 'irmã com 51 anos');
$semLimite = array_replace($produto, ['idade_maxima' => null]);
verificar(count($validar($semLimite, $dados, $nascimento(90))['dependentes']) === 1, 'plano sem limite');
rejeitar(fn () => $validar(array_replace($produto, ['limite_idade_configurado' => 0]), $dados), 'ainda não foi configurada', 'plano não configurado');
rejeitar(fn () => $validar(array_replace($produto, ['dependentes_maximos' => 10]), $dados), 'não foram configurados corretamente', 'configuração inválida');

$coroa = array_replace($produto, ['requer_dependentes' => 0, 'requer_entrega' => 1, 'antecedencia_minima_entrega_minutos' => 180]);
$velorio = (new DateTimeImmutable())->modify('+181 minutes');
$entrega = ['endereco_entrega' => 'Rua de teste, 123', 'data_velorio' => $velorio->format('Y-m-d'), 'hora_velorio' => $velorio->format('H:i')];
verificar($validar($coroa, $entrega)['entrega']['endereco'] === $entrega['endereco_entrega'], 'entrega válida');
$variante = $entrega;
$variante['endereco_entrega'] = '';
rejeitar(fn () => $validar($coroa, $variante), 'endereço de entrega', 'endereço vazio');
$variante = $entrega;
$cedo = (new DateTimeImmutable())->modify('+179 minutes');
$variante['data_velorio'] = $cedo->format('Y-m-d');
$variante['hora_velorio'] = $cedo->format('H:i');
rejeitar(fn () => $validar($coroa, $variante), '180 minutos', 'antecedência insuficiente');
rejeitar(fn () => $validar(array_replace($coroa, ['antecedencia_minima_entrega_minutos' => null]), $entrega), 'ainda não foi configurado', 'prazo não configurado');
verificar($validar(array_replace($coroa, ['requer_entrega' => 0]), [])['entrega'] === null, 'produto sem requisitos');
echo "Testes dos fluxos aprovados.\n";
