<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EnvFileWriter;
use App\Support\Installer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Throwable;

class InstallController extends Controller
{
    public function welcome()
    {
        $requirements = $this->requirements();

        return view('install.welcome', [
            'requirements' => $requirements,
            'requirementsMet' => $this->requirementsMet($requirements),
        ]);
    }

    /**
     * @param  array<string, array{ok: bool, label: string}>  $requirements
     */
    private function requirementsMet(array $requirements): bool
    {
        $must = ['php', 'openssl', 'mbstring', 'pdo', 'json', 'tokenizer', 'ctype', 'xml', 'storage', 'bootstrap_cache'];
        foreach ($must as $key) {
            if (empty($requirements[$key]['ok'])) {
                return false;
            }
        }

        if (empty($requirements['pdo_sqlite']['ok']) && empty($requirements['pdo_mysql']['ok'])) {
            return false;
        }

        return true;
    }

    public function environment(Request $request)
    {
        $defaults = [
            'app_name' => config('app.name', 'MRSS Ingest'),
            'app_url' => $request->getSchemeAndHttpHost().$request->getBasePath(),
            'driver' => 'sqlite',
            'database' => database_path('database.sqlite'),
            'host' => '127.0.0.1',
            'port' => '3306',
            'db_name' => '',
            'username' => 'root',
            'password' => '',
        ];

        return view('install.environment', [
            'data' => array_merge($defaults, session('install.environment', [])),
        ]);
    }

    public function storeEnvironment(Request $request)
    {
        $validated = $request->validate([
            'app_name' => ['required', 'string', 'max:100'],
            'app_url' => ['required', 'url'],
            'driver' => ['required', 'in:sqlite,mysql,mariadb'],
            'database' => ['required_if:driver,sqlite', 'nullable', 'string', 'max:500'],
            'host' => ['required_if:driver,mysql', 'required_if:driver,mariadb', 'nullable', 'string', 'max:255'],
            'port' => ['nullable', 'string', 'max:10'],
            'db_name' => ['required_if:driver,mysql', 'required_if:driver,mariadb', 'nullable', 'string', 'max:100'],
            'username' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->testDatabaseConnection($validated);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['connection' => $e->getMessage()]);
        }

        session(['install.environment' => $validated]);

        return redirect()->route('install.account');
    }

    public function account()
    {
        if (! session()->has('install.environment')) {
            return redirect()->route('install.environment');
        }

        return view('install.account');
    }

    public function storeAccount(Request $request)
    {
        if (! session()->has('install.environment')) {
            return redirect()->route('install.environment');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $env = session('install.environment');

        try {
            $this->runInstallation($env, $validated);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors([
                'install' => 'Installation failed: '.$e->getMessage(),
            ]);
        }

        session()->forget('install.environment');

        return redirect()
            ->route('filament.admin.auth.login')
            ->with('status', 'Installation finished. Sign in with your new administrator account.');
    }

    /**
     * @return array<string, array{ok: bool, label: string}>
     */
    private function requirements(): array
    {
        $phpOk = version_compare(PHP_VERSION, '8.3.0', '>=');
        $ext = static fn (string $name): bool => extension_loaded($name);

        return [
            'php' => ['ok' => $phpOk, 'label' => 'PHP 8.3+ (current: '.PHP_VERSION.')'],
            'openssl' => ['ok' => $ext('openssl'), 'label' => 'Extension: openssl'],
            'mbstring' => ['ok' => $ext('mbstring'), 'label' => 'Extension: mbstring'],
            'pdo' => ['ok' => $ext('pdo'), 'label' => 'Extension: pdo'],
            'pdo_sqlite' => ['ok' => $ext('pdo_sqlite'), 'label' => 'Extension: pdo_sqlite (SQLite)'],
            'pdo_mysql' => ['ok' => $ext('pdo_mysql'), 'label' => 'Extension: pdo_mysql (MySQL/MariaDB)'],
            'json' => ['ok' => $ext('json'), 'label' => 'Extension: json'],
            'tokenizer' => ['ok' => $ext('tokenizer'), 'label' => 'Extension: tokenizer'],
            'ctype' => ['ok' => $ext('ctype'), 'label' => 'Extension: ctype'],
            'xml' => ['ok' => $ext('xml'), 'label' => 'Extension: xml'],
            'storage' => ['ok' => is_writable(storage_path()), 'label' => 'Writable: storage/'],
            'bootstrap_cache' => ['ok' => is_writable(base_path('bootstrap/cache')), 'label' => 'Writable: bootstrap/cache/'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function testDatabaseConnection(array $validated): void
    {
        $this->applyDatabaseConfig($validated);
        DB::connection()->getPdo();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function applyDatabaseConfig(array $validated): void
    {
        $driver = $validated['driver'] ?? 'sqlite';
        config(['database.default' => $driver]);

        if ($driver === 'sqlite') {
            $path = $this->resolveSqlitePath((string) ($validated['database'] ?? database_path('database.sqlite')));
            $dir = dirname($path);
            if (! is_dir($dir)) {
                if (! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    throw new \RuntimeException('Cannot create directory: '.$dir);
                }
            }
            if (! is_file($path)) {
                touch($path);
            }
            if (! is_writable($path)) {
                throw new \RuntimeException('SQLite file is not writable: '.$path);
            }
            config(['database.connections.sqlite.database' => $path]);
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $port = $this->normalizeMysqlPort($validated['port'] ?? null);
            config([
                "database.connections.{$driver}.host" => $validated['host'] ?? '127.0.0.1',
                "database.connections.{$driver}.port" => $port,
                "database.connections.{$driver}.database" => $validated['db_name'] ?? '',
                "database.connections.{$driver}.username" => $validated['username'] ?? 'root',
                "database.connections.{$driver}.password" => $validated['password'] ?? '',
            ]);
        }

        DB::purge();
        DB::reconnect();
    }

    /**
     * Leerer Port in Formularen würde sonst "" in die Config schreiben (PDO-Fehler).
     */
    private function normalizeMysqlPort(mixed $port): string
    {
        if (! is_string($port)) {
            return '3306';
        }

        $p = trim($port);

        return $p === '' ? '3306' : $p;
    }

    private function resolveSqlitePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return database_path('database.sqlite');
        }

        if ($path[0] === '/' || (strlen($path) > 2 && $path[1] === ':')) {
            return $path;
        }

        return base_path(trim($path, '/'));
    }

    /**
     * @param  array<string, mixed>  $env
     * @param  array<string, mixed>  $admin
     */
    private function runInstallation(array $env, array $admin): void
    {
        $writer = new EnvFileWriter;

        $sqlitePath = $env['driver'] === 'sqlite'
            ? $this->resolveSqlitePath((string) ($env['database'] ?? ''))
            : '';

        if ($env['driver'] === 'sqlite') {
            $dir = dirname($sqlitePath);
            if (! is_dir($dir)) {
                if (! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    throw new \RuntimeException('Cannot create directory: '.$dir);
                }
            }
            if (! is_file($sqlitePath)) {
                touch($sqlitePath);
            }
        }

        $baseEnv = [
            'APP_NAME' => $env['app_name'],
            'APP_URL' => rtrim((string) $env['app_url'], '/'),
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_KEY' => '',
            'DB_CONNECTION' => $env['driver'],
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync',
        ];

        if ($env['driver'] === 'sqlite') {
            $baseEnv['DB_DATABASE'] = $sqlitePath;
            $baseEnv['DB_HOST'] = '';
            $baseEnv['DB_PORT'] = '';
            $baseEnv['DB_USERNAME'] = '';
            $baseEnv['DB_PASSWORD'] = '';
        } else {
            $baseEnv['DB_HOST'] = (string) ($env['host'] ?? '127.0.0.1');
            $baseEnv['DB_PORT'] = $this->normalizeMysqlPort($env['port'] ?? null);
            $baseEnv['DB_DATABASE'] = (string) ($env['db_name'] ?? '');
            $baseEnv['DB_USERNAME'] = (string) ($env['username'] ?? 'root');
            $baseEnv['DB_PASSWORD'] = (string) ($env['password'] ?? '');
        }

        $writer->merge($baseEnv);

        Artisan::call('key:generate', ['--force' => true]);

        $this->applyDatabaseConfig($env);

        Artisan::call('migrate', ['--force' => true]);

        $writer->merge([
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
        ]);

        User::query()->create([
            'name' => $admin['name'],
            'email' => $admin['email'],
            'password' => $admin['password'],
            'customer_id' => null,
        ]);

        Installer::markInstalled();

        Artisan::call('config:clear');
    }
}
