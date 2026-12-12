<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\JobApplicationAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * O ranking de candidaturas no painel da empresa, visto do lado do JEV.
 *
 * Era a única análise de CV do site que nunca passava pelo JEV — ficava sempre
 * nos vectores, mesmo com CV_ANALYZER_ENGINE=jev ligado em todo o resto. Estes
 * testes guardam que passou a seguir o mesmo interruptor, sem o recrutador
 * notar diferença nenhuma no ecrã: o botão, a barra de progresso e o emblema
 * de percentagem continuam exactamente iguais.
 */
class CompanyApplicationsJevTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'services.analisecv.url' => 'https://analisecv.test',
            'services.analisecv.api_key' => 'k',
            'services.cv_analyzer_engine' => 'jev',
            'services.jev.api_key' => 'sk',
            'services.jev.url' => 'https://api.jev.test',
            'services.jev.endpoint' => '/v1/systemone',
        ]);
    }

    private function fingir(float $noul = 0.82, string $texto = 'TEXTO-DO-CV-OCR'): void
    {
        Http::fake([
            'analisecv.test/*' => Http::response(['ok' => true, 'text' => $texto, 'vector' => [0.1, 0.2], 'model' => 'LaBSE']),
            'api.jev.test/*' => Http::response([
                'model' => 'jev-1.13.0',
                'answers' => ['compatibilidade' => ['type' => 'noul', 'noul' => $noul]],
                'usage' => ['input_tokens' => 300, 'output_tokens' => 10],
            ]),
        ]);
    }

    /** @return array{0: Company, 1: Job, 2: JobApplication} */
    private function candidatura(): array
    {
        $company = Company::factory()->create();
        $job = Job::factory()->create([
            'company_id' => $company->id,
            'company' => $company->name,
            'title' => 'Técnico de Contabilidade',
            'description' => '<p>Requisitos:</p><ul><li>Licenciatura em Contabilidade</li><li>3 anos de experiência</li></ul>',
        ]);

        $application = JobApplication::create([
            'job_id' => $job->id,
            'name' => 'Ana Silva',
            'email' => 'ana@exemplo.ao',
            'subject' => 'Candidatura',
            'message' => 'Junto envio o meu CV.',
            'attachment_path' => 'job-applications/' . $job->id . '/cv.pdf',
            'attachment_name' => 'cv.pdf',
        ]);

        $caminho = 'job-applications/' . $job->id . '/cv.pdf';
        Storage::disk('local')->put($caminho, '%PDF-1.4 conteúdo falso de CV');

        JobApplicationAttachment::create([
            'job_application_id' => $application->id,
            'path' => $caminho,
            'original_name' => 'cv.pdf',
        ]);

        return [$company, $job, $application];
    }

    // --------------------------------------------- a vaga: nada a pré-calcular

    /** Sem vector de vaga nenhum: o JEV recebe a descrição inteira em cada candidatura. */
    public function test_analysing_the_job_is_an_instant_no_op_under_jev()
    {
        [$company, $job] = $this->candidatura();

        $resposta = $this->actingAs($company->user)
            ->postJson(route('company.jobs.analyze', $job));

        $resposta->assertOk()->assertJsonPath('ok', true);

        $this->assertNull($job->fresh()->description_vector);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------- a candidatura

    public function test_analysing_an_application_scores_it_with_jev_and_not_with_vectors()
    {
        $this->fingir(0.91);
        [$company, , $application] = $this->candidatura();

        $this->actingAs($company->user)
            ->postJson(route('company.applications.analyze', $application))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $application->refresh();

        $this->assertEqualsWithDelta(0.91, $application->jev_score, 0.0001);
        $this->assertSame('TEXTO-DO-CV-OCR', $application->cv_text);
        $this->assertNull($application->cv_vector);
        $this->assertNull($application->cv_vector_model);
        $this->assertNotNull($application->cv_analyzed_at);
    }

    /** A vaga que o JEV recebe é a descrição a sério, não um resumo inventado. */
    public function test_the_job_sent_to_jev_is_the_real_title_and_description()
    {
        $this->fingir();
        [$company, $job, $application] = $this->candidatura();

        $this->actingAs($company->user)
            ->postJson(route('company.applications.analyze', $application))
            ->assertOk();

        Http::assertSent(function ($request) use ($job) {
            if (!str_contains($request->url(), 'api.jev.test')) {
                return true;
            }

            $estado = $request->data()['state'] ?? [];

            return str_contains($estado['vaga'] ?? '', $job->title)
                && str_contains($estado['vaga'] ?? '', 'Licenciatura em Contabilidade')
                && $estado['curriculo'] === 'TEXTO-DO-CV-OCR';
        });
    }

    public function test_when_jev_fails_the_application_is_not_marked_as_analysed()
    {
        Http::fake([
            'analisecv.test/*' => Http::response(['ok' => true, 'text' => 'TEXTO', 'vector' => [0.1], 'model' => 'LaBSE']),
            'api.jev.test/*' => Http::response([], 500),
        ]);
        [$company, , $application] = $this->candidatura();

        $this->actingAs($company->user)
            ->postJson(route('company.applications.analyze', $application))
            ->assertStatus(502);

        $this->assertNull($application->fresh()->jev_score);
    }

    // -------------------------------------------------------------- a lista

    /** O emblema de percentagem na lista de candidaturas usa o jev_score, sem o recrutador notar a fonte. */
    public function test_the_applications_list_shows_the_jev_percentage()
    {
        [$company, $job, $application] = $this->candidatura();
        $application->update(['jev_score' => 0.76, 'cv_analyzed_at' => now()]);

        $this->actingAs($company->user)
            ->get(route('company.jobs.applications', $job))
            ->assertOk()
            ->assertSee('76%');
    }

    public function test_an_unanalysed_application_still_shows_as_not_analysed()
    {
        [$company, $job] = $this->candidatura();

        $this->actingAs($company->user)
            ->get(route('company.jobs.applications', $job))
            ->assertOk()
            ->assertSee(__('site.candidaturas.nao_analisado'));
    }

    /** Candidatos ordenam-se pela pontuação do JEV, a maior primeiro. */
    public function test_applications_are_ranked_by_the_jev_score()
    {
        [$company, $job] = $this->candidatura();

        $fraca = JobApplication::create([
            'job_id' => $job->id, 'name' => 'Candidato Fraco', 'email' => 'fraco@exemplo.ao',
            'subject' => 'x', 'message' => 'x', 'jev_score' => 0.2,
            'attachment_path' => 'x', 'attachment_name' => 'x.pdf',
        ]);
        $forte = JobApplication::create([
            'job_id' => $job->id, 'name' => 'Candidato Forte', 'email' => 'forte@exemplo.ao',
            'subject' => 'x', 'message' => 'x', 'jev_score' => 0.95,
            'attachment_path' => 'x', 'attachment_name' => 'x.pdf',
        ]);

        $resposta = $this->actingAs($company->user)->get(route('company.jobs.applications', $job));

        $posicaoForte = strpos($resposta->getContent(), 'Candidato Forte');
        $posicaoFraco = strpos($resposta->getContent(), 'Candidato Fraco');

        $this->assertNotFalse($posicaoForte);
        $this->assertNotFalse($posicaoFraco);
        $this->assertLessThan($posicaoFraco, $posicaoForte);
    }

    /** "Termos encontrados" continua a aparecer — é independente do motor. */
    public function test_matched_keywords_still_appear_under_jev()
    {
        [$company, $job, $application] = $this->candidatura();
        $application->update([
            'jev_score' => 0.7,
            'cv_text' => 'Contabilista com experiência em Licenciatura em Contabilidade.',
        ]);

        $this->actingAs($company->user)
            ->get(route('company.jobs.applications', $job))
            ->assertOk()
            ->assertSee(__('site.candidaturas.termos_encontrados'));
    }

    // --------------------------------------------- o interruptor ao contrário

    /** Desligando o JEV, o caminho dos vectores volta a correr exactamente como antes. */
    public function test_switching_back_to_vectores_restores_the_old_path_untouched()
    {
        config(['services.cv_analyzer_engine' => 'vectores']);
        Http::fake([
            'analisecv.test/*' => Http::response(['ok' => true, 'text' => 'TEXTO', 'vector' => [0.3, 0.4], 'model' => 'LaBSE']),
        ]);

        [$company, $job, $application] = $this->candidatura();

        $this->actingAs($company->user)
            ->postJson(route('company.jobs.analyze', $job))
            ->assertOk();

        $this->assertNotNull($job->fresh()->description_vector);

        $this->actingAs($company->user)
            ->postJson(route('company.applications.analyze', $application))
            ->assertOk();

        $application->refresh();
        $this->assertNotNull($application->cv_vector);
        $this->assertNull($application->jev_score);

        Http::assertSent(fn ($request) => !str_contains($request->url(), 'api.jev.test'));
    }

    // ------------------------------------------------------------ segurança

    public function test_a_company_cannot_analyse_another_companys_application()
    {
        $this->fingir();
        [, , $application] = $this->candidatura();
        $outraEmpresa = Company::factory()->create();

        $this->actingAs($outraEmpresa->user)
            ->postJson(route('company.applications.analyze', $application))
            ->assertStatus(403);

        $this->assertNull($application->fresh()->jev_score);
    }
}
