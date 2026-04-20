@extends('install.layout')

@section('title', 'Environment')

@section('content')
    <div class="steps">
        <span>1. Requirements</span>
        <span>→</span>
        <span class="on">2. Environment</span>
        <span>→</span>
        <span>3. Admin account</span>
    </div>

    <h1>Application &amp; database</h1>
    <p class="sub">MySQL and MariaDB: create an empty database and a user with rights on it first (e.g. <code>CREATE DATABASE …</code>). Laravel uses the <code>mysql</code> PDO driver for MySQL and the <code>mariadb</code> driver for MariaDB. SQLite creates the file automatically. Default port if left empty: 3306.</p>

    @if ($errors->any())
        <div class="err">
            @foreach ($errors->all() as $e)
                <div>{{ $e }}</div>
            @endforeach
        </div>
    @endif

    <div class="card">
        <form method="post" action="{{ route('install.environment.store') }}">
            @csrf
            <label for="app_name">Application name</label>
            <input type="text" name="app_name" id="app_name" value="{{ old('app_name', $data['app_name']) }}" required>

            <label for="app_url">Application URL</label>
            <input type="url" name="app_url" id="app_url" value="{{ old('app_url', $data['app_url']) }}" required>

            <label for="driver">Database driver</label>
            <select name="driver" id="driver" required>
                <option value="sqlite" @selected(old('driver', $data['driver']) === 'sqlite')>SQLite (file)</option>
                <option value="mysql" @selected(old('driver', $data['driver']) === 'mysql')>MySQL</option>
                <option value="mariadb" @selected(old('driver', $data['driver']) === 'mariadb')>MariaDB</option>
            </select>

            <div id="sqlite-fields" data-driver-block="sqlite" style="display: {{ old('driver', $data['driver']) === 'sqlite' ? 'block' : 'none' }}">
                <label for="database">SQLite path</label>
                <input type="text" name="database" id="database" value="{{ old('database', $data['database']) }}" placeholder="{{ database_path('database.sqlite') }}">
            </div>

            <div id="mysql-fields" data-driver-block="mysql" style="display: {{ in_array(old('driver', $data['driver']), ['mysql', 'mariadb'], true) ? 'block' : 'none' }}">
                <label for="host">Host</label>
                <input type="text" name="host" id="host" value="{{ old('host', $data['host']) }}" placeholder="127.0.0.1">

                <label for="port">Port</label>
                <input type="text" name="port" id="port" value="{{ old('port', $data['port']) }}" placeholder="3306 (default if empty)">

                <label for="db_name">Database name</label>
                <input type="text" name="db_name" id="db_name" value="{{ old('db_name', $data['db_name']) }}">

                <label for="username">Username</label>
                <input type="text" name="username" id="username" value="{{ old('username', $data['username']) }}" autocomplete="username">

                <label for="password">Password</label>
                <input type="password" name="password" id="password" value="{{ old('password', $data['password']) }}" autocomplete="new-password">
            </div>

            <div class="actions">
                <a href="{{ route('install.welcome') }}" class="btn btn-secondary">Back</a>
                <button type="submit" class="btn">Test connection &amp; continue</button>
            </div>
        </form>
    </div>

    <script>
        document.getElementById('driver').addEventListener('change', function () {
            var v = this.value;
            var showMysql = v === 'mysql' || v === 'mariadb';
            document.querySelectorAll('[data-driver-block]').forEach(function (el) {
                var block = el.getAttribute('data-driver-block');
                if (block === 'sqlite') {
                    el.style.display = v === 'sqlite' ? 'block' : 'none';
                }
                if (block === 'mysql') {
                    el.style.display = showMysql ? 'block' : 'none';
                }
            });
        });
    </script>
@endsection
