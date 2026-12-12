<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Company;
use App\Models\Country;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\JobApplicationAttachment;
use App\Services\Cv\CvEngine;
use App\Services\Cv\JevClient;
use App\Services\CvAnalysisService;
use App\Support\HtmlSanitizer;
use App\Support\JobRequirements;
use App\Support\KeywordMatcher;
use App\Support\PlainText;
use App\Support\VectorSimilarity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanyController extends Controller
{
    public function index()
    {
        $companies = Company::where('approval_status', 'approved')
            ->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->withCount('jobs')
            ->orderBy('name')
            ->paginate(18);

        return view('companies.index', compact('companies'));
    }

    public function show(string $slug)
    {
        $company = Company::where('slug', $slug)
            ->where('approval_status', 'approved')
            ->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->firstOrFail();
        $jobs = $company->jobs()->orderByDesc('id')->paginate(10);

        return view('companies.show', compact('company', 'jobs'));
    }

    public function showJob(string $slug, string $jobSlug)
    {
        $company = Company::where('slug', $slug)
            ->where('approval_status', 'approved')
            ->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->firstOrFail();
        $job = $company->jobs()->where('slug', $jobSlug)->firstOrFail();

        return view('companies.job', compact('company', 'job'));
    }

    public function dashboard()
    {
        $company = Auth::user()->company;
        $jobs = $company->jobs()->withCount('applications')->orderByDesc('id')->get();
        $applicationsCount = $jobs->sum('applications_count');

        return view('companies.dashboard', compact('company', 'jobs', 'applicationsCount'));
    }

    public function update(Request $request)
    {
        $company = Auth::user()->company;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                'unique:companies,slug,' . $company->id,
            ],
            'headline' => 'nullable|string|max:180',
            'description' => 'nullable|string|max:5000',
            'location' => 'nullable|string|max:255',
            'website' => 'nullable|url|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'linkedin_url' => 'nullable|url|max:255',
            'facebook_url' => 'nullable|url|max:255',
            'instagram_url' => 'nullable|url|max:255',
            'max_attachments' => 'required|integer|min:1|max:' . Company::MAX_ATTACHMENTS_LIMIT,
            'theme_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'cover_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ], [
            'slug.regex' => 'O URL da página deve conter apenas letras minúsculas, números e hífens.',
            'slug.unique' => 'Este URL já está a ser usado por outra empresa.',
            'theme_color.regex' => 'Seleccione uma cor válida.',
            'cover_image.max' => 'A foto de capa não pode ultrapassar 5 MB.',
        ]);

        if ($request->hasFile('logo')) {
            if ($company->logo) {
                Storage::disk('public')->delete($company->logo);
            }
            $validated['logo'] = $request->file('logo')->store('images/companies', 'public');
        } else {
            unset($validated['logo']);
        }

        if ($request->hasFile('cover_image')) {
            if ($company->cover_image) {
                Storage::disk('public')->delete($company->cover_image);
            }
            $validated['cover_image'] = $request->file('cover_image')->store('images/companies/covers', 'public');
        } else {
            unset($validated['cover_image']);
        }

        if (!empty($validated['theme_color'])) {
            $validated['theme_color'] = strtoupper($validated['theme_color']);
        } else {
            unset($validated['theme_color']);
        }

        $company->update($validated);

        $company->jobs()->update(['company' => $company->name]);

        return back()->with('success', 'Página da empresa actualizada.');
    }

    public function createJob()
    {
        $company = Auth::user()->company;
        $categories = Category::orderBy('name')->get();
        $countries = Country::paraSelector();

        return view('companies.jobs.create', compact('company', 'categories', 'countries'));
    }

    public function storeJob(Request $request)
    {
        $company = Auth::user()->company;

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'location' => 'required|string|max:255',
            'country_id' => 'nullable|exists:countries,id',
            'description' => 'required|string',
            'email_or_link' => 'nullable|string|max:255',
            'categories' => 'nullable|array',
            'categories.*' => 'exists:categories,id',
        ]);

        $job = Job::create([
            'title' => $validated['title'],
            'location' => $validated['location'],
            'country_id' => $validated['country_id'] ?? Country::idPorOmissao(),
            'description' => HtmlSanitizer::clean($validated['description']),
            'email_or_link' => $validated['email_or_link'] ?? $company->email ?? Auth::user()->email,
            'company' => $company->name,
            'company_id' => $company->id,
            'image' => $company->logo,
        ]);

        if (!empty($validated['categories'])) {
            $job->categories()->sync($validated['categories']);
        }

        return redirect()->route('company.dashboard')->with('success', 'Vaga publicada com sucesso.');
    }

    public function editJob(Job $job)
    {
        $this->authorizeJob($job);
        $company = Auth::user()->company;
        $categories = Category::orderBy('name')->get();
        $selectedCategories = $job->categories()->pluck('categories.id')->all();
        $countries = Country::paraSelector();

        return view('companies.jobs.edit', compact('company', 'job', 'categories', 'selectedCategories', 'countries'));
    }

    public function updateJob(Request $request, Job $job)
    {
        $this->authorizeJob($job);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'location' => 'required|string|max:255',
            'country_id' => 'nullable|exists:countries,id',
            'description' => 'required|string',
            'email_or_link' => 'nullable|string|max:255',
            'categories' => 'nullable|array',
            'categories.*' => 'exists:categories,id',
        ]);

        $cleanDescription = HtmlSanitizer::clean($validated['description']);
        $descriptionUnchanged = $cleanDescription === $job->getOriginal('description');

        $job->update([
            'title' => $validated['title'],
            'location' => $validated['location'],
            'country_id' => $validated['country_id'] ?? $job->country_id,
            'description' => $cleanDescription,
            'email_or_link' => $validated['email_or_link'] ?? $job->email_or_link,
            'company' => Auth::user()->company->name,
            'description_vector' => $descriptionUnchanged ? $job->description_vector : null,
            'description_vector_model' => $descriptionUnchanged ? $job->description_vector_model : null,
            'description_vector_generated_at' => $descriptionUnchanged ? $job->description_vector_generated_at : null,
        ]);

        $job->categories()->sync($validated['categories'] ?? []);

        return redirect()->route('company.dashboard')->with('success', 'Vaga actualizada.');
    }

    public function destroyJob(Job $job)
    {
        $this->authorizeJob($job);
        $job->delete();

        return redirect()->route('company.dashboard')->with('success', 'Vaga removida.');
    }

    public function applications(Job $job)
    {
        $this->authorizeJob($job);
        $company = Auth::user()->company;

        $usaJev = CvEngine::jevActivo();

        // Com o JEV não há nada para pré-calcular do lado da vaga — a descrição
        // inteira viaja com cada candidatura, ao contrário do vector, que
        // precisava de ser gerado uma vez e reaproveitado.
        $jobHasCurrentVector = $usaJev
            ? true
            : ((bool) $job->description_vector && $job->description_vector_model === VectorSimilarity::MODEL_ID);

        $jobKeywords = KeywordMatcher::extractKeywords($job->description, $job->title);

        $applications = $job->applications()->with('files')->orderByDesc('id')->get()
            ->map(function (JobApplication $application) use ($job, $jobHasCurrentVector, $jobKeywords, $usaJev) {
                // "Termos encontrados" é uma sobreposição de palavras entre a vaga
                // e o CV — não depende de vector nem de JEV, por isso continua
                // igual nos dois motores; é a pontuação que muda de fonte.
                $keywordResult = KeywordMatcher::score($jobKeywords, $application->cv_text);
                $application->matched_keywords = $keywordResult['matched'] ?? [];

                if ($usaJev) {
                    $application->match_score = $application->jev_score;
                    $application->has_current_vector = $application->jev_score !== null;

                    return $application;
                }

                $applicationHasCurrentVector = (bool) $application->cv_vector && $application->cv_vector_model === VectorSimilarity::MODEL_ID;

                $semanticScore = ($jobHasCurrentVector && $applicationHasCurrentVector)
                    ? VectorSimilarity::cosine($job->description_vector, $application->cv_vector)
                    : null;

                $application->match_score = KeywordMatcher::blend($semanticScore, $keywordResult['score'] ?? null);
                $application->has_current_vector = $applicationHasCurrentVector;

                return $application;
            })
            ->sortByDesc(fn (JobApplication $application) => $application->match_score ?? -2)
            ->values();

        return view('companies.jobs.applications', compact('company', 'job', 'applications', 'jobHasCurrentVector'));
    }

    public function analyzeJobDescription(Job $job, CvAnalysisService $analysis)
    {
        $this->authorizeJob($job);

        if (CvEngine::jevActivo()) {
            // Nada para pré-calcular: o JEV recebe a vaga inteira em cada
            // candidatura, não há vector de vaga nenhum para gerar e guardar
            // aqui — ao contrário do motor de vectores, que precisa de o fazer
            // uma vez para depois comparar com cada CV.
            return response()->json(['ok' => true]);
        }

        // Só a secção de requisitos vai para o vector: o resto do anúncio (quem é a
        // empresa, o convite, para onde enviar o CV) repete-se em qualquer vaga e
        // aproxima o vector de todos os CVs por igual, em vez de distinguir quem
        // cumpre os requisitos.
        $result = $analysis->embed(JobRequirements::requirementsText($job->description, $job->title));

        if (!$result) {
            return response()->json([
                'ok' => false,
                'message' => 'Não foi possível contactar o serviço de análise de CVs. Tente novamente dentro de momentos.',
            ], 502);
        }

        $job->update([
            'description_vector' => $result['vector'],
            'description_vector_model' => $result['model'],
            'description_vector_generated_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function analyzeApplication(JobApplication $application, CvAnalysisService $analysis)
    {
        $this->authorizeJob($application->job);

        // OCR on a scanned CV can take a while; the shared hosting default
        // execution limit (often 30-60s) could otherwise cut this off before
        // the analisecv-service responds.
        set_time_limit(130);

        $file = $application->attachmentList()->first();

        if (!$file) {
            return response()->json(['ok' => false, 'message' => 'Esta candidatura não tem CV anexado.'], 422);
        }

        if (!Str::endsWith(strtolower($file->original_name ?: ''), '.pdf')) {
            return response()->json(['ok' => false, 'message' => 'Só é possível analisar CVs em PDF.'], 422);
        }

        $result = $analysis->analyzeCv('local', $file->path);

        if (!$result) {
            return response()->json([
                'ok' => false,
                'message' => 'Não foi possível analisar este CV. Tente novamente dentro de momentos.',
            ], 502);
        }

        if (CvEngine::jevActivo()) {
            return $this->analyzeApplicationComJev($application, $result);
        }

        $application->update([
            'cv_text' => $result['text'],
            'cv_vector' => $result['vector'],
            'cv_vector_model' => $result['model'],
            'cv_analyzed_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * O mesmo passo, mas com o JEV a comparar a candidatura com a vaga
     * directamente — sem vector de vaga nenhum guardado, porque não há um: a
     * descrição inteira (título + texto) viaja com cada CV, tal como já
     * acontece em "Verifique o seu CV" (CvCheckController).
     *
     * @param array{text: string, vector: array<int, float>, model: string} $result
     */
    private function analyzeApplicationComJev(JobApplication $application, array $result)
    {
        $job = $application->job;
        $descricaoVaga = $job->title . "

" . PlainText::fromHtml($job->description);

        $pontuacao = (new JevClient())->compatibilidade($descricaoVaga, (string) $result['text']);

        if ($pontuacao === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Não foi possível analisar este CV. Tente novamente dentro de momentos.',
            ], 502);
        }

        $application->update([
            'cv_text' => $result['text'],
            'jev_score' => $pontuacao,
            'cv_analyzed_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function downloadApplicationAttachment(JobApplication $application)
    {
        $job = $application->job;
        $this->authorizeJob($job);

        $file = $application->files()->first();
        $path = $file?->path ?? $application->attachment_path;
        $downloadName = $file?->original_name ?: ($application->attachment_name ?: basename((string) $path));

        if (!$path || !Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download($path, $downloadName);
    }

    public function downloadAttachment(JobApplicationAttachment $attachment)
    {
        $job = $attachment->application->job;
        $this->authorizeJob($job);

        if (!Storage::disk('local')->exists($attachment->path)) {
            abort(404);
        }

        $downloadName = $attachment->original_name ?: basename($attachment->path);

        return Storage::disk('local')->download($attachment->path, $downloadName);
    }

    private function authorizeJob(Job $job): void
    {
        if ((int) $job->company_id !== (int) Auth::user()->company->id) {
            abort(403);
        }
    }
}
