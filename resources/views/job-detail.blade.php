@extends('templates.app')
@section('anuncios', 'vaga_detalhe')
@section('title', $job->title)
@section('description', Str::limit(strip_tags($job->description), 160))
@section('canonical_link', url('/vagas/' . $job->slug))
@section('og_type', 'article')
@section('created_at', $job->created_at)
@section('updated_at', $job->updated_at)
@section('og_image', asset('storage/' . $job->image))

@section('head-scripts')
  <link rel="alternate" type="application/rss+xml"
        title="{{ $job->title }}"
        href="{{ url('/vagas/' . $job->slug . '/feed') }}">

  <script type="application/ld+json">
  {
    "@context": "https://schema.org/",
    "@type": "JobPosting",
    "title": @json($job->title),
    "description": @json(Str::limit(strip_tags($job->description), 5000)),
    "datePosted": @json($job->created_at->toIso8601String()),
    "validThrough": @json($job->created_at->addMonths(2)->toIso8601String()),
    "employmentType": ["FULL_TIME"],
    "hiringOrganization": {
      "@type": "Organization",
      "name": @json($job->company),
      "logo": @json(asset('storage/' . $job->image)),
      "sameAs": @json($job->companyRecord ? url('/company/' . $job->companyRecord->slug) : url('/vagas?q=' . urlencode($job->company)))
    },
    "jobLocation": {
      "@type": "Place",
      "address": {
        "@type": "PostalAddress",
        "addressLocality": @json($job->location ?: $job->country->name),
        "addressRegion": @json($job->location ?: $job->country->name),
        "addressCountry": @json($job->countryCode())
      }
    },
    "identifier": {
      "@type": "PropertyValue",
      "name": @json($job->company),
      "value": @json($job->slug)
    }
  }
  </script>
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    "itemListElement": [{
      "@type": "ListItem",
      "position": 1,
      "name": "{{ __('site.vaga.inicio') }}",
      "item": "{{ url('/') }}"
    },{
      "@type": "ListItem",
      "position": 2,
      "name": "{{ __('site.nav.vagas') }}",
      "item": "{{ url('/vagas') }}"
    },{
      "@type": "ListItem",
      "position": 3,
      "name": "{{ $job->title }}",
      "item": "{{ url('/vagas/' . $job->slug) }}"
    }]
  }
  </script>
@endsection

@section('content')
  <!-- Page Header -->
  <div class="bg-light py-5">
    <div class="container">
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-4">
          <li class="breadcrumb-item"><a href="{{url('/')}}">{{ __('site.vaga.inicio') }}</a></li>
          <li class="breadcrumb-item"><a href="{{url('/vagas')}}">{{ __('site.nav.vagas') }}</a></li>
          <li class="breadcrumb-item active" aria-current="page">{{$job->title}}</li>
        </ol>
      </nav>

      <div class="bg-white p-4 p-lg-5 rounded-3 shadow-sm border">
        <div class="row align-items-center">
          <div class="col-lg-2 mb-3 mb-lg-0 text-center">
            <img src="{{asset('storage/' . $job->image)}}" alt="{{ $job->company }}" class="img-fluid rounded shadow-sm"
              style="max-height: 100px; object-fit: contain;">
          </div>
          <div class="col-lg-7">
            <h1 class="fw-bold text-dark mb-2">{{$job->title}}</h1>
            <div class="d-flex flex-wrap gap-3 text-muted mb-3">
              @if($job->companyRecord)
                <span><i class="bi bi-building me-1"></i> <a href="{{ url('/company/' . $job->companyRecord->slug) }}" class="text-decoration-none">{{ $job->company }}</a></span>
              @else
                <span><i class="bi bi-building me-1"></i> {{$job->company}}</span>
              @endif
              <span><i class="bi bi-geo-alt me-1"></i> {{ $job->location }}</span>
              <span>{{ $job->country->bandeira }} {{ $job->country->nome }}</span>
              <span><i class="bi bi-clock me-1"></i> {{ date_format(new DateTime($job['created_at']), 'd/m/Y') }}</span>
            </div>
          </div>
          <div class="col-lg-3 text-lg-end">
            @if($job->acceptsOnlineApplications())
              <a href="#candidatura" class="btn btn-primary fw-bold py-2 px-4 rounded-pill">
                <i class="bi bi-send-fill me-2"></i> {{ __('site.vaga.candidatar') }}
              </a>
            @elseif(filter_var($job->email_or_link, FILTER_VALIDATE_EMAIL))
              <a href="mailto:{{ $job->email_or_link }}" class="btn btn-primary fw-bold py-2 px-4 rounded-pill">
                <i class="bi bi-envelope-fill me-2"></i> {{ __('site.vaga.candidatar') }}
              </a>
            @else
              <a href="{{ $job->email_or_link }}" target="_blank" class="btn btn-primary fw-bold py-2 px-4 rounded-pill">
                <i class="bi bi-box-arrow-up-right me-2"></i> {{ __('site.vaga.candidatar') }}
              </a>
            @endif
            <button class="btn btn-outline-secondary rounded-pill m-3" onclick="window.print()"><i class="bi bi-printer me-1"></i> {{ __('site.vaga.imprimir') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
  </div>

  @include('partials.google-news')

  <!-- Job Details Section -->
  <section class="section py-5">

    <div class="container">

      <div class="row gy-5">

        <div class="col-lg-8">

          <div class="bg-white p-4 rounded-3 shadow-sm border mb-4">
            <h4 class="fw-bold mb-4 border-bottom pb-2">{{ __('site.vaga.descricao') }}</h4>
            <div class="job-description text-dark" style="font-size: 1.05rem; line-height: 1.7;">
              {!!$job->description!!}
            </div>
          </div>

          @if($job->acceptsOnlineApplications())
          @php
            $maxAttachments = $job->companyRecord?->allowedAttachmentCount() ?? 1;
          @endphp
          <div id="candidatura" class="bg-white p-4 rounded-3 shadow-sm border mb-4">
            <h4 class="fw-bold mb-3 border-bottom pb-2">{{ __('site.vaga.enviar_candidatura') }}</h4>
            <p class="text-muted small">{!! trans_choice('site.vaga.anexos_ajuda', $maxAttachments, ['count' => $maxAttachments]) !!}</p>

            @if(session('success'))
              <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
              <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <form method="POST" action="{{ route('jobs.apply', $job->slug) }}" enctype="multipart/form-data">
              @csrf
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold">{{ __('site.vaga.nome') }}</label>
                  <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', auth()->user()->name ?? '') }}" required>
                  @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">{{ __('site.vaga.email') }}</label>
                  <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', auth()->user()->email ?? '') }}" required>
                  @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">{{ __('site.vaga.telefone') }}</label>
                  <input type="text" name="phone" class="form-control" value="{{ old('phone', auth()->user()->mobile ?? '') }}">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">{{ __('site.vaga.assunto') }}</label>
                  <input type="text" name="subject" class="form-control @error('subject') is-invalid @enderror" value="{{ old('subject', __('site.vaga.assunto_predefinido', ['vaga' => $job->title])) }}" required>
                  @error('subject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                  <label class="form-label fw-semibold">{{ __('site.vaga.mensagem') }}</label>
                  <textarea name="message" rows="5" class="form-control @error('message') is-invalid @enderror" required>{{ old('message') }}</textarea>
                  @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                  <label class="form-label fw-semibold">{{ __('site.vaga.anexos') }}</label>
                  @for($i = 0; $i < $maxAttachments; $i++)
                    <input type="file"
                      name="attachments[]"
                      class="form-control mb-2 @error('attachments') is-invalid @enderror @error('attachments.'.$i) is-invalid @enderror"
                      accept=".pdf,.doc,.docx,application/pdf"
                      @if($i === 0) required @endif>
                    <small class="text-muted d-block mb-2">
                      {{ $i === 0 ? __('site.vaga.anexo_obrigatorio') : __('site.vaga.anexo_opcional') }}
                    </small>
                  @endfor
                  @error('attachments')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                  @error('attachments.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                  <button type="submit" class="btn btn-primary fw-bold" style="background-color: #2557a7; border-color: #2557a7;">
                    <i class="bi bi-send me-1"></i> {{ __('site.vaga.enviar_candidatura') }}
                  </button>
                </div>
              </div>
            </form>
          </div>
          @endif

          <!-- Botões de compartilhamento -->
          <div class="bg-light p-3 rounded-3 mb-4 border">
            <span class="fw-bold me-3">{{ __('site.vaga.partilhar') }}</span>
            <a class="btn btn-sm btn-outline-primary me-1"
              href="https://www.facebook.com/sharer/sharer.php?u={{ url('/vagas/' . $job->slug) }}" target="_blank"><i
                class="bi bi-facebook"></i></a>
            <a class="btn btn-sm btn-outline-primary me-1"
              href="https://www.linkedin.com/sharing/share-offsite/?url={{ url('/vagas/' . $job->slug) }}"
              target="_blank"><i class="bi bi-linkedin"></i></a>
            <a class="btn btn-sm btn-outline-success me-1"
              href="https://api.whatsapp.com/send?text={{ $job->title }} {{ url('/vagas/' . $job->slug) }}"
              target="_blank"><i class="bi bi-whatsapp"></i></a>
          </div>

          @if(\App\Support\Anuncios::activo('vaga_detalhe'))
          <!-- AD 1 -->
          <div class="my-4 text-center">
            <script async
              src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ \App\Support\Anuncios::cliente() }}"
              crossorigin="anonymous"></script>
            <ins class="adsbygoogle" style="display:block" data-ad-client="{{ \App\Support\Anuncios::cliente() }}"
              data-ad-slot="5838441610" data-ad-format="auto" data-full-width-responsive="true"></ins>
            <script>
              (adsbygoogle = window.adsbygoogle || []).push({});
            </script>
          </div>

          <!-- AD 2 -->
          <div class="my-4 text-center">
            <script async
              src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ \App\Support\Anuncios::cliente() }}"
              crossorigin="anonymous"></script>
            <ins class="adsbygoogle" style="display:block; text-align:center;" data-ad-layout="in-article"
              data-ad-format="fluid" data-ad-client="{{ \App\Support\Anuncios::cliente() }}" data-ad-slot="7583808877">
            </ins>
            <script>
              (adsbygoogle = window.adsbygoogle || []).push({});
            </script>
          </div>
          @endif

        </div>

        <div class="col-lg-4">
          <div class="sticky-top" style="top: 100px;">

            {{-- Só aparece com o JEV ligado. Sem ele não há uma percentagem
                 única para mostrar ao candidato, e meia funcionalidade era pior
                 do que nenhuma. --}}
            @if(\App\Services\Cv\CvEngine::jevActivo())
            {{-- Os textos que o JavaScript usa vêm daqui já traduzidos: ele não
                 tem acesso aos ficheiros de tradução. --}}
            <div class="card shadow-sm border-0 mb-4 rounded-3" id="verificar-cv"
                 data-url="{{ route('cv-check', $job->slug) }}"
                 data-so-pdf="{{ __('site.verificar.so_pdf') }}"
                 data-a-verificar="{{ __('site.verificar.a_verificar') }}"
                 data-falhou="{{ __('site.verificar.falhou') }}">
              <div class="card-header bg-white py-3 border-bottom-0">
                <h5 class="fw-bold m-0 text-dark">
                  <i class="bi bi-patch-check text-primary me-1"></i> {{ __('site.verificar.titulo') }}
                </h5>
              </div>
              <div class="card-body">
                <p class="text-muted small">{{ __('site.verificar.intro') }}</p>

                <form data-form>
                  <label class="vcv-drop" data-drop>
                    <i class="bi bi-file-earmark-arrow-up vcv-drop-icon" aria-hidden="true"></i>
                    <span class="fw-semibold small" data-nome>{{ __('site.verificar.arrastar') }}</span>
                    <span class="text-muted" style="font-size:.8rem;">{{ __('site.verificar.arrastar_ou') }}</span>
                    <input type="file" accept="application/pdf,.pdf" class="visually-hidden" data-input>
                  </label>

                  <button type="submit" class="btn btn-primary w-100 mt-3 fw-bold" data-submit disabled>
                    <i class="bi bi-stars me-1"></i> {{ __('site.verificar.verificar') }}
                  </button>
                </form>

                <div class="alert alert-danger small mt-3 d-none" data-erro role="alert"></div>

                <div class="mt-3 d-none" data-resultado>
                  <div class="text-center">
                    <div class="text-muted small">{{ __('site.verificar.resultado') }}</div>
                    <div class="display-5 fw-bold" data-percentagem>—</div>
                    <div class="progress mt-2" style="height:8px;">
                      <div class="progress-bar" data-barra style="width:0%"></div>
                    </div>
                  </div>
                  <p class="small mt-3 mb-2" data-leitura></p>
                  <p class="text-muted mb-3" style="font-size:.78rem;">{{ __('site.verificar.aviso') }}</p>
                  <button type="button" class="btn btn-outline-secondary btn-sm w-100" data-recomecar>
                    {{ __('site.verificar.outro') }}
                  </button>
                </div>

                <p class="text-muted mt-3 mb-0" style="font-size:.75rem;">
                  <i class="bi bi-shield-check me-1"></i>{{ __('site.verificar.privacidade') }}
                </p>
              </div>
            </div>
            @endif

            <div class="card shadow-sm border-0 mb-4 rounded-3">
              <div class="card-header bg-white py-3 border-bottom-0">
                <h5 class="fw-bold m-0 text-dark">{{ __('site.vaga.categorias') }}</h5>
              </div>
              <div class="card-body">
                <div class="d-flex flex-wrap gap-2">
                  @foreach($categories as $item)
                    <a href="{{ url('/vagas?category=' . $item->slug) }}"
                      class="badge bg-light text-dark border p-2 text-decoration-none">{{ $item->name }}</a>
                  @endforeach
                </div>
              </div>
            </div>

            <div class="card shadow-sm border-0 rounded-3">
              <div class="card-header bg-white py-3 border-bottom-0">
                <h5 class="fw-bold m-0 text-dark">{{ __('site.vaga.vagas_recentes') }}</h5>
              </div>
              <div class="list-group list-group-flush">
                @foreach($LastJobs as $item)
                  <a href="{{ url('/vagas/' . $item->slug) }}"
                    class="list-group-item list-group-item-action d-flex align-items-center py-3 border-0 border-bottom">
                    <i class="bi bi-briefcase text-primary me-3 bg-light p-2 rounded-circle"></i>
                    <div>
                      <h6 class="mb-0 fw-bold text-dark text-truncate" style="max-width: 200px;">{{ $item->title }}</h6>
                      <small class="text-muted">{{ $item->company }}</small>
                    </div>
                  </a>
                @endforeach
              </div>
            </div>
          </div>
        </div>

      </div>

    </div>

  </section>

  @include('partials.google-news')

  @include('partials.promo-empresas')

  @include('partials.social-cta')

  <style>
    .hover-scale:hover {
      transform: scale(1.05);
      transition: transform 0.2s ease;
    }

    .job-description h1,
    .job-description h2,
    .job-description h3 {
      font-weight: 700;
      margin-top: 1.5rem;
      margin-bottom: 1rem;
      font-size: 1.25rem;
    }

    .job-description ul {
      padding-left: 1.5rem;
      margin-bottom: 1.5rem;
    }

    /* Zona de largar do cartão de verificação do CV. */
    .vcv-drop {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: .15rem;
      width: 100%;
      padding: 1.25rem .75rem;
      border: 2px dashed #c7d2e0;
      border-radius: .75rem;
      background-color: #f8fafc;
      cursor: pointer;
      text-align: center;
      transition: border-color .15s ease, background-color .15s ease;
    }

    .vcv-drop:hover,
    .vcv-drop:focus-within,
    .vcv-drop.esta-a-receber {
      border-color: #2557a7;
      background-color: #eef4ff;
    }

    .vcv-drop.esta-a-receber { border-style: solid; }

    .vcv-drop-icon {
      font-size: 1.4rem;
      color: #2557a7;
    }

    @media (prefers-reduced-motion: reduce) {
      .vcv-drop { transition: none; }
    }
  </style>

  @if(\App\Services\Cv\CvEngine::jevActivo())
    <script src="@asset('assets/js/verificar-cv.js')"></script>
  @endif
@endsection('content')