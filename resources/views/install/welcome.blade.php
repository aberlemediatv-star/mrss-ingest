@extends('install.layout')

@section('title', 'Requirements')

@section('content')
    <div class="steps">
        <span class="on">1. Requirements</span>
        <span>→</span>
        <span>2. Environment</span>
        <span>→</span>
        <span>3. Admin account</span>
    </div>

    <h1>Install MRSS Ingest</h1>
    <p class="sub">Verify server requirements, then configure the database and create your administrator account.</p>

    <div class="card">
        <ul class="req">
            @foreach ($requirements as $key => $row)
                <li class="{{ $row['ok'] ? 'ok' : 'bad' }}">
                    <span>{{ $row['label'] }}</span>
                    <span>{{ $row['ok'] ? 'OK' : 'Missing' }}</span>
                </li>
            @endforeach
        </ul>

        <div class="actions">
            @if ($requirementsMet)
                <a href="{{ route('install.environment') }}" class="btn">Continue</a>
            @else
                <button type="button" class="btn btn-secondary" disabled>Fix requirements first</button>
            @endif
        </div>
    </div>
@endsection
