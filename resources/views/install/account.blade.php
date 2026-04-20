@extends('install.layout')

@section('title', 'Administrator')

@section('content')
    <div class="steps">
        <span>1. Requirements</span>
        <span>→</span>
        <span>2. Environment</span>
        <span>→</span>
        <span class="on">3. Admin account</span>
    </div>

    <h1>Create administrator</h1>
    <p class="sub">This account signs in to the Filament admin panel at <code>/admin</code>.</p>

    @if ($errors->any())
        <div class="err">
            @foreach ($errors->all() as $e)
                <div>{{ $e }}</div>
            @endforeach
        </div>
    @endif

    <div class="card">
        <form method="post" action="{{ route('install.account.store') }}">
            @csrf
            <label for="name">Name</label>
            <input type="text" name="name" id="name" value="{{ old('name') }}" required autocomplete="name">

            <label for="email">Email</label>
            <input type="email" name="email" id="email" value="{{ old('email') }}" required autocomplete="email">

            <label for="password">Password</label>
            <input type="password" name="password" id="password" required autocomplete="new-password">

            <label for="password_confirmation">Confirm password</label>
            <input type="password" name="password_confirmation" id="password_confirmation" required autocomplete="new-password">

            <div class="actions">
                <a href="{{ route('install.environment') }}" class="btn btn-secondary">Back</a>
                <button type="submit" class="btn">Run installation</button>
            </div>
        </form>
    </div>
@endsection
