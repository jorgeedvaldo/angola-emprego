<?php

namespace App\Services;

use FilesystemIterator;

/**
 * Que utilizadores cadastrados estão online neste momento.
 *
 * Cada utilizador é um ficheiro vazio numa pasta (`u-{id}`); a hora do último
 * aviso é a data de modificação do ficheiro. Contar é listar a pasta e ver
 * quais são recentes. Quem não tem conta não é registado em lado nenhum.
 *
 * Porque ficheiros e não base de dados: o alojamento dá 30 ligações ao MySQL, e
 * um aviso por minuto de cada utilizador, de cada página aberta, era carga
 * constante em cima de um limite que já se esgotou uma vez. Um `touch` não
 * custa ligação nenhuma — e sendo atómico, também não precisa de bloqueios, ao
 * contrário de uma lista guardada na cache, que perdia avisos quando dois
 * pedidos a reescrevessem ao mesmo tempo.
 *
 * O mesmo utilizador em vários separadores ou aparelhos conta uma só vez.
 */
class PresencaOnline
{
    private const UTILIZADOR = 'u-';

    /**
     * Antes de só contar cadastrados, os visitantes anónimos também eram
     * registados, em ficheiros `v-…`. Já não se escrevem, mas num servidor que
     * correu essa versão ainda lá estão: a limpeza leva-os.
     */
    private const LEGADO_VISITANTE = 'v-';

    /** Os ficheiros com mais de tantas janelas são apagados. */
    private const JANELAS_ATE_APAGAR = 5;

    /** Num aviso em cada tantos corre a limpeza, para a pasta não crescer sem ninguém olhar. */
    private const UMA_LIMPEZA_EM = 100;

    private string $pasta;

    public function __construct(?string $pasta = null)
    {
        $this->pasta = rtrim($pasta ?: (config('presenca.pasta') ?: storage_path('framework/presenca')), '/');
    }

    /** Regista que este utilizador está aqui agora. */
    public function registar(int $utilizador): void
    {
        if (!is_dir($this->pasta)) {
            // O @ é para dois pedidos que cheguem ao mesmo tempo com a pasta
            // ainda por criar.
            @mkdir($this->pasta, 0775, true);
        }

        @touch($this->pasta . '/' . self::UTILIZADOR . $utilizador, now()->getTimestamp());

        if (random_int(1, self::UMA_LIMPEZA_EM) === 1) {
            $this->limpar();
        }
    }

    public function contar(): int
    {
        return count($this->utilizadores());
    }

    /**
     * Os utilizadores online, do mais recente para o mais antigo.
     *
     * @return array<int, int>  id do utilizador => hora do último aviso
     */
    public function utilizadores(): array
    {
        $desde = now()->getTimestamp() - $this->janela();
        $ids = [];

        foreach ($this->ficheiros() as $nome => $hora) {
            if ($hora >= $desde && str_starts_with($nome, self::UTILIZADOR)) {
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

        foreach ($this->ficheiros() as $nome => $hora) {
            if ($hora < $limite && @unlink($this->pasta . '/' . $nome)) {
                $apagados++;
            }
        }

        return $apagados;
    }

    /** @return array<string, int>  nome => hora, dos ficheiros que esta classe escreveu ou escrevia */
    private function ficheiros(): array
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

            if (str_starts_with($nome, self::UTILIZADOR) || str_starts_with($nome, self::LEGADO_VISITANTE)) {
                $ficheiros[$nome] = $ficheiro->getMTime();
            }
        }

        return $ficheiros;
    }

    private function janela(): int
    {
        return max(1, (int) config('presenca.janela', 180));
    }
}
