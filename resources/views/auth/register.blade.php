@extends('layouts.app')

@inject('registrationProtection', 'App\Services\RegistrationProtectionService')

@section('content')
    <div
        class="min-h-screen bg-gradient-to-br from-[#F5F7FA] to-white dark:from-gray-900 dark:to-gray-800 flex items-center justify-center px-4 sm:px-6 lg:px-8 py-8">
        <div class="w-full max-w-md space-y-6">
            <!-- Logo Section -->
            <div class="text-center">
                <img src="{{ asset('images/logo-192.png') }}?v={{ config('app.asset_version') }}"
                    srcset="{{ asset('images/logo-192.png') }}?v={{ config('app.asset_version') }} 1x, {{ asset('images/logo-512.png') }}?v={{ config('app.asset_version') }} 2x"
                    alt="{{ config('app.name') }} {{ __('Logo') }}" class="w-20 h-20 object-contain mx-auto mb-4"
                    style="filter: drop-shadow(0 0 15px rgba(51, 102, 204, 0.2)) drop-shadow(0 0 30px rgba(51, 102, 204, 0.08));" />
                <h1 class="text-2xl font-bold text-[#4A5568] dark:text-gray-200 mb-1">{{ config('app.name') }}</h1>
            </div>

            <!-- Form Card -->
            <div
                class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-[#D1D7E0] dark:border-gray-700 p-8 sm:p-10 mt-8">
                <div class="space-y-6">
                    <!-- Header -->
                    <div class="text-center mb-8">
                        <h2 class="text-2xl font-bold text-[#4A5568] dark:text-gray-200 mb-2">
                            {{ __("Create account") }}
                        </h2>
                        <p class="text-[#4A5568] dark:text-gray-300 opacity-75">
                            {{ __("Start your Bible reading journey today") }}
                        </p>
                    </div>

                    <!-- Single Entry Social Login -->
                    <div class="space-y-4">
                        <x-oauth.login-with-google />
                        <div class="flex items-center gap-3">
                            <div class="h-px flex-1 bg-gray-200 dark:bg-gray-700"></div>
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                {{ __("or continue with email") }}
                            </span>
                            <div class="h-px flex-1 bg-gray-200 dark:bg-gray-700"></div>
                        </div>
                    </div>

                    <!-- Registration Form -->
                    <form method="POST" action="{{ route('register') }}" class="space-y-6">
                        @csrf

                        <!-- Display Validation Errors -->
                        @if ($errors->any())
                            <div
                                class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
                                <div class="flex items-center mb-2">
                                    <svg class="w-4 h-4 text-red-600 dark:text-red-400 mr-2" fill="currentColor"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                                            clip-rule="evenodd"></path>
                                    </svg>
                                    <span class="text-red-800 dark:text-red-400 font-medium text-sm">{{ __("Please correct the following errors:") }}</span>
                                </div>
                                <ul class="text-sm text-red-700 dark:text-red-400 space-y-1">
                                    @foreach ($errors->all() as $error)
                                        <li>• {{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <!-- Name Field -->
                        <div>
                            <label for="name"
                                class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">{{ __("Name") }}</label>
                            <input type="text" id="name" name="name" value="{{ old('name') }}" required
                                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-all bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-200 placeholder-gray-500 dark:placeholder-gray-400 {{ $errors->has('name') ? 'border-red-300 focus:ring-red-500' : '' }}"
                                placeholder="" />
                            @if ($errors->has('name'))
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $errors->first('name') }}</p>
                            @endif
                        </div>

                        <!-- Email Field -->
                        <div>
                            <label for="email"
                                class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">{{ __("Email") }}</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" required
                                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-all bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-200 placeholder-gray-500 dark:placeholder-gray-400 {{ $errors->has('email') ? 'border-red-300 focus:ring-red-500' : '' }}"
                                placeholder="" />
                            @if ($errors->has('email'))
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $errors->first('email') }}</p>
                            @endif
                        </div>

                        <!-- Password Field -->
                        <div>
                            <label for="register-password"
                                class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">{{ __("Password") }}</label>
                            <div class="relative flex items-center" x-data="{ showPassword: false }">
                                <input :type="showPassword ? 'text' : 'password'" id="register-password" name="password"
                                    required
                                    class="w-full px-4 py-3 pr-12 border border-gray-300 dark:border-gray-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-all bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-200 placeholder-gray-500 dark:placeholder-gray-400 {{ $errors->has('password') ? 'border-red-300 focus:ring-red-500' : '' }}"
                                    placeholder="{{ __('Minimum 8 characters') }}" />
                                <button type="button" @click="showPassword = !showPassword"
                                    class="absolute right-4 text-gray-400 dark:text-gray-500 hover:text-gray-600 dark:hover:text-gray-300 focus:outline-none"
                                    aria-label="{{ __("Toggle password visibility") }}">
                                    <svg x-show="!showPassword" class="w-5 h-5" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg x-show="showPassword" class="w-5 h-5" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17.94 17.94A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m2.13-2.13C7.523 5 12 5 12 5c4.478 0 8.268 2.943 9.542 7a9.97 9.97 0 01-1.67 2.882M15 12a3 3 0 11-6 0 3 3 0 016 0zM3 3l18 18" />
                                    </svg>
                                </button>
                            </div>
                            @if ($errors->has('password'))
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $errors->first('password') }}</p>
                            @endif
                        </div>
                        <!-- Password Confirmation Field -->
                        <div>
                            <label for="register-password-confirmation"
                                class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">{{ __("Confirm Password") }}</label>
                            <input type="password" id="register-password-confirmation" name="password_confirmation" required
                                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-all bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-200 placeholder-gray-500 dark:placeholder-gray-400 {{ $errors->has('password_confirmation') ? 'border-red-300 focus:ring-red-500' : '' }}"
                                placeholder="{{ __('Re-enter your password') }}" />
                            @if ($errors->has('password_confirmation'))
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">
                                    {{ $errors->first('password_confirmation') }}</p>
                            @endif
                        </div>

                        @if ($registrationProtection->turnstileEnabled())
                            @if ($registrationProtection->turnstileConfigured())
                                <x-registration-check />
                            @else
                                <output class="block text-sm text-gray-600 dark:text-gray-300">
                                    {{ __('The email signup security check is temporarily unavailable. Try again later or continue with Google.') }}
                                </output>
                            @endif
                        @endif

                        <!-- Submit Button -->
                        <button type="submit" @disabled($registrationProtection->turnstileEnabled() && ! $registrationProtection->turnstileConfigured())
                            class="w-full bg-primary-500 text-white py-3 px-4 rounded-lg font-semibold hover:bg-primary-600 hover:scale-[1.02] focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition-all duration-200 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100">
                            {{ __("Create Account") }}
                        </button>
                    </form>

                    <!-- Login Link -->
                    <div class="text-center mt-8">
                        <p class="text-[#4A5568] dark:text-gray-300 opacity-75">
                            {{ __("Already have an account?") }}
                            <a href="{{ route('login') }}"
                                class="font-semibold text-primary-600 dark:text-blue-400 hover:text-primary-500 dark:hover:text-blue-300 transition-colors">
                                {{ __("Sign in") }}
                            </a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
