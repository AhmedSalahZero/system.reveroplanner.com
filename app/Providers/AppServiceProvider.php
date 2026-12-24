<?php

namespace App\Providers;

use App\Support\Database\ReadOnceMariaDbConnection;
use App\Support\Database\ReadOnceMySqlConnection;
use App\Support\Database\ReadOnceSqliteConnection;
use App\Support\PasswordRules;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // new database change files are always dated after the newest one (see OrderedMigrationCreator)
        $this->app->extend('migration.creator', fn ($creator, $app) => new \App\Support\Database\OrderedMigrationCreator($app['files'], $app->basePath('stubs')));

        // Connections that can answer a repeated question from memory (see ReadsOnce).
        foreach (['mysql' => ReadOnceMySqlConnection::class, 'mariadb' => ReadOnceMariaDbConnection::class, 'sqlite' => ReadOnceSqliteConnection::class] as $driver => $class) {
            Connection::resolverFor($driver, fn ($pdo, $database, $prefix, $config) => new $class($pdo, $database, $prefix, $config));
        }
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => PasswordRules::defaults());

        // A language picked with the button on the sign-in pages becomes the language of the account,
        // so the screens and the messages match. Every way of signing in passes here.
        Event::listen(function (Login $event) {
            if ($locale = Session::pull('chosen_locale')) {
                $event->user->update(['language' => $locale]);
            }
        });

        // Set by ResolveActiveCompany middleware. Lets any controller
        // just call $request->activeCompany() instead of branching on
        // role to figure out which company it's scoped to.
        Request::macro('activeCompany', function () {
            /** @var Request $this */
            return $this->attributes->get('activeCompany');
        });
    }
}
