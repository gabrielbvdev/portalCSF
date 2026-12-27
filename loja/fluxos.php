<?php

function cpfCheckoutValido(string $cpf): bool
{
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }

    for ($posicao = 9; $posicao <= 10; $posicao++) {
        $soma = 0;
        for ($indice = 0; $indice < $posicao; $indice++) {
            $soma += (int) $cpf[$indice] * (($posicao + 1) - $indice);
        }
        $digito = ($soma * 10) % 11;
        $digito = $digito === 10 ? 0 : $digito;
        if ($digito !== (int) $cpf[$posicao]) {
            return false;
        }
    }

    return true;
}

function dataCheckout(string $valor, string $formato): ?DateTimeImmutable
{
    $data = DateTimeImmutable::createFromFormat('!' . $formato, $valor);
    if (!$data || $data->format($formato) !== $valor || (int) $data->format('Y') < 1000) {
        return null;
    }

    return $data;
}

function textoCheckout(mixed $valor): string
{
    return is_string($valor) ? trim($valor) : '';
}

function validarFluxoCheckout(array $produto, array $dados, string $cpfTitular, ?string $nascimentoCadastrado): array
{
    $resultado = ['nascimento_titular' => null, 'dependentes' => [], 'entrega' => null];
    $agora = new DateTimeImmutable();
    $hoje = $agora->setTime(0, 0);

    if ((int) $produto['requer_dependentes'] === 1) {
        if ((int) $produto['limite_idade_configurado'] !== 1) {
            throw new DomainException('A regra de idade deste plano ainda não foi configurada. Entre em contato com o atendimento.');
        }
        $idadeMaxima = $produto['idade_maxima'] !== null ? (int) $produto['idade_maxima'] : null;
        $nascimentoTitular = $nascimentoCadastrado ?: textoCheckout($dados['nascimento_titular'] ?? null);
        $dataTitular = dataCheckout($nascimentoTitular, 'Y-m-d');
        if (!$dataTitular || $dataTitular > $hoje) {
            throw new DomainException('Informe uma data de nascimento válida para o titular.');
        }
        if ($idadeMaxima !== null && $dataTitular->diff($hoje)->y > $idadeMaxima) {
            throw new DomainException("O titular ultrapassa a idade máxima de {$idadeMaxima} anos deste plano.");
        }
        $resultado['nascimento_titular'] = $nascimentoTitular;
        $dependentes = $dados['dependentes'] ?? null;
        $minimo = (int) $produto['dependentes_minimos'];
        $maximo = (int) $produto['dependentes_maximos'];
        if ($minimo < 1 || $maximo < $minimo || $maximo > 9) {
            throw new DomainException('Os limites de dependentes deste plano não foram configurados corretamente. Entre em contato com o atendimento.');
        }
        if (!is_array($dependentes) || count($dependentes) < $minimo || count($dependentes) > $maximo) {
            throw new DomainException("Informe de {$minimo} a {$maximo} dependentes.");
        }
        $responsavel = textoCheckout($dados['responsavel_financeiro'] ?? null);
        if ($responsavel === '' || !array_key_exists($responsavel, $dependentes)) {
            throw new DomainException('Selecione um dependente como responsável financeiro.');
        }
        $parentescos = ['pai', 'mae', 'conjuge', 'filho', 'filha', 'sogro', 'sogra', 'neto', 'neta', 'bisneto', 'bisneta', 'irmao', 'irma', 'sobrinho', 'sobrinha'];
        $cpfs = [$cpfTitular => true];
        foreach ($dependentes as $indice => $dependente) {
            $numero = count($resultado['dependentes']) + 1;
            if (!is_array($dependente)) {
                throw new DomainException("Dados inválidos para o dependente {$numero}.");
            }
            $nome = textoCheckout($dependente['nome'] ?? null);
            $cpf = normalizarCpf(textoCheckout($dependente['cpf'] ?? null));
            $parentesco = textoCheckout($dependente['parentesco'] ?? null);
            $nascimento = textoCheckout($dependente['data_nascimento'] ?? null);
            $data = dataCheckout($nascimento, 'Y-m-d');
            if ($nome === '' || mb_strlen($nome) > 255) {
                throw new DomainException("Informe o nome do dependente {$numero}.");
            }
            if (!cpfCheckoutValido($cpf) || isset($cpfs[$cpf])) {
                throw new DomainException("Informe um CPF válido e diferente dos demais para o dependente {$numero}.");
            }
            if (!in_array($parentesco, $parentescos, true)) {
                throw new DomainException("Selecione um parentesco válido para o dependente {$numero}.");
            }
            if (!$data || $data > $hoje) {
                throw new DomainException("Informe uma data de nascimento válida para o dependente {$numero}.");
            }
            $idade = $data->diff($hoje)->y;
            if ($idadeMaxima !== null && $idade > $idadeMaxima) {
                throw new DomainException("O dependente {$numero} ultrapassa a idade máxima de {$idadeMaxima} anos deste plano.");
            }
            if (in_array($parentesco, ['irmao', 'irma', 'sobrinho', 'sobrinha'], true) && $idade > 50) {
                throw new DomainException("O dependente {$numero} ultrapassa o limite de 50 anos para irmãos e sobrinhos.");
            }
            $cpfs[$cpf] = true;
            $resultado['dependentes'][] = [
                'nome' => $nome, 'cpf' => $cpf, 'parentesco' => $parentesco,
                'data_nascimento' => $nascimento, 'responsavel' => (string) $indice === $responsavel ? 1 : 0,
            ];
        }
    }

    if ((int) $produto['requer_entrega'] === 1) {
        $endereco = textoCheckout($dados['endereco_entrega'] ?? null);
        $data = textoCheckout($dados['data_velorio'] ?? null);
        $hora = textoCheckout($dados['hora_velorio'] ?? null);
        $velorio = dataCheckout($data . ' ' . $hora, 'Y-m-d H:i');
        if ($endereco === '' || mb_strlen($endereco) > 250) {
            throw new DomainException('Informe um endereço de entrega válido.');
        }
        if ($produto['antecedencia_minima_entrega_minutos'] === null) {
            throw new DomainException('O prazo de entrega deste produto ainda não foi configurado. Entre em contato com o atendimento.');
        }
        $minutos = (int) $produto['antecedencia_minima_entrega_minutos'];
        if (!$velorio || $velorio->getTimestamp() < $agora->getTimestamp() + $minutos * 60) {
            throw new DomainException("Informe a data e o horário do velório com pelo menos {$minutos} minutos de antecedência.");
        }
        $resultado['entrega'] = ['endereco' => $endereco, 'data_hora' => $velorio->format('Y-m-d H:i:s')];
    }

    return $resultado;
}
