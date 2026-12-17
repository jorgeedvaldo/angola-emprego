<?php

namespace App\Services;

use FilesystemIterator;

/**
 * Quem está online neste momento.
 *
 * Cada pessoa é um ficheiro vazio numa pasta; a hora do último aviso é a data
 * de modificação do ficheiro. Contar é listar a pasta e ver quais são recentes.
 *
 * Porque ficheiros e não base de dados: o alojamento dá 30 ligações ao MySQL, e
 * um aviso por minuto de cada visitante, de cada página aberta, era carga
 * constante em cima de um limite que já se esgotou uma vez. Um `touch` não
 * custa ligação nenhuma — e sendo atómico, também não precisa de bloqueios, ao
 * contrário de uma lista guardada na cache, que perdia avisos quando dois
 * pedidos a reescrevessem ao mesmo tempo.
 *
 *   u-{id}      utilizador com sessão iniciada — conta uma vez, em quantos
 *               separadores ou aparelhos estiver
 *   v-{hash}    visitante sem sessão iniciada — um por browser
 */
class PresencaOnline
{
    private const UTILIZADOR = 'u-';
    private const VISITANTE = 'v-';

    /** Os ficheiros com mais de tantas janelas são apagados. */
    private const JANELAS_ATE_APAGAR = 5;

    /** Num aviso em cada tantos corre a limpeza, para a pasta não crescer sem ninguém olhar. */
    private const UMA_LIMPEZA_EM = 100;

    private string $pasta;

    public function __construct(?string $pasta = null)
    {
        $this->pasta = rtrim($pasta ?: (config('presenca.pasta') ?: storage_path('framework/presenca')), '/');
    }

    /**
     * Regista que esta pessoa está aqui agora.
     *
     * @param int|null $utilizador  o id, se tiver sessão iniciada
     * @param string   $browser     identifica o browser e tem de sobreviver ao login
     *                              (ver PresencaController); nunca vai em claro para o disco
     */
    public function registar(?int $utilizador, string $browser): void
    {
        $this->garantirPasta();

        $agora = now()->getTimestamp();
        $visitante = $this->pasta . '/' . self::VISITANTE . sha1($browser);

        if ($utilizador !== null) {
            @touch($this->pasta . '/' . self::UTILIZADOR . $utilizador, $agora);

            // Quem acabou de iniciar sessão deixa de ser visitante: sem isto
            // contava duas vezes durante a janela.
            @unlink($visitante);
        } else {
            @touch($visitante, $agora);
        }

        if (random_int(1, self::UMA_LIMPEZA_EM) === 1) {
            $this->limpar();
        }
    }

    /**
     * @return array{total: int, utilizadores: int, visitantes: int}
     */
    public function contar(): array
    {
        $utilizadores = 0;
        $visitantes = 0;

        // Uma só leitura da pasta: este método corre a cada actualização do painel.
        foreach (array_keys($this->recentes()) as $nome) {
            str_starts_with($nome, self::UTILIZADOR) ? $utilizadores++ : $visitantes++;
        }

        return [
            'total' => $utilizadores + $visitantes,
            'utilizadores' => $utilizadores,
            'visitantes' => $visitantes,
        ];
    }

    /**
     * Os utilizadores com sessão iniciada que estão online, do mais recente
     * para o mais antigo.
     *
     * @return array<int, int>  id do utilizador => hora do último aviso
     */
    public function utilizadores(): array
    {
        $ids = [];

        foreach ($this->recentes() as $nome => $hora) {
            if (str_starts_with($nome, self::UTILIZADOR)) {
                $ids[(int) substr($nome, strlen(self::UTILIZADOR))] = $hora;
            }
        }

        arsort($ids);

        return $ids;
    }

    /**
     * Apaga o que já ninguém vai querer contar.
     *
     * @return int quantos ficheiros saíram
     */
    public function limpar(): int
    {
        $limite = now()->getTimestamp() - $this->janela() * self::JANELAS_ATE_APAGAR;
        $apagados = 0;

        foreach ($this->todos() as $nome => $hora) {
            if ($hora < $limite && @unlink($this->pasta . '/' . $nome)) {
                $apagados++;
            }
        }

        return $apagados;
    }

    /** @return array<string, int>  nome do ficheiro => hora, só dentro da janela */
    private function recentes(): array
    {
        $desde = now()->getTimestamp() - $this->janela();

        return array_filter($this->todos(), fn (int $hora) => $hora >= $desde);
    }

    /** @return array<string, int> */
    private function todos(): array
    {
        if (!is_dir($this->pasta)) {
            return [];
        }

        // O PHP guarda em memória o que já perguntou ao disco sobre cada
        // ficheiro; sem isto, uma data actualizada há instantes lia-se velha.
        clearstatcache(true);

        $ficheiros = [];

        foreach (new FilesystemIterator($this->pasta, FilesystemIterator::SKIP_DOTS) as $ficheiro) {
            $nome = $ficheiro->getFilename();

            if (str_starts_with($nome, self::UTILIZADOR) || str_starts_with($nome, self::VISITANTE)) {
                $ficheiros[$nome] = $ficheiro->getMTime();
            }
        }

        return $ficheiros;
    }

    private function janela(): int
    {
        return max(1, (int) config('presenca.janela', 180));
    }

    private function garantirPasta(): void
    {
        if (!is_dir($this->pasta)) {
            // O @ e a segunda verificação são para dois pedidos que cheguem
            // ao mesmo tempo com a pasta ainda por criar.
            @mkdir($this->pasta, 0775, true);
        }
    }
}
