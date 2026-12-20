@extends('layouts.guest')

@section('title', 'Staff login — PredictChain')

@section('content')
    <div class="mx-auto max-w-md">
        <div class="rounded-2xl border border-gold/40 bg-surface p-6 shadow-2xl sm:p-8">
            <h1 class="font-display text-3xl tracking-wide">Staff login</h1>
            <p class="mt-2 text-sm font-semibold text-muted">
                For PredictChain staff only. Customers order without an account — head to the menu instead.
            </p>

            @if ($errors->any())
                <div class="mt-4 rounded-lg border border-predictchain-chilli bg-predictchain-chilli/10 px-4 py-3 text-sm font-bold" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="email" class="label-hard">Email</label>
                    <input id="email" name="email" type="email" required autofocus autocomplete="email"
                        value="{{ old('email') }}"
                        class="input-hard mt-1">
                </div>

                <div>
                    <label for="password" class="label-hard">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                        class="input-hard mt-1">
                </div>

                <label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-bold">
                    <input type="checkbox" name="remember" value="1" class="h-5 w-5 accent-amber">
                    Remember me on this device
                </label>

                <button type="submit" class="btn btn-primary w-full !min-h-12">
                    Log in
                </button>
            </form>

            <p class="mt-5 text-center text-sm">
                <a class="font-bold underline underline-offset-2 hover:text-amber" href="{{ route('menu') }}">Back to the menu</a>
            </p>
        </div>
    </div>
@endsection
