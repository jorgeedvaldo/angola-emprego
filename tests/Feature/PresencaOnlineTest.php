<?php

namespace Tests\Feature;

use App\Filament\Widgets\UtilizadoresOnlineLista;
use App\Filament\Widgets\UtilizadoresOnlineStats;
use App\Models\User;
use App\Services\PresencaOnline;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quantos utilizadores cadastrados estão online, no painel de admin.
 *
 * Só se contam os cadastrados: quem não tem sessão iniciada não é registado em
 * lado nenhum, nem sequer avisa. E o custo continua a ser o que decidiu o
 * desenho — um aviso por minuto de cada utilizador não pode tocar na base de
 * dados, que só dá 30 ligações.
 */
class PresencaOnlineTest extends TestCase
{
    use RefreshDatabase;

    private string $pasta;

    private string $sessoes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasta = sys_get_temp_dir() . '/presenca-teste-' . bin2hex(random_bytes(4));
        $this->sessoes = sys_get_temp_dir() . '/sessoes-teste-' . bin2hex(random_bytes(4));
        mkdir($this->sessoes, 0775, true);

        // Sessões em ficheiros, como em produção: o aviso de presença lê o
        // utilizador do ficheiro da sessão, e com a sessão "array" dos testes
        // não havia ficheiro nenhum para ler.
        config([
            'presenca.pasta' => $this->pasta,
            'presenca.janela' => 180,
            'session.driver' => 'file',
            'session.files' => $this->sessoes,
        ]);
        $this->app->forgetInstance(PresencaOnline::class);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->pasta);
        File::deleteDirectory($this->sessoes);

        parent::tearDown();
    }

    private function presenca(): PresencaOnline
    {
        return app(PresencaOnline::class);
    }

    private function ficheiros(): array
    {
        return array_map('basename', glob($this->pasta . '/*') ?: []);
    }

    /** Cria o ficheiro de uma sessão e devolve o seu id — o que o Laravel faria ao iniciar sessão. */
    private function criarSessao(array $dados = []): string
    {
        $id = \Illuminate\Support\Str::random(40);

        app('session')->driver()->getHandler()->write($id, serialize($dados + ['_token' => 'x']));

        return $id;
    }

    private function sessaoDe(User $utilizador): string
    {
        return $this->criarSessao([Auth::guard('web')->getName() => $utilizador->id]);
    }

    /**
     * O que a página faz: um POST com o cookie da sessão que o browser tiver.
     * O cookie vai cifrado, como no browser — a rota tem o EncryptCookies para o
     * poder ler, e deitaria fora um cookie em claro como se fosse adulterado.
     */
    private function avisar(?string $sessao = null)
    {
        if ($sessao !== null) {
            // withCredentials(): sem isto o postJson() não envia cookie nenhum,
            // e o aviso chegava sempre como o de um visitante. O fetch() da
            // página usa credentials: 'same-origin', que é o mesmo.
            $this->withCredentials()->withCookie(config('session.cookie'), $sessao);
        }

        return $this->postJson(route('presenca'));
    }

    private function conteudoDasSessoes(): array
    {
        $estado = [];

        foreach (glob($this->sessoes . '/*') as $ficheiro) {
            $estado[basename($ficheiro)] = [md5_file($ficheiro), filemtime($ficheiro)];
        }

        return $estado;
    }

    // ------------------------------------------------------------ o serviço

    public function test_it_counts_each_registered_user_once()
    {
        $this->presenca()->registar(7);
        $this->presenca()->registar(8);

        $this->assertSame(2, $this->presenca()->contar());
    }

    /** O mesmo utilizador em dois separadores, ou no telemóvel e no computador, é uma pessoa. */
    public function test_one_user_pinging_from_two_places_counts_once()
    {
        $this->presenca()->registar(7);
        $this->presenca()->registar(7);

        $this->assertSame(1, $this->presenca()->contar());
    }

    public function test_someone_who_stops_pinging_drops_off_after_the_window()
    {
        $this->presenca()->registar(7);

        $this->travel(179)->seconds();
        $this->assertSame(1, $this->presenca()->contar(), 'Ainda dentro da janela.');

        $this->travel(2)->seconds();
        $this->assertSame(0, $this->presenca()->contar(), 'Passou a janela de 180 s.');
    }

    public function test_pinging_again_keeps_someone_online()
    {
        $this->presenca()->registar(7);

        $this->travel(150)->seconds();
        $this->presenca()->registar(7);

        $this->travel(150)->seconds();
        $this->assertSame(1, $this->presenca()->contar());
    }

    public function test_the_users_come_back_most_recent_first()
    {
        $this->presenca()->registar(1);
        $this->travel(10)->seconds();
        $this->presenca()->registar(2);
        $this->travel(10)->seconds();
        $this->presenca()->registar(3);

        $this->assertSame([3, 2, 1], array_keys($this->presenca()->utilizadores()));
    }

    public function test_old_records_are_cleaned_up_and_recent_ones_are_not()
    {
        $this->presenca()->registar(7);
        $this->travel(10)->minutes();
        $this->presenca()->registar(8);

        // Cinco janelas = 15 minutos: o primeiro tem 10, ainda fica.
        $this->assertSame(0, $this->presenca()->limpar());

        $this->travel(6)->minutes();
        $this->assertSame(1, $this->presenca()->limpar(), 'O de há 16 minutos sai.');
        $this->assertSame(['u-8'], $this->ficheiros());
    }

    public function test_an_empty_or_missing_folder_counts_zero()
    {
        $this->assertSame(0, $this->presenca()->contar());
    }

    /**
     * Antes de só contar cadastrados, os visitantes também eram registados em
     * ficheiros `v-…`. Num servidor que correu essa versão ainda lá estão: não
     * podem contar, e a limpeza tem de os levar.
     */
    public function test_leftover_visitor_files_from_the_old_version_are_not_counted_and_get_cleaned()
    {
        $this->presenca()->registar(7);
        touch($this->pasta . '/v-' . sha1('antigo'), now()->getTimestamp());

        $this->assertSame(1, $this->presenca()->contar(), 'Um ficheiro de visitante não conta.');

        $this->travel(16)->minutes();
        $this->presenca()->limpar();

        $this->assertSame([], $this->ficheiros());
    }

    // ------------------------------------------------------------ o endpoint

    public function test_a_logged_in_page_is_counted()
    {
        $utilizador = User::factory()->create();

        $this->avisar($this->sessaoDe($utilizador))->assertNoContent();

        $this->assertSame([$utilizador->id], array_keys($this->presenca()->utilizadores()));
    }

    /** O ponto do pedido: quem não tem conta não é contado, nem registado em lado nenhum. */
    public function test_a_ping_without_a_login_is_ignored_and_writes_nothing()
    {
        $this->avisar()->assertNoContent();
        $this->avisar($this->criarSessao())->assertNoContent();   // sessão de visitante, sem utilizador
        $this->avisar(str_repeat('z', 40))->assertNoContent();    // cookie para uma sessão que não existe
        $this->avisar('lixo')->assertNoContent();                 // cookie que nem tem a forma de uma sessão

        $this->assertSame(0, $this->presenca()->contar());
        $this->assertSame([], $this->ficheiros());
    }

    /**
     * O que este endpoint existe para garantir: um aviso não grava a sessão nem
     * devolve cookie. Um pedido que a grave desfaz o login ou o logout que o
     * utilizador faça noutro separador enquanto ele está a meio — foi o erro
     * "página expirada" que apareceu com a presença online.
     */
    public function test_a_ping_never_writes_the_session_or_sets_a_cookie()
    {
        $sessao = $this->sessaoDe(User::factory()->create());
        $antes = $this->conteudoDasSessoes();

        $this->travel(30)->seconds();   // para a data de modificação mostrar qualquer escrita

        $resposta = $this->avisar($sessao)->assertNoContent();

        $this->assertSame([], $resposta->headers->getCookies(), 'O aviso devolveu cookies.');
        $this->assertSame($antes, $this->conteudoDasSessoes(), 'O aviso alterou um ficheiro de sessão.');
    }

    /** E não cria sessões: um visitante sem cookie não deixa ficheiro nenhum. */
    public function test_a_ping_never_creates_a_session()
    {
        $this->avisar()->assertNoContent();

        $this->assertSame([], $this->conteudoDasSessoes());
    }

    /** Se a sessão já expirou, o utilizador deixa de contar — o aviso não a mantém viva. */
    public function test_an_expired_session_stops_counting()
    {
        $utilizador = User::factory()->create();
        $sessao = $this->sessaoDe($utilizador);

        $this->travel(config('session.lifetime') + 1)->minutes();

        $this->avisar($sessao)->assertNoContent();

        $this->assertSame(0, $this->presenca()->contar());
    }

    /** O aviso não faz uma única consulta, nem para visitantes nem para utilizadores. */
    public function test_a_ping_does_not_touch_the_database()
    {
        $utilizador = User::factory()->create();

        $consultas = [];
        DB::listen(function ($q) use (&$consultas) {
            $consultas[] = $q->sql;
        });

        $this->avisar()->assertNoContent();
        $this->avisar($this->sessaoDe($utilizador))->assertNoContent();

        $this->assertSame([], $consultas, 'Um aviso de presença fez consultas: ' . implode(' | ', $consultas));
    }

    /**
     * A razão de ser da rota estar em routes/api.php: nenhum middleware que
     * arranque a sessão, e o limitador por IP em vez do do grupo "api", que
     * identifica o utilizador (uma consulta por aviso).
     */
    public function test_the_ping_route_has_no_session_middleware_and_its_own_limiter()
    {
        $rota = app('router')->getRoutes()->getByName('presenca');
        $middleware = app('router')->gatherRouteMiddleware($rota);

        $this->assertNotContains(\Illuminate\Session\Middleware\StartSession::class, $middleware);
        $this->assertNotContains(\Illuminate\Routing\Middleware\ThrottleRequests::class . ':api', $middleware);
        $this->assertContains(\Illuminate\Routing\Middleware\ThrottleRequests::class . ':presenca', $middleware);
        $this->assertContains(\App\Http\Middleware\EncryptCookies::class, $middleware);
    }

    public function test_a_ping_needs_no_csrf_token()
    {
        // A página pode estar aberta há mais tempo do que o token.
        $this->postJson(route('presenca'))->assertNoContent();
    }

    public function test_only_post_is_accepted()
    {
        $this->assertContains($this->get(route('presenca'))->getStatusCode(), [404, 405]);
    }

    public function test_the_script_is_included_only_for_logged_in_users()
    {
        config(['presenca.intervalo' => 45]);

        $this->get('/sobre')
            ->assertOk()
            ->assertDontSee('assets/js/presenca.js', false);

        $this->actingAs(User::factory()->create())
            ->get('/sobre')
            ->assertOk()
            ->assertSee('assets/js/presenca.js', false)
            ->assertSee('data-url="' . route('presenca') . '"', false)
            ->assertSee('data-intervalo="45"', false);
    }

    // --------------------------------------------------------- o painel Filament

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_the_stats_widget_shows_only_registered_users()
    {
        $this->presenca()->registar(11);
        $this->presenca()->registar(12);
        $this->presenca()->registar(13);

        // Um visitante a avisar não muda nada.
        $this->avisar()->assertNoContent();

        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineStats::class)
            ->assertSeeInOrder(['Utilizadores online agora', '3'])
            ->assertDontSee('Visitantes')
            ->assertDontSee('Com conta');
    }

    public function test_the_list_widget_names_who_is_online_and_only_them()
    {
        $ana = User::factory()->create(['name' => 'Ana Online']);
        $rui = User::factory()->create(['name' => 'Rui Offline']);
        $eva = User::factory()->company()->create(['name' => 'Eva Silva']);

        $this->presenca()->registar($ana->id);
        $this->presenca()->registar($eva->id);

        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineLista::class)
            ->assertCanSeeTableRecords([$ana, $eva])
            ->assertCanNotSeeTableRecords([$rui]);
    }

    /**
     * O tipo de conta e a hora vêm de funções por linha, e o Filament só lhes
     * passa a linha se o parâmetro se chamar $record. O nome "Eva Silva" não
     * contém nenhuma das palavras que se procuram.
     */
    public function test_the_list_shows_each_rows_own_account_type_and_last_seen()
    {
        $empresa = User::factory()->company()->create(['name' => 'Eva Silva']);
        $candidata = User::factory()->create(['name' => 'Rita Lopes']);
        $administradora = User::factory()->create(['name' => 'Joana Admin', 'is_admin' => true]);

        $this->presenca()->registar($empresa->id);
        $this->travel(45)->seconds();
        $this->presenca()->registar($candidata->id);
        $this->presenca()->registar($administradora->id);

        $this->actingAs($administradora);

        $widget = Livewire::test(UtilizadoresOnlineLista::class);

        $widget->assertSeeInOrder(['Eva Silva', 'Empresa'])
            ->assertSeeInOrder(['Rita Lopes', 'Candidato'])
            ->assertSeeInOrder(['Joana Admin', 'Administrador']);

        $deEva = Carbon::createFromTimestamp($this->presenca()->utilizadores()[$empresa->id])->diffForHumans();
        $deRita = Carbon::createFromTimestamp($this->presenca()->utilizadores()[$candidata->id])->diffForHumans();

        $this->assertNotSame($deEva, $deRita);
        $widget->assertSee($deEva)->assertSee($deRita)->assertDontSee('—');
    }

    public function test_the_list_widget_puts_the_most_recent_first()
    {
        $primeiro = User::factory()->create(['name' => 'Chegou Primeiro']);
        $ultimo = User::factory()->create(['name' => 'Chegou Agora']);

        $this->presenca()->registar($primeiro->id);
        $this->travel(30)->seconds();
        $this->presenca()->registar($ultimo->id);

        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineLista::class)
            ->assertSeeInOrder(['Chegou Agora', 'Chegou Primeiro']);
    }

    public function test_the_list_widget_says_so_when_nobody_is_online()
    {
        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineLista::class)
            ->assertSee('Nenhum utilizador cadastrado está online agora');
    }

    public function test_both_widgets_show_up_on_the_admin_dashboard()
    {
        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Utilizadores online agora');
    }

    public function test_a_non_admin_cannot_see_the_dashboard()
    {
        // ->fresh(): como em produção, o utilizador vem da base de dados, onde
        // is_admin é false. A factory devolve o objecto sem esse atributo.
        $this->actingAs(User::factory()->create()->fresh())->get('/admin')->assertForbidden();
    }
}
