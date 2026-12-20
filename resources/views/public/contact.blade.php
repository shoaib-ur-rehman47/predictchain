@extends('layouts.app')

@section('title', 'Contact — '.config('predictchain.name'))
@section('description', 'Talk to PredictChain: orders, catering, feedback or a problem with your food. We reply within one working day.')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-12">
    <p class="sticker">We answer</p>
    <h1 class="mt-4 font-display text-4xl tracking-wide sm:text-5xl">Contact us</h1>
    <p class="mt-3 leading-relaxed">Order problem? Tell us the order number and we sort it today. Catering, feedback, or a complaint about a cold burger — same form, same promise: a human replies within one working day, usually much faster during opening hours.</p>

    @if (session('success'))
        <p class="mt-6 border border-predictchain-leaf bg-surface px-4 py-3 font-bold" role="status">{{ session('success') }}</p>
    @endif

    <form method="POST" action="{{ route('contact.store') }}" class="card-hard mt-8 p-6">
        @csrf
        {{-- Honeypot: real users never see or fill this field. Bots do. --}}
        <div class="absolute -left-[9999px] h-0 overflow-hidden" aria-hidden="true">
            <label for="website">Website</label>
            <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="label-hard" for="contact-name">Your name</label>
                <input id="contact-name" name="name" type="text" required maxlength="100" value="{{ old('name') }}" class="input-hard" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="mt-1 text-sm font-bold text-chilli-bright">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label-hard" for="contact-email">Email</label>
                <input id="contact-email" name="email" type="email" required maxlength="150" value="{{ old('email') }}" class="input-hard" @error('email') aria-invalid="true" @enderror>
                @error('email') <p class="mt-1 text-sm font-bold text-chilli-bright">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label-hard" for="contact-phone">Phone <span class="font-bold normal-case">(optional)</span></label>
                <input id="contact-phone" name="phone" type="tel" maxlength="20" value="{{ old('phone') }}" class="input-hard" autocomplete="tel">
            </div>
            <div>
                <label class="label-hard" for="contact-branch">Branch <span class="font-bold normal-case">(optional)</span></label>
                <select id="contact-branch" name="branch_id" class="input-hard">
                    <option value="">Any branch</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-5">
            <label class="label-hard" for="contact-subject">Subject <span class="font-bold normal-case">(optional)</span></label>
            <input id="contact-subject" name="subject" type="text" maxlength="150" value="{{ old('subject') }}" placeholder="e.g. Cold food on order FB-…" class="input-hard">
        </div>

        <div class="mt-5">
            <label class="label-hard" for="contact-message">Message</label>
            <textarea id="contact-message" name="message" required minlength="10" maxlength="2000" rows="6" class="input-hard" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
            @error('message') <p class="mt-1 text-sm font-bold text-chilli-bright">{{ $message }}</p> @enderror
        </div>

        <button type="submit" class="btn btn-primary mt-6 w-full">Send message</button>
        <p class="mt-3 text-xs leading-relaxed text-muted">We use your details only to answer you. Nothing is sold, shared, or added to a mailing list — see the privacy policy.</p>
    </form>
</section>
@endsection
