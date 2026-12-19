<?php

namespace Tests\Feature;

use App\Filament\Pages\AnunciosAdsense;
use App\Models\Category;
use App\Models\Job;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Support\Anuncios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Ligar e desligar o AdSense, no painel de admin, por tipo de página.
 *
 * O AdSense põe os anúncios automáticos onde quer, desde que o script esteja na
 * página. Por isso "desligar numa página" quer dizer "não carregar o script lá",
 * e é isso que estes testes procuram no HTML.
 */
class AnunciosAdsenseTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = 'pagead2.googlesyndication.com/pagead/js/adsbygoogle.js';

    private function vaga(): Job
    {
        return Job::factory()->create();
    }

    private function artigo(): Post
    {
        return Post::create(['title' => 'Um artigo', 'slug' => 'um-artigo', 'description' => '<p>Texto.</p>']);
    }

    private function perfil(): User
    {
        return User::factory()->create(['username' => 'ana.silva', 'name' => 'Ana Silva']);
    }

    /** @return array<string, string> zona => endereço de uma página dessa zona */
    private function paginas(): array
    {
        return [
            'inicio' => '/',
            'vagas_lista' => '/vagas',
            'vaga_detalhe' => '/vagas/' . $this->vaga()->slug,
            'noticias_lista' => '/noticias',
            'artigo' => '/noticias/' . $this->artigo()->fresh()->slug,
            'cursos' => '/cursos',
            'empresas' => '/empresas',
            'ferramentas' => '/analisador-de-cv',
            'sobre' => '/sobre',
            'perfil_publico' => '/@' . $this->perfil()->username,
            'conta' => '/login',
            'erros' => '/vagas/nao-existe-de-certeza',
        ];
    }

    private function temAnuncios(string $url): bool
    {
        return str_contains($this->get($url)->getContent(), self::SCRIPT);
    }

    private function ligar(bool $ligados, array $zonas): void
    {
        Anuncios::guardar($ligados, $zonas);
    }

    // ----------------------------------------------------- os valores por omissão

    /** Enquanto o administrador não mexer: anúncios onde há conteúdo, e só aí. */
    public function test_by_default_ads_are_on_for_content_pages_and_off_for_the_rest()
    {
        $ligadas = ['inicio', 'vagas_lista', 'vaga_detalhe', 'noticias_lista', 'artigo', 'cursos', 'empresas', 'ferramentas', 'sobre'];
        $desligadas = ['perfil_publico', 'conta', 'erros'];

        foreach ($this->paginas() as $zona => $url) {
            $this->assertSame(
                in_array($zona, $ligadas, true),
                $this->temAnuncios($url),
                "A zona \"$zona\" ($url) devia estar " . (in_array($zona, $desligadas, true) ? 'desligada' : 'ligada') . ' por omissão.'
            );
        }
    }

    // --------------------------------------------------------- o interruptor geral

    public function test_the_master_switch_turns_every_page_off()
    {
        $paginas = $this->paginas();

        // Todas as zonas ligadas, e o interruptor geral desligado.
        $this->ligar(false, array_fill_keys(array_keys(Anuncios::ZONAS), true));

        foreach ($paginas as $zona => $url) {
            $this->assertFalse($this->temAnuncios($url), "Com o interruptor geral desligado, \"$zona\" ($url) ainda tem AdSense.");
        }
    }

    /** O que se escolheu zona a zona não se perde quando se desliga o geral e se volta a ligar. */
    public function test_turning_the_master_switch_back_on_restores_the_zones_as_they_were()
    {
        $this->ligar(true, ['sobre' => false, 'inicio' => true]);
        $this->ligar(false, ['sobre' => false, 'inicio' => true]);

        $this->assertFalse(Anuncios::activo('inicio'));

        $this->ligar(true, ['sobre' => false, 'inicio' => true]);

        $this->assertTrue(Anuncios::activo('inicio'));
        $this->assertFalse(Anuncios::activo('sobre'));
    }

    // -------------------------------------------------------------- por zona

    /** Desligar uma zona não afecta as outras. */
    public function test_turning_one_zone_off_only_affects_that_zone()
    {
        $this->ligar(true, ['sobre' => false]);

        $this->assertFalse($this->temAnuncios('/sobre'));
        $this->assertTrue($this->temAnuncios('/'));
        $this->assertTrue($this->temAnuncios('/vagas'));
    }

    /** O caso que motivou isto: o perfil público começa desligado e liga-se se o administrador quiser. */
    public function test_the_public_profile_is_off_and_can_be_turned_on()
    {
        $perfil = '/@' . $this->perfil()->username;

        $this->assertFalse($this->temAnuncios($perfil));

        $this->ligar(true, ['perfil_publico' => true]);

        $this->assertTrue($this->temAnuncios($perfil));
        $this->assertFalse($this->temAnuncios('/login'), 'Ligar o perfil público não pode ligar a conta.');
    }

    public function test_the_error_pages_have_no_ads_by_default()
    {
        $this->assertFalse($this->temAnuncios('/vagas/nao-existe-de-certeza'));
    }

    /** O 419 rebenta antes de o idioma ser escolhido, e continua a ser uma página de erro. */
    public function test_the_expired_page_has_no_ads_either()
    {
        $this->app['env'] = 'local';

        $this->post('/login', ['email' => 'a@b.ao', 'password' => 'x', '_token' => 'velho'])
            ->assertStatus(419)
            ->assertDontSee(self::SCRIPT, false);
    }

    // ------------------------------------------- os blocos manuais da vaga

    private function blocosDaVaga(): int
    {
        return substr_count($this->get('/vagas/' . $this->vaga()->slug)->getContent(), '<ins class="adsbygoogle"');
    }

    public function test_the_two_ad_blocks_inside_a_job_follow_its_zone()
    {
        $this->assertSame(2, $this->blocosDaVaga(), 'Por omissão a vaga mostra os dois blocos.');

        $this->ligar(true, ['vaga_detalhe' => false]);

        $this->assertSame(0, $this->blocosDaVaga());
    }

    public function test_the_two_ad_blocks_inside_a_job_follow_the_master_switch()
    {
        $this->ligar(false, ['vaga_detalhe' => true]);

        $this->assertSame(0, $this->blocosDaVaga());
    }

    /** O ID do editor vem de um sítio só. */
    public function test_the_publisher_id_comes_from_the_configuration_everywhere()
    {
        config(['services.adsense.client' => 'ca-pub-0000000000000001']);

        $html = $this->get('/vagas/' . $this->vaga()->slug)->getContent();

        $this->assertStringContainsString('client=ca-pub-0000000000000001', $html);
        $this->assertStringContainsString('data-ad-client="ca-pub-0000000000000001"', $html);
        $this->assertStringNotContainsString('ca-pub-2118765549976668', $html);
    }

    // ------------------------------------------------------ o que não pode correr mal

    /**
     * Isto corre em todas as páginas, e o alojamento só dá 30 ligações à base de
     * dados: depois do primeiro pedido não há consultas às definições.
     */
    public function test_the_settings_are_read_from_the_cache_and_not_from_the_database_per_request()
    {
        $this->ligar(true, ['sobre' => false]);

        $this->get('/sobre');   // aquece a cache

        $consultas = [];
        DB::listen(function ($q) use (&$consultas) {
            if (str_contains($q->sql, 'settings')) {
                $consultas[] = $q->sql;
            }
        });

        $this->get('/sobre');
        $this->get('/');
        $this->get('/vagas');

        $this->assertSame([], $consultas, 'Houve consultas às definições: ' . implode(' | ', $consultas));
    }

    /**
     * Entre o `git pull` e o `artisan migrate` a tabela ainda não existe. O site
     * não pode cair por causa disso: usa os valores por omissão.
     */
    public function test_the_site_survives_a_missing_settings_table()
    {
        Schema::drop('settings');
        Cache::flush();

        $this->get('/sobre')->assertOk()->assertSee(self::SCRIPT, false);
        $this->get('/login')->assertOk()->assertDontSee(self::SCRIPT, false);
    }

    /** E assim que a tabela existir, lê-se: a falha não ficou em cache. */
    public function test_a_failed_read_is_not_cached()
    {
        Schema::drop('settings');
        Cache::flush();
        $this->get('/sobre')->assertOk();

        Schema::create('settings', function ($tabela) {
            $tabela->id();
            $tabela->string('key', 100)->unique();
            $tabela->longText('value')->nullable();
            $tabela->timestamps();
        });
        $this->app->forgetInstance('anuncios.configuracao');
        Setting::create(['key' => 'anuncios', 'value' => ['ligados' => true, 'zonas' => ['sobre' => false]]]);

        $this->assertFalse($this->temAnuncios('/sobre'));
    }

    /** Uma zona que não existe, ou uma página sem zona, fica sem anúncios. */
    public function test_unknown_or_missing_zones_have_no_ads()
    {
        $this->assertFalse(Anuncios::activo('nao-existe'));
        $this->assertFalse(Anuncios::activo(null));
        $this->assertFalse(Anuncios::activo(''));
    }

    /** Uma zona acrescentada depois de o administrador ter gravado começa no seu valor por omissão. */
    public function test_a_zone_added_after_the_admin_saved_starts_at_its_default()
    {
        Setting::create(['key' => 'anuncios', 'value' => ['ligados' => true, 'zonas' => ['sobre' => false]]]);

        $this->assertFalse(Anuncios::activo('sobre'));
        $this->assertTrue(Anuncios::activo('inicio'));
        $this->assertFalse(Anuncios::activo('perfil_publico'));
    }

    // ------------------------------------------------ o guarda das páginas novas

    /**
     * Uma página nova que se esqueça de declarar a zona fica sem anúncios, sem
     * que ninguém dê por isso. Este teste obriga a escolher.
     */
    public function test_every_page_that_uses_the_layout_declares_a_valid_ad_zone()
    {
        $sem = [];
        $invalidas = [];

        foreach (File::allFiles(resource_path('views')) as $ficheiro) {
            $conteudo = $ficheiro->getContents();

            if (!str_contains($conteudo, "@extends('templates.app')")) {
                continue;
            }

            if (!preg_match("/@section\('anuncios',\s*'([a-z_]+)'\)/", $conteudo, $m)) {
                $sem[] = $ficheiro->getRelativePathname();
            } elseif (!array_key_exists($m[1], Anuncios::ZONAS)) {
                $invalidas[] = $ficheiro->getRelativePathname() . " ({$m[1]})";
            }
        }

        $this->assertSame([], $sem, 'Páginas sem @section(\'anuncios\', …): ' . implode(', ', $sem));
        $this->assertSame([], $invalidas, 'Páginas com uma zona que não existe: ' . implode(', ', $invalidas));
    }

    // ------------------------------------------------------------- o painel

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true])->fresh();
    }

    public function test_the_admin_sees_the_page_in_the_panel()
    {
        $this->actingAs($this->admin())
            ->get('/admin/anuncios-adsense')
            ->assertOk()
            ->assertSee('Anúncios (AdSense)')
            ->assertSee('Mostrar anúncios do AdSense')
            ->assertSee('Perfil público dos utilizadores');
    }

    public function test_a_non_admin_cannot_open_it()
    {
        $this->actingAs(User::factory()->create()->fresh())
            ->get('/admin/anuncios-adsense')
            ->assertForbidden();
    }

    public function test_the_form_starts_with_what_is_saved()
    {
        $this->ligar(true, ['sobre' => false]);

        $this->actingAs($this->admin());

        Livewire::test(AnunciosAdsense::class)
            ->assertFormSet(['ligados' => true, 'zonas.sobre' => false, 'zonas.inicio' => true, 'zonas.perfil_publico' => false]);
    }

    /** O que o administrador grava vê-se no pedido seguinte, sem esperar que a cache expire. */
    public function test_saving_in_the_panel_changes_the_site_immediately()
    {
        // Aquece a cache com os valores por omissão.
        $this->assertTrue($this->temAnuncios('/sobre'));
        $this->assertFalse($this->temAnuncios('/@' . $this->perfil()->username));

        $this->actingAs($this->admin());

        Livewire::test(AnunciosAdsense::class)
            ->fillForm([
                'ligados' => true,
                'zonas.sobre' => false,
                'zonas.perfil_publico' => true,
            ])
            ->call('submit')
            ->assertHasNoFormErrors();

        $this->assertFalse($this->temAnuncios('/sobre'));
        $this->assertTrue($this->temAnuncios('/@ana.silva'));
    }

    public function test_the_master_switch_in_the_panel_turns_the_whole_site_off()
    {
        $this->assertTrue($this->temAnuncios('/'));

        $this->actingAs($this->admin());

        Livewire::test(AnunciosAdsense::class)
            ->fillForm(['ligados' => false])
            ->call('submit');

        $this->assertFalse($this->temAnuncios('/'));
        $this->assertFalse($this->temAnuncios('/vagas'));
        $this->assertFalse(Anuncios::configuracao()['ligados']);
    }

    /** Gravar duas vezes actualiza a mesma linha, não acrescenta outra. */
    public function test_saving_twice_keeps_a_single_row()
    {
        $this->ligar(true, ['sobre' => false]);
        $this->ligar(false, ['sobre' => true]);

        $this->assertSame(1, Setting::where('key', 'anuncios')->count());
    }
}
