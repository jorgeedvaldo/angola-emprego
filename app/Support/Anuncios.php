<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Onde se mostram anúncios do AdSense.
 *
 * O administrador liga e desliga tudo no painel ("Anúncios (AdSense)"): um
 * interruptor geral e um por tipo de página — a que chamamos zona.
 *
 * Cada página diz a que zona pertence com `@section('anuncios', 'zona')`, e o
 * layout só carrega o script do AdSense se a zona estiver ligada. É o único
 * jeito de desligar os anúncios *automáticos* numa página: o AdSense decide
 * sozinho onde os pôr, desde que o script esteja lá. Sem script, não há anúncio.
 *
 * Duas coisas que importam:
 *
 *  - Lê-se da cache, nunca da base de dados por pedido. O alojamento dá 30
 *    ligações ao MySQL, e isto corre em todas as páginas.
 *  - Falha para os valores por omissão, nunca para um erro. Entre o `git pull`
 *    e o `artisan migrate` a tabela ainda não existe, e o site não pode cair por
 *    causa disso.
 */
class Anuncios
{
    private const CHAVE = 'anuncios';

    private const CACHE = 'anuncios:configuracao';

    /** A zona de uma página que não declarou nenhuma. Desligada: na dúvida, sem anúncio. */
    public const OUTRAS = 'outras';

    /**
     * As zonas, por ordem de aparição no painel.
     *
     * 'padrao' é o que vale enquanto o administrador não mexer: ligados os sítios
     * com conteúdo; desligados os sem conteúdo editorial — o AdSense proíbe
     * anúncios em ecrãs de login, de erro e de formulários —, e o perfil público,
     * que é conteúdo escrito por cada utilizador.
     *
     * @var array<string, array{nome: string, ajuda: string, padrao: bool}>
     */
    public const ZONAS = [
        'inicio' => [
            'nome' => 'Página inicial',
            'ajuda' => 'A página de entrada do site.',
            'padrao' => true,
        ],
        'vagas_lista' => [
            'nome' => 'Lista de vagas',
            'ajuda' => 'A pesquisa e a lista em /vagas.',
            'padrao' => true,
        ],
        'vaga_detalhe' => [
            'nome' => 'Página de cada vaga',
            'ajuda' => 'Inclui os dois blocos de anúncio dentro da vaga.',
            'padrao' => true,
        ],
        'noticias_lista' => [
            'nome' => 'Lista de notícias',
            'ajuda' => 'O blog em /noticias.',
            'padrao' => true,
        ],
        'artigo' => [
            'nome' => 'Página de cada artigo',
            'ajuda' => 'Artigos e notícias.',
            'padrao' => true,
        ],
        'cursos' => [
            'nome' => 'Cursos',
            'ajuda' => 'A lista de cursos, cada curso e a validação de certificados.',
            'padrao' => true,
        ],
        'empresas' => [
            'nome' => 'Empresas e recrutadores',
            'ajuda' => 'A lista de empresas e a página "Empresas e recrutadores". As páginas de carreiras de cada empresa nunca têm anúncios.',
            'padrao' => true,
        ],
        'ferramentas' => [
            'nome' => 'Ferramentas',
            'ajuda' => 'O analisador de CV, a explicação da análise e as ATM.',
            'padrao' => true,
        ],
        'sobre' => [
            'nome' => 'Sobre nós',
            'ajuda' => 'A página institucional.',
            'padrao' => true,
        ],
        'perfil_publico' => [
            'nome' => 'Perfil público dos utilizadores',
            'ajuda' => 'As páginas /@utilizador. O texto é escrito por cada utilizador, e o AdSense pode recusar anúncios ao lado de conteúdo que o editor não controla.',
            'padrao' => false,
        ],
        'conta' => [
            'nome' => 'Conta, formulários e painel da empresa',
            'ajuda' => 'Entrar, registar, recuperar senha, o perfil privado, o painel da empresa, planos e pagamentos, a área de aluno. Ecrãs sem conteúdo editorial.',
            'padrao' => false,
        ],
        'erros' => [
            'nome' => 'Páginas de erro',
            'ajuda' => '403, 404, 419 e 500.',
            'padrao' => false,
        ],
    ];

    /**
     * O interruptor geral e o estado de cada zona.
     *
     * @return array{ligados: bool, zonas: array<string, bool>}
     */
    public static function configuracao(): array
    {
        if (app()->bound('anuncios.configuracao')) {
            return app('anuncios.configuracao');
        }

        $configuracao = self::lerDaCache();

        // Uma vez por pedido: o layout e os blocos da vaga perguntam várias vezes.
        app()->instance('anuncios.configuracao', $configuracao);

        return $configuracao;
    }

    /** Devem mostrar-se anúncios nesta zona? */
    public static function activo(?string $zona): bool
    {
        $configuracao = self::configuracao();

        if (!$configuracao['ligados']) {
            return false;
        }

        return $configuracao['zonas'][$zona ?: self::OUTRAS] ?? false;
    }

    /**
     * Grava o que o administrador escolheu. As zonas que não existem ignoram-se,
     * e uma zona que não vem na lista fica como estava — não se desliga por
     * não ter sido mencionada.
     *
     * @param array<string, mixed> $zonas
     */
    public static function guardar(bool $ligados, array $zonas): void
    {
        $guardar = self::configuracao()['zonas'];

        foreach (self::ZONAS as $id => $zona) {
            if (array_key_exists($id, $zonas)) {
                $guardar[$id] = (bool) $zonas[$id];
            }
        }

        Setting::updateOrCreate(['key' => self::CHAVE], ['value' => ['ligados' => $ligados, 'zonas' => $guardar]]);

        // O que está em cache já não vale: a mudança tem de se ver no pedido seguinte.
        Cache::forget(self::CACHE);
        app()->forgetInstance('anuncios.configuracao');
    }

    /** O ID do editor do AdSense (ca-pub-…). */
    public static function cliente(): string
    {
        return (string) config('services.adsense.client');
    }

    /** @return array{ligados: bool, zonas: array<string, bool>} */
    public static function porOmissao(): array
    {
        return [
            'ligados' => true,
            'zonas' => array_map(fn (array $zona) => $zona['padrao'], self::ZONAS),
        ];
    }

    private static function lerDaCache(): array
    {
        $guardada = Cache::get(self::CACHE);

        if (is_array($guardada)) {
            return $guardada;
        }

        try {
            $valor = Setting::where('key', self::CHAVE)->value('value');
        } catch (Throwable $erro) {
            // A tabela ainda não existe, ou a base de dados não responde. Não
            // se guarda em cache: assim que voltar a haver tabela, lê-se.
            Log::notice('[anuncios] Definições indisponíveis, a usar os valores por omissão.', [
                'erro' => $erro->getMessage(),
            ]);

            return self::porOmissao();
        }

        $configuracao = self::juntarComOmissao(is_array($valor) ? $valor : []);

        Cache::forever(self::CACHE, $configuracao);

        return $configuracao;
    }

    /**
     * O que foi guardado, completado com a omissão: uma zona acrescentada
     * depois de o administrador ter gravado começa no seu valor por omissão.
     *
     * @param array<string, mixed> $guardado
     */
    private static function juntarComOmissao(array $guardado): array
    {
        $configuracao = self::porOmissao();

        if (array_key_exists('ligados', $guardado)) {
            $configuracao['ligados'] = (bool) $guardado['ligados'];
        }

        foreach ((array) ($guardado['zonas'] ?? []) as $id => $ligada) {
            if (array_key_exists($id, $configuracao['zonas'])) {
                $configuracao['zonas'][$id] = (bool) $ligada;
            }
        }

        return $configuracao;
    }
}
