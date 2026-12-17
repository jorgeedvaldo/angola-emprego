<?php

namespace Tests\Feature;

use App\Filament\Widgets\UtilizadoresOnlineLista;
use App\Filament\Widgets\UtilizadoresOnlineStats;
use App\Models\User;
use App\Services\PresencaOnline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quantos estão online, no painel de admin.
 *
 * O que estes testes guardam com mais cuidado é o custo: um aviso por minuto
 * de cada visitante não pode tocar na base de dados, que só dá 30 ligações.
 */
class PresencaOnlineTest extends TestCase
{
    use RefreshDatabase;

    private string $pasta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasta = sys_get_temp_dir() . '/presenca-teste-' . bin2hex(random_bytes(4));
        config(['presenca.pasta' => $this->pasta, 'presenca.janela' => 180]);
        $this->app->forgetInstance(PresencaOnline::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->pasta);

        parent::tearDown();
    }

    private function presenca(): PresencaOnline
    {
        return app(PresencaOnline::class);
    }

    /** O mesmo que a página faz: um POST, com a sessão que o browser já tiver. */
    private function avisar(array $sessao = [])
    {
        return $this->withSession($sessao)->postJson('/presenca');
    }

    private function sessaoDe(User $utilizador): array
    {
        return [Auth::guard('web')->getName() => $utilizador->id];
    }

    // ------------------------------------------------------------ o serviço

    public function test_it_counts_users_and_visitors_separately()
    {
        $this->presenca()->registar(7, 'sessao-a');
        $this->presenca()->registar(null, 'sessao-b');
        $this->presenca()->registar(null, 'sessao-c');

        $this->assertSame(
            ['total' => 3, 'utilizadores' => 1, 'visitantes' => 2],
            $this->presenca()->contar()
        );
    }

    /** O mesmo utilizador em dois separadores, ou no telemóvel e no computador, é uma pessoa. */
    public function test_one_user_on_two_devices_counts_once()
    {
        $this->presenca()->registar(7, 'telemovel');
        $this->presenca()->registar(7, 'computador');

        $this->assertSame(1, $this->presenca()->contar()['utilizadores']);
    }

    public function test_the_same_visitor_pinging_again_still_counts_once()
    {
        $this->presenca()->registar(null, 'sessao-a');
        $this->presenca()->registar(null, 'sessao-a');

        $this->assertSame(1, $this->presenca()->contar()['visitantes']);
    }

    /** Quem inicia sessão deixa de ser visitante; senão contava duas vezes durante a janela. */
    public function test_a_visitor_who_logs_in_stops_counting_as_a_visitor()
    {
        $this->presenca()->registar(null, 'sessao-a');
        $this->presenca()->registar(7, 'sessao-a');

        $this->assertSame(
            ['total' => 1, 'utilizadores' => 1, 'visitantes' => 0],
            $this->presenca()->contar()
        );
    }

    public function test_someone_who_stops_pinging_drops_off_after_the_window()
    {
        $this->presenca()->registar(7, 'a');
        $this->presenca()->registar(null, 'b');

        $this->travel(179)->seconds();
        $this->assertSame(2, $this->presenca()->contar()['total'], 'Ainda dentro da janela.');

        $this->travel(2)->seconds();
        $this->assertSame(0, $this->presenca()->contar()['total'], 'Passou a janela de 180 s.');
    }

    public function test_pinging_again_keeps_someone_online()
    {
        $this->presenca()->registar(7, 'a');

        $this->travel(150)->seconds();
        $this->presenca()->registar(7, 'a');

        $this->travel(150)->seconds();
        $this->assertSame(1, $this->presenca()->contar()['utilizadores']);
    }

    public function test_the_users_come_back_most_recent_first()
    {
        $this->presenca()->registar(1, 'a');
        $this->travel(10)->seconds();
        $this->presenca()->registar(2, 'b');
        $this->travel(10)->seconds();
        $this->presenca()->registar(3, 'c');

        $this->assertSame([3, 2, 1], array_keys($this->presenca()->utilizadores()));
    }

    public function test_old_records_are_cleaned_up_and_recent_ones_are_not()
    {
        $this->presenca()->registar(7, 'a');
        $this->travel(10)->minutes();
        $this->presenca()->registar(8, 'b');

        // Cinco janelas = 15 minutos: o primeiro tem 10, ainda fica.
        $this->assertSame(0, $this->presenca()->limpar());

        $this->travel(6)->minutes();
        $this->assertSame(1, $this->presenca()->limpar(), 'O de há 16 minutos sai.');
        $this->assertCount(1, glob($this->pasta . '/u-*'));
    }

    public function test_an_empty_or_missing_folder_counts_zero()
    {
        $this->assertSame(
            ['total' => 0, 'utilizadores' => 0, 'visitantes' => 0],
            $this->presenca()->contar()
        );
    }

    /** O nome do ficheiro nunca leva o id da sessão em claro. */
    public function test_the_session_id_is_never_written_to_disk_in_clear()
    {
        $this->presenca()->registar(null, 'ID-DE-SESSAO-SECRETO');

        foreach (glob($this->pasta . '/*') as $ficheiro) {
            $this->assertStringNotContainsString('SECRETO', $ficheiro);
        }
    }

    // ------------------------------------------------------------ o endpoint

    public function test_a_page_that_pings_is_counted_as_a_visitor()
    {
        $this->avisar()->assertNoContent();

        $this->assertSame(1, $this->presenca()->contar()['visitantes']);
    }

    /**
     * O Laravel muda o id da sessão ao iniciar sessão. O visitante de antes e o
     * utilizador de depois são a mesma pessoa, e só o identificador do browser
     * o diz — sem ele, cada login deixava um visitante fantasma durante a janela.
     */
    public function test_logging_in_does_not_leave_a_ghost_visitor_behind()
    {
        $utilizador = User::factory()->create();
        $browser = str_repeat('ab12', 8);

        $this->withSession([])->postJson('/presenca', ['v' => $browser])->assertNoContent();
        $this->assertSame(1, $this->presenca()->contar()['visitantes']);

        // Depois do login: sessão nova (outro id), mesmo browser.
        $this->flushSession();
        $this->withSession($this->sessaoDe($utilizador))->postJson('/presenca', ['v' => $browser])->assertNoContent();

        $this->assertSame(
            ['total' => 1, 'utilizadores' => 1, 'visitantes' => 0],
            $this->presenca()->contar()
        );
    }

    /** Vem do cliente: com a forma errada, ignora-se e usa-se a sessão. */
    public function test_a_malformed_browser_id_is_ignored()
    {
        foreach (['../../etc/passwd', 'x', str_repeat('z', 40), '<script>'] as $lixo) {
            $this->postJson('/presenca', ['v' => $lixo])->assertNoContent();
        }

        foreach (glob($this->pasta . '/*') as $ficheiro) {
            $this->assertMatchesRegularExpression('#/(u-\d+|v-[a-f0-9]{40})$#', $ficheiro);
        }
    }

    public function test_a_logged_in_page_is_counted_as_a_user()
    {
        $utilizador = User::factory()->create();

        $this->avisar($this->sessaoDe($utilizador))->assertNoContent();

        $this->assertSame([$utilizador->id], array_keys($this->presenca()->utilizadores()));
        $this->assertSame(0, $this->presenca()->contar()['visitantes']);
    }

    /**
     * O ponto central: um aviso por minuto de cada pessoa não pode custar uma
     * única consulta, nem para visitantes nem para utilizadores com sessão.
     */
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

    public function test_a_ping_needs_no_csrf_token()
    {
        // O TestCase desliga a verificação de CSRF por omissão? Não: este
        // pedido tem de passar mesmo assim, porque a página pode estar aberta
        // há mais tempo do que o token.
        $this->postJson('/presenca')->assertNoContent();
    }

    public function test_only_post_is_accepted()
    {
        $this->assertContains($this->get('/presenca')->getStatusCode(), [404, 405]);
    }

    public function test_the_layout_includes_the_ping_script_with_its_url_and_interval()
    {
        config(['presenca.intervalo' => 45]);

        $this->get('/sobre')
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

    public function test_the_stats_widget_shows_the_counts()
    {
        $this->presenca()->registar(11, 'a');
        $this->presenca()->registar(12, 'b');
        $this->presenca()->registar(null, 'c');

        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineStats::class)
            ->assertSee('Online agora')
            ->assertSee('Com conta')
            ->assertSee('Visitantes')
            ->assertSeeInOrder(['Online agora', '3', 'Com conta', '2', 'Visitantes', '1']);
    }

    public function test_the_list_widget_names_who_is_online_and_only_them()
    {
        $ana = User::factory()->create(['name' => 'Ana Online']);
        $rui = User::factory()->create(['name' => 'Rui Offline']);
        $eva = User::factory()->company()->create(['name' => 'Eva Empresa']);

        $this->presenca()->registar($ana->id, 'a');
        $this->presenca()->registar($eva->id, 'b');

        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineLista::class)
            ->assertCanSeeTableRecords([$ana, $eva])
            ->assertCanNotSeeTableRecords([$rui])
            ->assertSee('Candidato')
            ->assertSee('Empresa');
    }

    /**
     * O tipo de conta e a hora vêm de funções por linha. O nome "Eva Silva" não
     * contém nenhuma das palavras que se procuram — com "Eva Empresa" o teste
     * passava mesmo com a coluna errada.
     */
    public function test_the_list_shows_each_rows_own_account_type_and_last_seen()
    {
        $empresa = User::factory()->company()->create(['name' => 'Eva Silva']);
        $candidata = User::factory()->create(['name' => 'Rita Lopes']);
        $administradora = User::factory()->create(['name' => 'Joana Admin', 'is_admin' => true]);

        $this->presenca()->registar($empresa->id, 'a');
        $this->travel(45)->seconds();
        $this->presenca()->registar($candidata->id, 'b');
        $this->presenca()->registar($administradora->id, 'c');

        $this->actingAs($administradora);

        $widget = Livewire::test(UtilizadoresOnlineLista::class);

        $widget->assertSeeInOrder(['Eva Silva', 'Empresa'])
            ->assertSeeInOrder(['Rita Lopes', 'Candidato'])
            ->assertSeeInOrder(['Joana Admin', 'Administrador']);

        // Cada linha com a sua hora: a da Eva tem 45 s, as outras acabaram de avisar.
        $deEva = \Carbon\Carbon::createFromTimestamp($this->presenca()->utilizadores()[$empresa->id])->diffForHumans();
        $deRita = \Carbon\Carbon::createFromTimestamp($this->presenca()->utilizadores()[$candidata->id])->diffForHumans();

        $this->assertNotSame($deEva, $deRita);
        $widget->assertSee($deEva)->assertSee($deRita)->assertDontSee('—');
    }

    public function test_the_list_widget_puts_the_most_recent_first()
    {
        $primeiro = User::factory()->create(['name' => 'Chegou Primeiro']);
        $ultimo = User::factory()->create(['name' => 'Chegou Agora']);

        $this->presenca()->registar($primeiro->id, 'a');
        $this->travel(30)->seconds();
        $this->presenca()->registar($ultimo->id, 'b');

        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineLista::class)
            ->assertSeeInOrder(['Chegou Agora', 'Chegou Primeiro']);
    }

    public function test_the_list_widget_says_so_when_nobody_is_online()
    {
        $this->actingAs($this->admin());

        Livewire::test(UtilizadoresOnlineLista::class)
            ->assertSee('Ninguém com sessão iniciada está online agora');
    }

    /** Os dois aparecem no painel, em cima de tudo o resto, e só para quem é admin. */
    public function test_both_widgets_show_up_on_the_admin_dashboard()
    {
        $this->presenca()->registar(null, 'a');

        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Online agora')
            ->assertSee('Utilizadores online agora');
    }

    public function test_a_non_admin_cannot_see_the_dashboard()
    {
        // ->fresh(): como em produção, o utilizador vem da base de dados, onde
        // is_admin é false. A factory devolve o objecto sem esse atributo.
        $this->actingAs(User::factory()->create()->fresh())->get('/admin')->assertForbidden();
    }
}
