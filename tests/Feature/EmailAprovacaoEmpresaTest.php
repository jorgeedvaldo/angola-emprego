<?php

namespace Tests\Feature;

use App\Filament\Resources\CompanyResource\Pages\EditCompany;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * O email que a empresa recebe quando o administrador a aprova.
 *
 * O que se guarda com mais cuidado é *quando não enviar*: gravar outra vez uma
 * empresa já aprovada, ou editar-lhe os dados, não pode voltar a escrever-lhe.
 * E um email que falha nunca pode desfazer nem impedir a aprovação.
 */
class EmailAprovacaoEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://maileroo.test/api/v2/emails';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.maileroo.api_key' => 'chave-de-teste',
            'services.maileroo.endpoint' => self::ENDPOINT,
            'services.maileroo.from_address' => 'no-reply@angolaemprego.com',
            'services.maileroo.from_name' => 'Angola Emprego',
        ]);

        Http::fake([self::ENDPOINT => Http::response(['success' => true])]);
    }

    /** O primeiro stub registado é o que responde, por isso o do setUp tem de ser descartado antes. */
    private function responderCom($resposta): void
    {
        Http::clearResolvedInstances();
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);

        Http::fake([self::ENDPOINT => $resposta]);
    }

    private function empresa(string $estado = 'pending', array $extra = []): Company
    {
        $conta = User::factory()->company()->create([
            'name' => 'Marta Gomes',
            'email' => 'marta@conta.ao',
        ]);

        return Company::factory()->create(array_merge([
            'user_id' => $conta->id,
            'name' => 'Sonangol Distribuidora',
            'slug' => 'sonangol-distribuidora',
            // O email público de contacto, diferente do da conta, de propósito.
            'email' => 'contacto@empresa.ao',
            'approval_status' => $estado,
            'approved_at' => $estado === 'approved' ? now() : null,
        ], $extra));
    }

    private function enviados(): int
    {
        return Http::recorded(fn (Request $pedido) => $pedido->url() === self::ENDPOINT)->count();
    }

    // ------------------------------------------------------------- o envio

    public function test_approving_a_company_sends_it_the_email()
    {
        $empresa = $this->empresa('pending');

        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame(1, $this->enviados());

        Http::assertSent(function (Request $pedido) {
            return $pedido->url() === self::ENDPOINT
                && $pedido['subject'] === 'A sua empresa foi aprovada'
                && $pedido['tags']['type'] === 'company-approved'
                && str_contains($pedido['html'], 'Sonangol Distribuidora')
                && str_contains($pedido['html'], 'Marta Gomes')
                && str_contains($pedido['html'], route('company.dashboard'))
                && str_contains($pedido['plain'], route('company.dashboard'));
        });

        $this->assertSame('enviado', $empresa->resultadoDoEmailDeAprovacao);
    }

    /** O da conta, que já recebeu a confirmação — e não o de contacto público, que pode ser uma caixa que ninguém lê. */
    public function test_it_goes_to_the_account_email_and_not_the_public_contact_email()
    {
        $this->empresa('pending')->update(['approval_status' => 'approved']);

        Http::assertSent(fn (Request $pedido) => $pedido['to'][0]['address'] === 'marta@conta.ao'
            && $pedido['to'][0]['display_name'] === 'Marta Gomes');

        Http::assertNotSent(fn (Request $pedido) => str_contains(json_encode($pedido->data()), 'contacto@empresa.ao'));
    }

    public function test_a_company_that_was_rejected_gets_the_email_when_it_is_approved_later()
    {
        $empresa = $this->empresa('rejected');

        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame(1, $this->enviados());
    }

    // ----------------------------------------------------- quando NÃO enviar

    /** O erro clássico: um email por cada gravação. */
    public function test_saving_an_already_approved_company_again_sends_nothing()
    {
        $empresa = $this->empresa('pending');
        $empresa->update(['approval_status' => 'approved']);
        $this->assertSame(1, $this->enviados());

        $empresa->update(['name' => 'Outro nome']);
        $empresa->update(['approval_status' => 'approved']);    // o mesmo estado, outra vez
        $empresa->update(['location' => 'Benguela', 'max_attachments' => 3]);

        $this->assertSame(1, $this->enviados(), 'Voltou a enviar numa gravação que não era uma aprovação.');
    }

    public function test_editing_a_pending_company_sends_nothing()
    {
        $this->empresa('pending')->update(['name' => 'Novo nome', 'description' => 'Texto']);

        $this->assertSame(0, $this->enviados());
    }

    public function test_rejecting_a_company_sends_nothing()
    {
        $this->empresa('pending')->update(['approval_status' => 'rejected', 'approval_notes' => 'Faltam dados.']);

        $this->assertSame(0, $this->enviados());
    }

    /** Uma empresa que já nasce aprovada (criada pelo administrador, ou os testes) não é uma aprovação. */
    public function test_creating_a_company_already_approved_sends_nothing()
    {
        $this->empresa('approved');

        $this->assertSame(0, $this->enviados());
    }

    /** Aprovada, desaprovada e aprovada outra vez: duas aprovações, dois emails. */
    public function test_approving_again_after_a_reversal_does_send_again()
    {
        $empresa = $this->empresa('pending');

        $empresa->update(['approval_status' => 'approved']);
        $empresa->update(['approval_status' => 'pending']);
        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame(2, $this->enviados());
    }

    // ------------------------------------------- o email falha, a aprovação não

    /** Um email que falha não desfaz nem impede a aprovação. */
    public function test_a_provider_error_does_not_block_the_approval()
    {
        $this->responderCom(Http::response(['success' => false, 'message' => 'Quota'], 500));

        $empresa = $this->empresa('pending');
        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame('approved', $empresa->fresh()->approval_status);
        $this->assertNotNull($empresa->fresh()->approved_at);
        $this->assertSame('falhou', $empresa->resultadoDoEmailDeAprovacao);
    }

    public function test_an_unreachable_provider_does_not_block_the_approval()
    {
        $this->responderCom(fn () => throw new ConnectionException('Sem rede'));

        $empresa = $this->empresa('pending');
        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame('approved', $empresa->fresh()->approval_status);
        $this->assertSame('falhou', $empresa->resultadoDoEmailDeAprovacao);
    }

    public function test_a_provider_that_says_success_false_counts_as_a_failure()
    {
        $this->responderCom(Http::response(['success' => false], 200));

        $empresa = $this->empresa('pending');
        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame('falhou', $empresa->resultadoDoEmailDeAprovacao);
    }

    /** Sem chave configurada nem se tenta; a aprovação passa na mesma. */
    public function test_without_a_provider_key_nothing_is_sent_and_the_approval_still_goes_through()
    {
        config(['services.maileroo.api_key' => null]);

        $empresa = $this->empresa('pending');
        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame(0, $this->enviados());
        $this->assertSame('approved', $empresa->fresh()->approval_status);
        $this->assertSame('falhou', $empresa->resultadoDoEmailDeAprovacao);
    }

    public function test_a_company_without_an_account_does_not_crash()
    {
        $empresa = $this->empresa('pending');
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        \DB::table('companies')->where('id', $empresa->id)->update(['user_id' => 999999]);
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        $empresa = Company::find($empresa->id);
        $empresa->update(['approval_status' => 'approved']);

        $this->assertSame('approved', $empresa->fresh()->approval_status);
        $this->assertSame('falhou', $empresa->resultadoDoEmailDeAprovacao);
    }

    /** A propriedade auxiliar não pode ir parar à base de dados como se fosse uma coluna. */
    public function test_the_result_flag_is_never_written_to_the_database()
    {
        $empresa = $this->empresa('pending');
        $empresa->update(['approval_status' => 'approved']);
        $empresa->update(['name' => 'Gravar outra vez sem erro de coluna']);

        $this->assertArrayNotHasKey('resultadoDoEmailDeAprovacao', $empresa->fresh()->getAttributes());
    }

    // ------------------------------------------------------------ o conteúdo

    /** Sem o email confirmado a página ainda não é pública: não se oferece uma ligação que daria 404. */
    public function test_an_unverified_account_is_told_to_confirm_its_email_and_gets_no_public_link()
    {
        $empresa = $this->empresa('pending');
        $empresa->user->forceFill(['email_verified_at' => null])->save();

        $empresa->update(['approval_status' => 'approved']);

        Http::assertSent(function (Request $pedido) {
            return str_contains($pedido['html'], 'Falta só confirmar o seu email')
                && !str_contains($pedido['html'], '/company/sonangol-distribuidora')
                && str_contains($pedido['plain'], 'Falta só confirmar o seu email');
        });
    }

    public function test_a_verified_account_gets_the_link_to_its_public_page()
    {
        $this->empresa('pending')->update(['approval_status' => 'approved']);

        Http::assertSent(function (Request $pedido) {
            return str_contains($pedido['html'], url('/company/sonangol-distribuidora'))
                && str_contains($pedido['plain'], url('/company/sonangol-distribuidora'))
                && !str_contains($pedido['html'], 'Falta só confirmar');
        });
    }

    public function test_the_email_exists_in_english_too()
    {
        app()->setLocale('en');

        $this->empresa('pending')->update(['approval_status' => 'approved']);

        Http::assertSent(fn (Request $pedido) => $pedido['subject'] === 'Your company has been approved'
            && str_contains($pedido['html'], 'You can now post jobs'));
    }

    // ------------------------------------------------------------- o painel

    private function editarNoPainel(Company $empresa)
    {
        $this->actingAs(User::factory()->create(['is_admin' => true])->fresh());

        return Livewire::test(EditCompany::class, ['record' => $empresa->id]);
    }

    private function avisos(): array
    {
        return array_map(fn ($aviso) => $aviso['title'], session()->get('filament.notifications', []));
    }

    /** A ideia toda: aprovar no painel e a empresa fica avisada, e o administrador sabe-o. */
    public function test_approving_in_the_panel_emails_the_company_and_tells_the_admin()
    {
        $empresa = $this->empresa('pending');

        $this->editarNoPainel($empresa)
            ->fillForm(['approval_status' => 'approved'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('approved', $empresa->fresh()->approval_status);
        $this->assertSame(1, $this->enviados());
        $this->assertContains('Empresa aprovada e avisada', $this->avisos());
    }

    /** O aviso do painel diz para onde foi, para o administrador confirmar. */
    public function test_the_panel_notice_names_the_address_it_went_to()
    {
        $this->editarNoPainel($this->empresa('pending'))
            ->fillForm(['approval_status' => 'approved'])
            ->call('save');

        $corpo = collect(session()->get('filament.notifications', []))->pluck('body')->implode(' ');

        $this->assertStringContainsString('marta@conta.ao', $corpo);
    }

    /** Se o email não sair, o administrador fica a saber — senão a empresa esperava sem que ninguém desse por isso. */
    public function test_when_the_email_fails_the_panel_warns_the_admin_but_the_approval_stands()
    {
        $this->responderCom(Http::response([], 500));
        $empresa = $this->empresa('pending');

        $this->editarNoPainel($empresa)
            ->fillForm(['approval_status' => 'approved'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('approved', $empresa->fresh()->approval_status);
        $this->assertContains('Empresa aprovada, mas o email não foi enviado', $this->avisos());
        $this->assertNotContains('Empresa aprovada e avisada', $this->avisos());
    }

    /** Editar uma empresa já aprovada pelo painel não diz nada sobre emails. */
    public function test_editing_an_approved_company_in_the_panel_says_nothing_about_email()
    {
        $empresa = $this->empresa('approved');

        $this->editarNoPainel($empresa)
            ->fillForm(['name' => 'Nome editado pelo painel'])
            ->call('save');

        $this->assertSame(0, $this->enviados());
        $this->assertNotContains('Empresa aprovada e avisada', $this->avisos());
        $this->assertNotContains('Empresa aprovada, mas o email não foi enviado', $this->avisos());
    }
}
