@extends('templates.app')
@section('anuncios', 'conta')
@section('robots', \App\Support\Seo::ROBOTS_ESCONDIDO)

@section('title', __('site.auth.registar'))
@section('description', __('site.auth.criar_conta_descricao'))

@section('content')
<div class="auth-wrapper d-flex align-items-center justify-content-center py-5" style="min-height: 80vh; background-color: #f3f2f1;">
    <div class="card shadow-sm border-0" style="width: 100%; max-width: 600px; border-radius: 12px;">
        <div class="card-body p-5">
            <div class="text-center mb-5">
                <img src="{{ asset('assets/img/logo.svg') }}" alt="Angola Emprego" height="40" class="mb-3">
                <h4 class="fw-bold text-dark">{{ __('site.auth.criar_conta') }}</h4>
                <p class="text-muted small">{{ __('site.auth.criar_conta_subtitulo') }}</p>
            </div>

            <div class="d-grid gap-2 mb-3">
                <a href="{{ route('auth.google') }}" class="btn btn-white border fw-bold py-3 d-flex align-items-center justify-content-center gap-2 shadow-sm" style="border-radius: 8px;">
                     <img src="https://www.svgrepo.com/show/475656/google-color.svg" alt="Google" width="20" height="20">
                     {{ __('site.auth.registar_google') }}
                </a>
            </div>

             <div class="position-relative text-center mb-4">
                <span class="bg-white px-2 small text-muted position-relative z-1">{{ __('site.auth.ou_registe_email') }}</span>
                <hr class="position-absolute w-100 top-50 start-0 z-0 my-0 border-muted opacity-25">
            </div>

            <form method="POST" action="{{ route('register') }}">
                @csrf

                <div class="form-floating mb-3">
                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" placeholder="{{ __('site.auth.nome_completo') }}" value="{{ old('name') }}" required autofocus style="border-radius: 8px;">
                    <label for="name">{{ __('site.auth.nome_completo') }}</label>
                    @error('name')
                        <small class="text-danger">{{ $message }}</small>
                    @enderror
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <div class="form-floating">
                            <select id="sex" class="form-select @error('sex') is-invalid @enderror" name="sex" required style="border-radius: 8px;">
                                <option value="" disabled selected>{{ __('site.auth.selecione') }}</option>
                                <option value="M" {{ old('sex') == 'M' ? 'selected' : '' }}>{{ __('site.auth.masculino') }}</option>
                                <option value="F" {{ old('sex') == 'F' ? 'selected' : '' }}>{{ __('site.auth.feminino') }}</option>
                            </select>
                            <label for="sex">{{ __('site.auth.sexo') }}</label>
                        </div>
                        @error('sex')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="date" class="form-control @error('birth_date') is-invalid @enderror" id="birth_date" name="birth_date" value="{{ old('birth_date') }}" required style="border-radius: 8px;">
                            <label for="birth_date">{{ __('site.auth.nascimento') }}</label>
                        </div>
                        @error('birth_date')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                </div>

                <div class="form-floating mb-3">
                    <input type="tel" class="form-control @error('mobile') is-invalid @enderror" id="mobile" name="mobile" placeholder="{{ __('site.auth.telefone') }}" value="{{ old('mobile') }}" required style="border-radius: 8px;">
                    <label for="mobile">{{ __('site.auth.telefone') }}</label>
                     @error('mobile')
                        <small class="text-danger">{{ $message }}</small>
                    @enderror
                </div>

                <div class="form-floating mb-3">
                    <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" placeholder="{{ __('site.auth.email') }}" value="{{ old('email') }}" required style="border-radius: 8px;">
                    <label for="email">{{ __('site.auth.email') }}</label>
                     @error('email')
                        <small class="text-danger">{{ $message }}</small>
                    @enderror
                </div>

                <div class="row g-2 mb-4">
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" placeholder="{{ __('site.auth.senha') }}" required style="border-radius: 8px;">
                            <label for="password">{{ __('site.auth.senha') }}</label>
                        </div>
                        @error('password')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="password" class="form-control" id="password-confirm" name="password_confirmation" placeholder="{{ __('site.auth.confirmar') }}" required style="border-radius: 8px;">
                            <label for="password-confirm">{{ __('site.auth.confirmar_senha') }}</label>
                        </div>
                    </div>
                </div>

                <div class="d-grid gap-2 mb-4">
                    <button type="submit" class="btn btn-primary fw-bold py-3" style="border-radius: 8px; background-color: #2557a7; border-color: #2557a7;">
                        {{ __('site.auth.registar') }}
                    </button>


                </div>

                <div class="text-center">
                    <p class="small text-muted mb-1">{{ __('site.auth.ja_tem_conta') }} <a href="{{ route('login') }}" class="text-decoration-none fw-bold" style="color: #2557a7;">{{ __('site.auth.entrar') }}</a></p>
                    <p class="small text-muted mb-1">{{ __('site.auth.esqueceu_senha') }} <a href="{{ route('password.request') }}" class="text-decoration-none fw-bold" style="color: #2557a7;">{{ __('site.auth.recuperar_acesso') }}</a></p>
                    <p class="small text-muted mb-0">{{ __('site.auth.e_empresa') }} <a href="{{ route('register.company') }}" class="text-decoration-none fw-bold" style="color: #2557a7;">{{ __('site.auth.criar_pagina_empresa_ligacao') }}</a></p>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
