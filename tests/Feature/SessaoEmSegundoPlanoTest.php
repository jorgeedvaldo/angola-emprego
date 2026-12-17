<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * O "página expirada" ao entrar e sair, que apareceu com o online/offline.
 *
 * Um pedido em segundo plano — o aviso de presença, o painel que se actualiza
 * sozinho — lê a sessão no início e grava-a no fim. Se nesse intervalo o
 * utilizador sair ou entrar noutro separador, o pedido lento desfazia-lhe o
 * logout ou o login. Aqui guarda-se a correcção, e o resto do que tornava esses
 * erros tão feios: o diálogo em inglês, o 419 sem saída, o 405 ao recarregar.
 */
class SessaoEmSegundoPlanoTest extends TestCase
{
    use RefreshDatabase;

    private string $sessoes;

    protected function setUp(): void
    {
        parent::setUp();

        // Sessões em ficheiros, como em produção: é nelas que a corrida acontece.
        $this->sessoes = sys_get_temp_dir() . '/sessoes-teste-' . bin2hex(random_bytes(4));
        mkdir($this->sessoes, 0775, true);

        config(['session.driver' => 'file', 'session.files' => $this->sessoes]);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sessoes);

        parent::tearDown();
    }

    /** O que o Laravel faria ao iniciar sessão: um ficheiro com o utilizador lá dentro. */
    private function sessaoDe(User $utilizador): string
    {
        $id = Str::random(40);

        app('session')->driver()->getHandler()->write(
            $id,
            serialize([Auth::guard('web')->getName() => $utilizador->id, '_token' => 'token-da-pagina'])
        );

        return $id;
    }

    private function ficheiros(): array
    {
        return array_map('basename', glob($this->sessoes . '/*') ?: []);
    }

    private function cookieDeSessao($resposta)
    {
        foreach ($resposta->headers->getCookies() as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                return $cookie;
            }
        }

        return null;
    }

    // ------------------------------------------- o pedido lento não ressuscita

    /**
     * O caso do erro. O pedido começa com a sessão do utilizador; a meio, outro
     * pedido (o logout noutro separador) apaga-a; o lento chega ao fim. Antes,
     * gravava a sessão de volta, com o utilizador autenticado, e devolvia o
     * cookie com o id antigo.
     */
    public function test_a_slow_request_does_not_resurrect_a_session_that_ended_meanwhile()
    {
        Route::middleware('web')->get('/_t/lento', function (Request $request) {
            // "outro separador" faz logout enquanto este pedido está a meio
            app('session')->driver()->getHandler()->destroy($request->session()->getId());

            return 'fim';
        });

        $id = $this->sessaoDe(User::factory()->create());

        $resposta = $this->withCookie(config('session.cookie'), $id)->get('/_t/lento')->assertOk();

        $this->assertSame([], $this->ficheiros(), 'O pedido lento recriou a sessão que tinha acabado.');
        $this->assertNull($this->cookieDeSessao($resposta), 'O pedido lento devolveu o cookie da sessão antiga.');
    }

    /** O controlo: o mesmo pedido, sem ninguém a apagar a sessão, tem de continuar a funcionar. */
    public function test_a_normal_request_keeps_its_session_and_renews_the_cookie()
    {
        Route::middleware('web')->get('/_t/normal', fn () => 'fim');

        $id = $this->sessaoDe(User::factory()->create());

        $resposta = $this->withCookie(config('session.cookie'), $id)->get('/_t/normal')->assertOk();

        $this->assertSame([$id], $this->ficheiros());
        $this->assertNotNull($this->cookieDeSessao($resposta));
    }

    public function test_a_new_visitor_still_gets_a_session()
    {
        Route::middleware('web')->get('/_t/normal', fn () => 'fim');

        $resposta = $this->get('/_t/normal')->assertOk();

        $this->assertCount(1, $this->ficheiros());
        $this->assertNotNull($this->cookieDeSessao($resposta));
    }

    /** Sair muda o id da sessão — e isso tem de continuar a funcionar: a correcção só trava o que não mudou de id. */
    public function test_logging_out_still_replaces_the_session()
    {
        $id = $this->sessaoDe(User::factory()->create());

        $resposta = $this->withCookie(config('session.cookie'), $id)->post('/logout')->assertRedirect('/');

        $depois = $this->ficheiros();

        $this->assertCount(1, $depois);
        $this->assertNotSame([$id], $depois, 'A sessão antiga devia ter sido destruída.');
        $this->assertNotNull($this->cookieDeSessao($resposta));
    }

    // ------------------------------------------------- sair com um token velho

    /**
     * Com o CSRF a sério. Os testes desligam-no por omissão (só enquanto o
     * ambiente for "testing"), por isso muda-se o ambiente para este pedido.
     */
    private function comCsrfLigado(): void
    {
        $this->app['env'] = 'local';
    }

    /**
     * Quem carrega em "Sair" quer sair. Com o token da página já velho, o pedido
     * dava "419 página expirada" e a pessoa ficava com sessão iniciada.
     */
    public function test_logging_out_with_a_stale_token_logs_out_anyway()
    {
        $this->comCsrfLigado();
        $id = $this->sessaoDe(User::factory()->create());

        $this->withCookie(config('session.cookie'), $id)
            ->post('/logout', ['_token' => 'token-que-ja-nao-bate'])
            ->assertRedirect('/');

        $this->assertNotContains($id, $this->ficheiros(), 'A sessão antiga devia ter sido destruída.');
    }

    public function test_the_admin_panel_logout_with_a_stale_token_logs_out_anyway()
    {
        $this->comCsrfLigado();
        $id = $this->sessaoDe(User::factory()->create(['is_admin' => true]));

        $this->withCookie(config('session.cookie'), $id)
            ->post('/filament/logout', ['_token' => 'token-que-ja-nao-bate'])
            ->assertRedirect(url(config('filament.path')));

        $this->assertNotContains($id, $this->ficheiros());
    }

    /** Só o logout é perdoado: o resto continua a pedir o token. */
    public function test_a_stale_token_on_any_other_form_is_still_refused_with_a_clear_page()
    {
        $this->comCsrfLigado();

        $this->post('/login', ['email' => 'a@b.ao', 'password' => 'x', '_token' => 'velho'])
            ->assertStatus(419)
            ->assertSee('A sessão expirou');
    }

    public function test_the_expired_page_works_in_english_too()
    {
        $this->comCsrfLigado();
        $this->withSession(['locale' => 'en']);

        $this->post('/login', ['email' => 'a@b.ao', 'password' => 'x', '_token' => 'velho'])
            ->assertStatus(419)
            ->assertSee('Your session has expired');
    }

    // ---------------------------------------- recarregar depois do "expirada"

    /**
     * Depois de um 419 no logout o navegador fica no endereço do logout, e um
     * recarregamento é um GET. Era o "405 — The GET method is not supported".
     */
    public function test_reloading_the_logout_address_no_longer_gives_a_405()
    {
        $this->get('/logout')->assertRedirect('/');
        $this->get('/filament/logout')->assertRedirect(url(config('filament.path')));
    }

    // ------------------------------------------------------------- o painel

    private function painel()
    {
        $admin = User::factory()->create(['is_admin' => true])->fresh();

        return $this->actingAs($admin)->get('/admin')->assertOk();
    }

    /** Em vez do confirm() do Livewire, em inglês, uma vez por widget. */
    public function test_the_panel_replaces_the_english_expired_dialog()
    {
        $this->painel()
            ->assertSee('Livewire.onPageExpired', false)
            ->assertSee('painel-sessao-expirada-em', false);
    }

    /**
     * Cada widget que se actualiza sozinho é um pedido com a sessão do admin, de
     * 5 em 5 segundos por omissão. Eram quatro: dois por minuto cada vez que
     * havia algo a dizer, e um deles estava vazio.
     */
    public function test_the_panel_no_longer_polls_every_five_seconds()
    {
        $this->painel()
            ->assertDontSee('wire:poll.5s', false)
            ->assertSee('wire:poll.10s', false)    // os dois de "online agora"
            ->assertSee('wire:poll.60s', false);   // os totais
    }
}
