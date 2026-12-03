<x-guest-layout>
    <a href="{{ url('/') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-[#4A5568] hover:text-[#B21F24]">
        <span aria-hidden="true">&larr;</span> Back
    </a>

    <div class="mb-5">
        <h1 class="text-lg font-semibold text-[#1A202C]">Dean sign in</h1>
        <p class="mt-1 text-sm leading-6 text-[#4A5568]">
            Deans review the reservation requests of their department before they go to CPDO.
            Sign in with your University of Baguio account (for example name@e.ubaguio.edu).
        </p>
    </div>

    @if (session('login_error'))
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            {{ session('login_error') }}
        </div>
    @endif

    <a href="{{ route('dean.google.redirect') }}"
        class="flex w-full items-center justify-center gap-3 rounded-md bg-[#B21F24] px-5 py-3.5 text-sm font-bold text-white transition hover:bg-[#8A151B] focus:outline-none focus:ring-2 focus:ring-[#B21F24] focus:ring-offset-2">
        <svg class="h-5 w-5" viewBox="0 0 48 48" aria-hidden="true"><path fill="#fff" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#fff" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#fff" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#fff" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
        Sign in with your UB account
    </a>

    <p class="mt-4 text-xs leading-5 text-[#4A5568]">
        Only accounts that CPDO has registered as a dean can sign in here. If you cannot sign in, ask CPDO to add your email.
    </p>
</x-guest-layout>
