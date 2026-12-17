<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AboutController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CvAnalyzerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\RecruiterController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
Route::get('/linkstorage', function () {
    // Cria o link simbólico (storage -> public)
    Artisan::call('migrate');

    return 'Symlink criado: <pre>' . Artisan::output() . '</pre>';
});
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/idioma/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');
Route::get('/sobre', [AboutController::class, 'index'])->name('sobre');
Route::get('/analise-de-cv', [AboutController::class, 'cvAnalysis'])->name('cv-analysis.info');
Route::get('/vagas', [JobController::class, 'index'])->name('vagas');
Route::get('/empresas', [CompanyController::class, 'index'])->name('companies.index');
Route::get('/empresas-e-recrutadores', [RecruiterController::class, 'index'])->name('recruiters.index');

// Analisador de CVs: aberto a qualquer recrutador, com ou sem conta. Os dois
// endpoints POST reencaminham para o serviço de análise sem gravar nada, por isso
// levam limite de pedidos para não servirem de porta aberta a esse serviço.
Route::get('/analisador-de-cv', [CvAnalyzerController::class, 'index'])->name('cv-analyzer.index');
Route::post('/analisador-de-cv/vaga', [CvAnalyzerController::class, 'analyzeJob'])->name('cv-analyzer.job')->middleware('throttle:20,1');
Route::post('/analisador-de-cv/cv', [CvAnalyzerController::class, 'analyzeCv'])->name('cv-analyzer.cv')->middleware('throttle:120,1');

// "Verifique o seu CV" na página de cada vaga. Cada verificação custa um OCR
// e uma chamada ao JEV, e a rota é pública: dez por minuto chegam de sobra a
// quem está a testar o seu currículo, e travam quem quisesse abusar.
Route::post('/vagas/{slug}/verificar-cv', [\App\Http\Controllers\CvCheckController::class, 'check'])
    ->name('cv-check')
    ->middleware('throttle:10,1');
Route::get('/company/{slug}', [CompanyController::class, 'show'])->name('companies.show')->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
Route::get('/company/{slug}/vagas/{jobSlug}', [CompanyController::class, 'showJob'])->name('companies.job')->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
Route::post('/vagas/{slug}/candidatar', [JobApplicationController::class, 'store'])->name('jobs.apply')->middleware('throttle:10,1');
Route::get('/blog', [BlogController::class, 'index']);
Route::get('/noticias', [BlogController::class, 'index']);
Route::get('/atm-com-dinheiro', [ToolsController::class, 'index']);
// Sitemap e feeds: sem conta, sem limite nenhum até agora, e são as rotas que
// os crawlers (Google, Bing, agregadores de vagas, leitores de RSS) mais
// visitam. O sitemap em particular varre as vagas, os artigos, os cursos e as
// empresas inteiros, sem cache nenhuma — o throttle não torna isso mais
// barato, mas impede que um rastreador mal comportado o peça em rajada.
Route::get('/sitemap.xml', [HomeController::class, 'siteMapGenerator'])->name('sitemap')->middleware('throttle:20,1');
Route::get('/feed', [HomeController::class, 'feedGenerator'])->name('feed')->middleware('throttle:30,1');


// Sair só aceita POST, mas um GET a estes endereços acontece mesmo: depois de um
// "página expirada" o navegador fica no endereço do logout, e um recarregamento
// (ou clicar na barra de endereço) é um GET. Em vez do 405 do Filament, ou do
// 404 do /{slug}, leva-se a pessoa para onde ia.
Route::get('/logout', fn () => redirect('/'));
Route::get('/' . config('filament.core_path') . '/logout', fn () => redirect(url(config('filament.path'))));

// Public profile by username (e.g. /@joao.silva)
Route::get('/@{username}', [App\Http\Controllers\ProfileController::class, 'publicProfile'])->name('profile.public');

Route::get('/vagas/{slug}', [JobController::class, 'getBySlug']);
Route::get('/vagas/{slug}/feed', [FeedController::class, 'job'])->name('feed.job')->middleware('throttle:30,1');

Route::middleware(['guest'])->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/registar-empresa', [AuthController::class, 'showCompanyRegisterForm'])->name('register.company');
    Route::post('/registar-empresa', [AuthController::class, 'registerCompany']);
    Route::get('/esqueci-a-senha', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/esqueci-a-senha', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/redefinir-senha/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/redefinir-senha', [PasswordResetController::class, 'reset'])->name('password.update');

    // Google Auth
    Route::get('auth/google', [App\Http\Controllers\Auth\GoogleController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('auth/google/callback', [App\Http\Controllers\Auth\GoogleController::class, 'handleGoogleCallback']);
});

Route::middleware(['auth'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/email/verificar/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/reenviar', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:3,1')
        ->name('verification.send');

    Route::middleware(['company'])->prefix('empresa')->name('company.')->group(function () {
        Route::get('/', [CompanyController::class, 'dashboard'])->name('dashboard');
        Route::put('/', [CompanyController::class, 'update'])->name('update');
        Route::middleware('company.approved')->group(function () {
            Route::get('/vagas/criar', [CompanyController::class, 'createJob'])->name('jobs.create');
            Route::post('/vagas', [CompanyController::class, 'storeJob'])->name('jobs.store');
            Route::get('/vagas/{job}/editar', [CompanyController::class, 'editJob'])->name('jobs.edit');
            Route::put('/vagas/{job}', [CompanyController::class, 'updateJob'])->name('jobs.update');
            Route::delete('/vagas/{job}', [CompanyController::class, 'destroyJob'])->name('jobs.destroy');
        });
        Route::get('/vagas/{job}/candidaturas', [CompanyController::class, 'applications'])->name('jobs.applications');
        Route::post('/vagas/{job}/analisar', [CompanyController::class, 'analyzeJobDescription'])->name('jobs.analyze');
        Route::post('/candidaturas/{application}/analisar', [CompanyController::class, 'analyzeApplication'])->name('applications.analyze');
        Route::get('/candidaturas/{application}/cv', [CompanyController::class, 'downloadApplicationAttachment'])->name('applications.download');
        Route::get('/anexos/{attachment}', [CompanyController::class, 'downloadAttachment'])->name('attachments.download');
    });

    // Profile & Recommendations
    Route::get('/perfil', [App\Http\Controllers\ProfileController::class, 'show'])->name('profile.show');
    Route::put('/perfil', [App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::post('/perfil/cv/{id}/primary', [App\Http\Controllers\ProfileController::class, 'setPrimaryCv'])->name('profile.cv.primary');
    Route::delete('/perfil/cv/{id}', [App\Http\Controllers\ProfileController::class, 'deleteCv'])->name('profile.cv.delete');
    Route::get('/vagas-sugeridas', [App\Http\Controllers\ProfileController::class, 'potentialJobs'])->name('jobs.potential');
    
    // ════════════════════════════════════════════════════════════════════
    // [DESACTIVADO TEMPORARIAMENTE] Rotas de Pagamento / Subscrição
    // Para reactivar: descomentar as linhas abaixo e em api.php
    // Ver AGENT.md secção 13 para instruções completas
    // ════════════════════════════════════════════════════════════════════
    // Route::get('/planos', [App\Http\Controllers\ProfileController::class, 'plans'])->name('plans.index');
    // Route::get('/planos/confirmar', [App\Http\Controllers\ProfileController::class, 'confirm'])->name('plans.confirm');
    // Route::post('/planos/subscrever', [App\Http\Controllers\ProfileController::class, 'subscribe'])->name('plans.subscribe');
    // Route::post('/planos/subscrever-referencia', [App\Http\Controllers\ProfileController::class, 'subscribeReference'])->name('plans.subscribereference');
    // Route::get('/planos/status/{id}', [App\Http\Controllers\ProfileController::class, 'checkStatus'])->name('subscription.check_status');

    // Profile Extended Sections
    Route::put('/perfil/bio', [App\Http\Controllers\ProfileController::class, 'updateBio'])->name('profile.bio.update');
    Route::post('/perfil/habilidades', [App\Http\Controllers\ProfileController::class, 'storeSkill'])->name('profile.skills.store');
    Route::delete('/perfil/habilidades/{id}', [App\Http\Controllers\ProfileController::class, 'deleteSkill'])->name('profile.skills.delete');
    Route::post('/perfil/formacao', [App\Http\Controllers\ProfileController::class, 'storeEducation'])->name('profile.education.store');
    Route::delete('/perfil/formacao/{id}', [App\Http\Controllers\ProfileController::class, 'deleteEducation'])->name('profile.education.delete');
    Route::post('/perfil/experiencia', [App\Http\Controllers\ProfileController::class, 'storeExperience'])->name('profile.experience.store');
    Route::delete('/perfil/experiencia/{id}', [App\Http\Controllers\ProfileController::class, 'deleteExperience'])->name('profile.experience.delete');
    Route::post('/perfil/idiomas', [App\Http\Controllers\ProfileController::class, 'storeLanguage'])->name('profile.languages.store');
    Route::delete('/perfil/idiomas/{id}', [App\Http\Controllers\ProfileController::class, 'deleteLanguage'])->name('profile.languages.delete');

    // Course routes that require authentication
    Route::get('/cursos/{slug}/certificado/preview', [CourseController::class, 'previewCertificate'])->name('courses.certificate.preview');
    Route::get('/cursos/{slug}/certificado', [CourseController::class, 'downloadCertificate'])->name('courses.certificate');
    Route::get('/cursos/{slug}/{lessonSlug}', [CourseController::class, 'attend'])->name('courses.attend');
    Route::post('/cursos/{slug}/{lessonSlug}/complete', [CourseController::class, 'completeLesson'])->name('courses.complete');

    // [DESACTIVADO] Payment Confirmation
    // Route::get('/pagamento/sucesso', [App\Http\Controllers\PaymentController::class, 'success'])->name('payment.success');
});

Route::get('/cursos', [CourseController::class, 'index'])->name('courses.index');
Route::get('/certificado/validar/{user}/{course}', [CourseController::class, 'verifyCertificate'])->name('certificates.verify');
Route::get('/cursos/{slug}', [CourseController::class, 'show'])->name('courses.show');
// [CSMJ] Rota estática para resultados do concurso público CSMJ 2026 — REMOVER QUANDO NECESSÁRIO
Route::get('/noticias/resultados-concurso-csmj-2026', function () {
    $categories = \App\Models\Category::all();
    return view('postresultado', compact('categories'));
})->name('post.resultado.csmj');

Route::get('/noticias/{slug}', [BlogController::class, 'getBySlug']);
Route::get('/noticias/{slug}/feed', [FeedController::class, 'post'])->name('feed.post')->middleware('throttle:30,1');
Route::get('/{slug}', [BlogController::class, 'getBySlug']);